<?php

namespace App\Service;

use App\Entity\Actions;
use App\Entity\Contenant;
use App\Entity\Intervention;
use App\Entity\MeoProduit;
use App\Entity\MoyenDosage;
use App\Entity\Produit;
use App\Entity\RemplacementProduit;
use App\Entity\SuppInterActions;
use App\Entity\TempsContact;
use App\Entity\UniteVolume;
use App\Repository\NecessaireRepository;
use App\Repository\FournisseurRepository;
use App\Repository\SurfaceApplicationRepository;
use App\Repository\TempsContactRepository;
use App\Repository\ProduitRepository;
use App\Repository\TemperatureRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Remplacement d'un produit par un nouveau (changement de fournisseur).
 *
 * L'assistant enregistre ses choix dans un brouillon (RemplacementProduit::choix) ;
 * plan() calcule, sans rien écrire, ce que donnera le remplacement ; appliquer() l'exécute
 * en une seule transaction :
 *   1. crée le nouveau produit (couleur recopiée ; référence client, pH, photo, précisions,
 *      surface, fournisseurs, actions chimiques et températures saisis à neuf à l'étape 1) ;
 *   2. crée les nouvelles MEO (une seule si plusieurs anciennes deviennent identiques) ;
 *   3. crée les nouvelles actions : mêmes nécessaires, nouvelle MEO ;
 *   4. rebranche chaque ligne de fiche (ordre et fréquence gardés) → fiche orange ;
 *   5. ligne qui ferait doublon sur un même support → laissée sur l'ancienne action, fiche rouge ;
 *   6. action non gardée → laissée sur la fiche (désactivée), fiche rouge ;
 *   7. désactive l'ancien produit, ses MEO et ses actions (même date) ;
 *   8. passe le journal au statut « validé » avec toutes les correspondances.
 */
class RemplacementProduitService
{
    public const GARDER     = 'garder';
    public const MODIFIER   = 'modifier';
    public const ABANDONNER = 'abandonner';

    public function __construct(
        private EntityManagerInterface $em,
        private ProduitRepository $produits,
        private NecessaireRepository $necessaires,
        private TemperatureRepository $temperatures,
        private FournisseurRepository $fournisseurs,
        private SurfaceApplicationRepository $surfaces,
        private TempsContactRepository $tempsContacts,
        #[Autowire('%kernel.project_dir%')]
        private string $projectDir,
        private ImageImport $imageImport,
    ) {
    }

    /** Dossier où attend la photo choisie à l'étape 1, jusqu'à la validation. */
    private function dossierPhotosBrouillon(): string
    {
        return $this->projectDir . '/var/remplacement-photos';
    }

    public function rangerPhotoBrouillon(RemplacementProduit $r, UploadedFile $photo): string
    {
        $ext = $this->imageImport->aDeLaTransparence($photo) ? 'png' : 'jpg';
        $nom = 'remplacement-' . $r->getId() . '.' . $ext;
        $this->imageImport->enregistrer($photo, $this->dossierPhotosBrouillon(), $nom);

        return $nom;
    }

    public function cheminPhotoBrouillon(array $choix): ?string
    {
        $nom = $choix['photo'] ?? null;
        if (!$nom || basename($nom) !== $nom) {
            return null;
        }
        $chemin = $this->dossierPhotosBrouillon() . '/' . $nom;

        return is_file($chemin) ? $chemin : null;
    }

    public function supprimerPhotoBrouillon(array $choix): void
    {
        if ($chemin = $this->cheminPhotoBrouillon($choix)) {
            unlink($chemin);
        }
    }

    /** Prochain code produit libre : « P. » + (plus grand numéro, désactivés compris) + 1. */
    public function prochainCode(): string
    {
        return $this->produits->getNextCode();
    }

    /** Vrai si le code est déjà utilisé par un produit (actif ou non). */
    public function codePris(string $code): bool
    {
        $norm = fn (string $c) => mb_strtolower(preg_replace('/\s+/', '', $c));
        foreach ($this->produits->findAll() as $p) {
            if ($norm((string) $p->getCode()) === $norm($code)) {
                return true;
            }
        }

        return false;
    }

    /** Valeurs proposées à l'étape 1 quand le brouillon est neuf. */
    public function initialiser(RemplacementProduit $r): void
    {
        $ancien = $r->getAncienProduit();
        $r->setChoix([
            'etape'   => 1,
            'nom'     => '',
            'code'    => $this->prochainCode(),
            'couleur' => $ancien?->getCouleur(),
            'meos'    => [],
            'actions' => [],
        ]);
    }

    /** @return MeoProduit[] MEO actives du produit remplacé */
    public function meosSource(Produit $produit): array
    {
        $meos = array_values(array_filter($produit->getMeoProduits()->toArray(), fn (MeoProduit $m) => $m->isActif()));
        usort($meos, fn ($a, $b) => $a->getId() <=> $b->getId());

        return $meos;
    }

    /** @return Actions[] actions actives d'une MEO (les actions déjà désactivées sont ignorées) */
    public function actionsSource(MeoProduit $meo): array
    {
        $actions = array_values(array_filter($meo->getActions()->toArray(), fn (Actions $a) => $a->isActif()));
        usort($actions, fn ($a, $b) => $a->getId() <=> $b->getId());

        return $actions;
    }

    /** Valeurs d'une MEO existante, au format des choix. */
    public function valeursDe(MeoProduit $m): array
    {
        return [
            'contenant' => $m->getContenant()?->getId(),
            'volume'    => $m->getVolumeProduit(),
            'unite'     => $m->getUniteVolume()?->getId(),
            'dosage'    => $m->getMoyenDosage()?->getId(),
            'temps'     => $m->getTempsContact()?->getId(),
        ];
    }

    /** Choix (mode + valeurs) pour une ancienne MEO : « garder » par défaut. */
    public function choixMeo(RemplacementProduit $r, MeoProduit $m): array
    {
        $c    = $r->getChoix()['meos'][$m->getId()] ?? [];
        $mode = $c['mode'] ?? self::GARDER;
        $vals = $mode === self::MODIFIER ? array_merge($this->valeursDe($m), array_intersect_key($c, $this->valeursDe($m))) : $this->valeursDe($m);

        return ['mode' => $mode] + $vals;
    }

    /** L'action est-elle gardée ? (cochée par défaut) */
    public function actionGardee(RemplacementProduit $r, Actions $a): bool
    {
        return (bool) ($r->getChoix()['actions'][$a->getId()] ?? true);
    }

    private function cleMeo(array $v): string
    {
        $vol = $v['volume'] === null || $v['volume'] === '' ? '' : (string) (float) $v['volume'];

        return implode('|', [$v['contenant'] ?? '', $vol, $v['unite'] ?? '', $v['dosage'] ?? '', $v['temps'] ?? '']);
    }

    private function cleAction(string $cleMeo, Actions $a): string
    {
        $ids = array_map(fn ($n) => $n->getId(), $a->getNecessaire()->toArray());
        sort($ids);

        return $cleMeo . '#' . implode(',', $ids);
    }

    /** Nom du support d'une ligne de fiche. */
    public function nomSupport(SuppInterActions $sia): string
    {
        $support = $sia->getSuppInter()?->getSupportClient();

        return (string) ($support?->getTypeSupport()?->getNom() ?? ('support #' . $support?->getId()));
    }

    /**
     * Ce que donnera le remplacement avec les choix actuels (rien n'est écrit).
     *
     * @return array{
     *   meos: array<int, array{ancienne: MeoProduit, choix: array, cle: ?string, actions: array}>,
     *   groupesMeo: array<string, array{valeurs: array, anciennes: MeoProduit[]}>,
     *   fusions: array<int, array{anciennes: MeoProduit[], fiches: Intervention[]}>,
     *   groupesActions: array<string, array{cleMeo: string, modele: Actions, anciennes: Actions[]}>,
     *   lignes: array<int, array{sia: SuppInterActions, etat: string, cle: ?string}>,
     *   fiches: array<int, array{fiche: Intervention, archivee: bool, bascules: int, conflits: array, retirees: array}>,
     *   nbActionsGardees: int, nbActionsAbandonnees: int
     * }
     */
    public function plan(RemplacementProduit $r): array
    {
        $ancien = $r->getAncienProduit();
        $plan   = ['meos' => [], 'groupesMeo' => [], 'fusions' => [], 'groupesActions' => [], 'lignes' => [], 'fiches' => [],
                   'nbActionsGardees' => 0, 'nbActionsAbandonnees' => 0];
        if (!$ancien) {
            return $plan;
        }

        foreach ($this->meosSource($ancien) as $m) {
            $choix   = $this->choixMeo($r, $m);
            $garde   = $choix['mode'] !== self::ABANDONNER;
            $cle     = $garde ? $this->cleMeo($choix) : null;
            $actions = [];
            foreach ($this->actionsSource($m) as $a) {
                $gardee  = $garde && $this->actionGardee($r, $a);
                $cleA    = $gardee ? $this->cleAction($cle, $a) : null;
                $fiches  = [];
                foreach ($a->getSuppInterActions() as $sia) {
                    $f = $sia->getSuppInter()?->getIntervention();
                    if ($f) { $fiches[$f->getId()] = $f; }
                }
                $actions[] = ['action' => $a, 'gardee' => $gardee, 'cle' => $cleA, 'nbFiches' => count($fiches)];
                if ($gardee) {
                    $plan['nbActionsGardees']++;
                    $plan['groupesActions'][$cleA] ??= ['cleMeo' => $cle, 'modele' => $a, 'anciennes' => []];
                    $plan['groupesActions'][$cleA]['anciennes'][] = $a;
                } else {
                    $plan['nbActionsAbandonnees']++;
                }
            }
            $plan['meos'][] = ['ancienne' => $m, 'choix' => $choix, 'cle' => $cle, 'actions' => $actions];
            if ($garde) {
                $plan['groupesMeo'][$cle] ??= ['valeurs' => $choix, 'anciennes' => []];
                $plan['groupesMeo'][$cle]['anciennes'][] = $m;
            }
        }

        // Lignes de fiche : triées par support de fiche puis ordre, la 1re ligne l'emporte en cas de doublon.
        $toutes = [];
        foreach ($plan['meos'] as $pm) {
            foreach ($pm['actions'] as $pa) {
                foreach ($pa['action']->getSuppInterActions() as $sia) {
                    $toutes[] = [$sia, $pa['cle']];
                }
            }
        }
        usort($toutes, fn ($x, $y) => [$x[0]->getSuppInter()?->getId(), $x[0]->getOrdre() ?? 0, $x[0]->getId()]
                                   <=> [$y[0]->getSuppInter()?->getId(), $y[0]->getOrdre() ?? 0, $y[0]->getId()]);
        $pris = [];
        foreach ($toutes as [$sia, $cleA]) {
            $fiche = $sia->getSuppInter()?->getIntervention();
            if (!$fiche) {
                continue;
            }
            $fid = $fiche->getId();
            $plan['fiches'][$fid] ??= ['fiche' => $fiche, 'archivee' => $fiche->isContratDesactive(), 'bascules' => 0, 'conflits' => [], 'retirees' => []];
            if ($cleA === null) {
                $etat = 'retiree';
                $plan['fiches'][$fid]['retirees'][] = $sia;
            } elseif (isset($pris[$sia->getSuppInter()->getId()][$cleA])) {
                $etat = 'conflit';
                $plan['fiches'][$fid]['conflits'][] = $sia;
            } else {
                $etat = 'bascule';
                $pris[$sia->getSuppInter()->getId()][$cleA] = true;
                $plan['fiches'][$fid]['bascules']++;
            }
            $plan['lignes'][] = ['sia' => $sia, 'etat' => $etat, 'cle' => $cleA];
        }

        // Fusions de MEO (anciennes MEO devenues identiques) et fiches où elles créent un doublon
        foreach ($plan['groupesMeo'] as $cle => $g) {
            if (count($g['anciennes']) < 2) {
                continue;
            }
            $fiches = [];
            foreach ($plan['lignes'] as $l) {
                if ($l['etat'] === 'conflit' && str_starts_with((string) $l['cle'], $cle . '#')) {
                    $f = $l['sia']->getSuppInter()->getIntervention();
                    $fiches[$f->getId()] = $f;
                }
            }
            $plan['fusions'][] = ['anciennes' => $g['anciennes'], 'fiches' => array_values($fiches)];
        }

        uasort($plan['fiches'], fn ($a, $b) => (count($b['conflits']) + count($b['retirees'])) <=> (count($a['conflits']) + count($a['retirees'])));

        return $plan;
    }

    /** Fiches qui passeront au rouge (conflit ou action retirée), hors fiches archivées. */
    public function fichesRouges(array $plan): array
    {
        return array_filter($plan['fiches'], fn ($f) => !$f['archivee'] && ($f['conflits'] || $f['retirees']));
    }

    /** Fiches qui passeront à l'orange seulement. */
    public function fichesOranges(array $plan): array
    {
        return array_filter($plan['fiches'], fn ($f) => !$f['archivee'] && !$f['conflits'] && !$f['retirees'] && $f['bascules'] > 0);
    }

    /**
     * Applique le remplacement (une seule transaction : tout ou rien).
     */
    public function appliquer(RemplacementProduit $r): Produit
    {
        $ancien = $r->getAncienProduit();
        if (!$ancien || !$r->isBrouillon()) {
            throw new \LogicException('Ce remplacement ne peut plus être validé.');
        }
        $choix = $r->getChoix();
        $plan  = $this->plan($r);

        return $this->em->wrapInTransaction(function () use ($r, $ancien, $choix, $plan): Produit {
            $now = new \DateTime();

            // 1. Nouveau produit
            $nouveau = (new Produit())
                ->setNom(trim((string) $choix['nom']))
                ->setCode(trim((string) $choix['code']))
                ->setCouleur(($choix['couleur'] ?? null) ?: null)
                ->setReferenceClient($choix['referenceClient'] ?? null)
                ->setPh($choix['ph'] ?? null)
                ->setPrecisionsUtilisation($choix['precisionsUtilisation'] ?? null)
                ->setSurfaceApplication(!empty($choix['surfaceApplication']) ? $this->surfaces->findOneBy(['id' => $choix['surfaceApplication'], 'actif' => true]) : null)
                ->setTempsContact(!empty($choix['tempsContact']) ? $this->tempsContacts->findOneBy(['id' => $choix['tempsContact'], 'actif' => true]) : null)
                ->setActif(true);
            foreach ($this->necessaires->findActionsChimiquesActives() as $ac) {
                if (in_array($ac->getId(), $choix['actionsChimiques'] ?? [], true)) {
                    $nouveau->addActionChimique($ac);
                }
            }
            foreach ($this->temperatures->findBy(['id' => $choix['temperatures'] ?? [], 'actif' => true]) as $t) {
                $nouveau->addTemperature($t);
            }
            foreach (array_slice($this->fournisseurs->findBy(['id' => $choix['fournisseurs'] ?? [], 'actif' => true]), 0, 3) as $f) {
                $nouveau->addFournisseur($f);
            }
            if ($chemin = $this->cheminPhotoBrouillon($choix)) {
                $dossier = $this->projectDir . '/public/' . Produit::DOSSIER_PHOTO;
                if (!is_dir($dossier)) {
                    mkdir($dossier, 0775, true);
                }
                $nomPhoto = Produit::nomFichierPhoto((string) $nouveau->getCode(), pathinfo($chemin, PATHINFO_EXTENSION));
                if (is_file($dossier . '/' . $nomPhoto)) {
                    unlink($dossier . '/' . $nomPhoto);
                }
                rename($chemin, $dossier . '/' . $nomPhoto);
                $nouveau->setPhoto($nomPhoto);
            }
            $this->em->persist($nouveau);

            // 2. Nouvelles MEO
            $nouvellesMeo = [];
            $corrMeo      = [];
            foreach ($plan['groupesMeo'] as $cle => $g) {
                $v   = $g['valeurs'];
                $meo = (new MeoProduit())
                    ->setProduit($nouveau)
                    ->setVolumeProduit($v['volume'] === null || $v['volume'] === '' ? null : (float) $v['volume'])
                    ->setContenant($v['contenant'] ? $this->em->find(Contenant::class, $v['contenant']) : null)
                    ->setUniteVolume($v['unite'] ? $this->em->find(UniteVolume::class, $v['unite']) : null)
                    ->setMoyenDosage($v['dosage'] ? $this->em->find(MoyenDosage::class, $v['dosage']) : null)
                    ->setTempsContact($v['temps'] ? $this->em->find(TempsContact::class, $v['temps']) : null)
                    ->setActif(true);
                $this->em->persist($meo);
                $nouvellesMeo[$cle] = $meo;
                foreach ($g['anciennes'] as $old) {
                    $corrMeo[$old->getId()] = $meo;
                }
            }

            // 3. Nouvelles actions (mêmes nécessaires, nouvelle MEO)
            $nouvellesActions = [];
            $corrActions      = [];
            foreach ($plan['groupesActions'] as $cleA => $g) {
                $action = (new Actions())->setMeoProduit($nouvellesMeo[$g['cleMeo']])->setActif(true);
                foreach ($g['modele']->getNecessaire() as $n) {
                    $action->addNecessaire($n);
                }
                $this->em->persist($action);
                $nouvellesActions[$cleA] = $action;
                foreach ($g['anciennes'] as $old) {
                    $corrActions[$old->getId()] = $action;
                }
            }
            $this->em->flush(); // ids des nouveaux éléments

            // 4-6. Lignes de fiche
            $ancienCode  = (string) $ancien->getCode();
            $nouveauCode = (string) $nouveau->getCode();
            $prefixe     = sprintf('Remplacement de %s par %s', $ancienCode, $nouveauCode);
            $lignes      = [];
            foreach ($plan['lignes'] as $l) {
                /** @var SuppInterActions $sia */
                $sia    = $l['sia'];
                $old    = $sia->getAction();
                $fiche  = $sia->getSuppInter()->getIntervention();
                $label  = $old->getLabel();
                $support = $this->nomSupport($sia);
                $lignes[] = ['ligne' => $sia->getId(), 'fiche' => $fiche->getId(), 'ancienne' => $old->getId(),
                             'nouvelle' => $l['etat'] === 'bascule' ? $nouvellesActions[$l['cle']]->getId() : null, 'etat' => $l['etat']];
                if ($l['etat'] === 'bascule') {
                    $sia->setAction($nouvellesActions[$l['cle']]);
                    continue;
                }
                if ($fiche->isContratDesactive()) {
                    continue;
                }
                $message = $l['etat'] === 'conflit'
                    ? sprintf('%s : sur le support « %s », l\'action « %s » se retrouve en double. Une seule ligne a été basculée : supprimez la ligne en trop.', $prefixe, $support, $label)
                    : sprintf('%s : l\'action « %s » (support « %s ») n\'existe plus. Il faut la remplacer.', $prefixe, $label, $support);
                $fiche->ajouterAlerteRemplacement('rouge', $r->getId(), $message, $old->getId());
            }
            $fichesIds = [];
            foreach ($plan['fiches'] as $fid => $f) {
                $fichesIds[$fid] = $f['archivee'] ? 'archivee' : (($f['conflits'] || $f['retirees']) ? 'rouge' : 'orange');
                if (!$f['archivee'] && $f['bascules'] > 0) {
                    $f['fiche']->ajouterAlerteRemplacement('orange', $r->getId(), sprintf(
                        '%s le %s : %d action(s) basculée(s) automatiquement sur le nouveau produit, à vérifier.',
                        $prefixe, $now->format('d/m/Y'), $f['bascules']
                    ));
                }
            }

            // 7. Désactivation de l'ancien produit, de ses MEO et de ses actions
            $desMeos = [];
            $desActions = [];
            foreach ($ancien->getMeoProduits() as $m) {
                if ($m->isActif()) {
                    $m->setActif(false)->setDateDesactivation($now);
                    $desMeos[] = $m->getId();
                }
                foreach ($m->getActions() as $a) {
                    if ($a->isActif() && !in_array($a, $nouvellesActions, true)) {
                        $a->setActif(false)->setDateDesactivation($now);
                        $desActions[] = $a->getId();
                    }
                }
            }
            $desSous = array_map(fn ($s) => $s->getId(), $ancien->desactiverDeclinaisons($now));
            $ancien->setActif(false)->setDateDesactivation($now)->setRemplacePar($nouveau);

            // 8. Journal
            $abandonnees = [];
            foreach ($plan['meos'] as $pm) {
                foreach ($pm['actions'] as $pa) {
                    if (!$pa['gardee']) {
                        $abandonnees[] = $pa['action']->getId();
                    }
                }
            }
            $r->setNouveauProduit($nouveau)
              ->setStatut(RemplacementProduit::VALIDE)
              ->setDateValidation($now)
              ->setCorrespondances([
                  'produit'              => ['ancien' => $ancien->getId(), 'nouveau' => $nouveau->getId()],
                  'meos'                 => array_map(fn (MeoProduit $m) => $m->getId(), $corrMeo),
                  'actions'              => array_map(fn (Actions $a) => $a->getId(), $corrActions),
                  'nouvelles_meos'       => array_values(array_map(fn (MeoProduit $m) => $m->getId(), $nouvellesMeo)),
                  'nouvelles_actions'    => array_values(array_map(fn (Actions $a) => $a->getId(), $nouvellesActions)),
                  'actions_abandonnees'  => $abandonnees,
                  'lignes'               => $lignes,
                  'fiches'               => $fichesIds,
                  'desactives'           => ['meos' => $desMeos, 'actions' => $desActions, 'sous' => $desSous],
              ]);

            $this->em->flush();

            return $nouveau;
        });
    }

    // ─────────────────────────────── Annulation ───────────────────────────────

    /**
     * Raison qui empêche d'annuler ce remplacement, ou null s'il peut l'être.
     */
    public function blocageAnnulation(RemplacementProduit $r): ?string
    {
        if (!$r->isValide()) {
            return 'Seul un remplacement validé peut être annulé.';
        }
        if (!$r->getAncienProduit()) {
            return 'L\'ancien produit a été supprimé définitivement : le remplacement ne peut plus être annulé.';
        }
        if (!$r->getNouveauProduit()) {
            return 'Le nouveau produit a été supprimé définitivement : le remplacement ne peut plus être annulé.';
        }
        if ($r->getNouveauProduit()->getRemplacePar()) {
            return sprintf('%s a lui-même été remplacé par %s : annulez d\'abord ce remplacement-là.',
                $r->getNouveauProduit()->getCode(), $r->getNouveauProduit()->getRemplacePar()->getCode());
        }

        return null;
    }

    /** Par défaut : on réactive ce que le remplacement avait désactivé. */
    public function selectionParDefaut(RemplacementProduit $r): array
    {
        $c = $r->getCorrespondances();

        return ['meos' => $c['desactives']['meos'] ?? [], 'actions' => $c['desactives']['actions'] ?? [],
                'sous' => array_values(array_unique([...$c['desactives']['sous'] ?? [],
                    ...array_map(fn ($s) => $s->getId(), $r->getAncienProduit()?->getDeclinaisonsActives() ?? [])]))];
    }

    /**
     * MEO et actions désactivées de l'ancien produit, proposées à la réactivation.
     * « parRemplacement » : désactivée par ce remplacement (sinon : désactivée avant, à la main).
     *
     * @return array<int, array{meo: MeoProduit, inactive: bool, parRemplacement: bool, actions: array}>
     */
    public function candidatsReactivation(RemplacementProduit $r): array
    {
        $c       = $r->getCorrespondances();
        $desMeos = array_flip($c['desactives']['meos'] ?? []);
        $desAct  = array_flip($c['desactives']['actions'] ?? []);
        $retours = [];
        foreach ($c['actions'] ?? [] as $old => $new) { $retours[$new][] = (int) $old; }
        $out = [];
        $meos = $r->getAncienProduit()?->getMeoProduits()->toArray() ?? [];
        usort($meos, fn ($a, $b) => $a->getId() <=> $b->getId());
        foreach ($meos as $m) {
            $actions = [];
            $liste = $m->getActions()->toArray();
            usort($liste, fn ($a, $b) => $a->getId() <=> $b->getId());
            foreach ($liste as $a) {
                if ($a->isActif()) { continue; }
                $actions[] = ['action' => $a, 'parRemplacement' => isset($desAct[$a->getId()]),
                              'nbLignes' => $a->getSuppInterActions()->count()
                                  + array_sum(array_map(fn ($new) => in_array($a->getId(), $retours[$new] ?? [], true)
                                      ? ($this->em->find(Actions::class, $new)?->getSuppInterActions()->count() ?? 0) : 0, array_keys($retours)))];
            }
            if (!$m->isActif() || $actions) {
                $out[] = ['meo' => $m, 'inactive' => !$m->isActif(), 'parRemplacement' => isset($desMeos[$m->getId()]), 'actions' => $actions];
            }
        }

        return $out;
    }

    /**
     * Ce que fera l'annulation (rien n'est écrit).
     *
     * @return array{
     *   reactiverMeos: MeoProduit[], reactiverActions: Actions[],
     *   desactiverMeos: MeoProduit[], desactiverActions: Actions[], ajoutsMeos: MeoProduit[], ajoutsActions: Actions[],
     *   lignes: array<int, array{sia: SuppInterActions, cible: ?Actions, etat: string}>,
     *   fiches: array<int, array{fiche: Intervention, archivee: bool, retours: int, aVerifier: array, bloquees: array}>,
     *   lignesPerdues: int
     * }
     */
    public function planAnnulation(RemplacementProduit $r, ?array $selection = null): array
    {
        $c       = $r->getCorrespondances();
        $nouveau = $r->getNouveauProduit();
        $plan    = ['reactiverMeos' => [], 'reactiverActions' => [], 'desactiverMeos' => [], 'desactiverActions' => [],
                    'ajoutsMeos' => [], 'ajoutsActions' => [], 'lignes' => [], 'fiches' => [], 'lignesPerdues' => 0,
                    'restentDesactivees' => []];

        $selection ??= $this->selectionParDefaut($r);
        $choixMeos    = array_flip(array_map('intval', $selection['meos'] ?? []));
        $choixActions = array_flip(array_map('intval', $selection['actions'] ?? []));
        $anciennes = [];
        foreach ($r->getAncienProduit()?->getMeoProduits() ?? [] as $m) {
            $meoVoulue = isset($choixMeos[$m->getId()]);
            foreach ($m->getActions() as $a) {
                $anciennes[$a->getId()] = $a;
                if (!$a->isActif() && isset($choixActions[$a->getId()])) {
                    $plan['reactiverActions'][] = $a;
                    $meoVoulue = true; // une action réactivée a besoin de sa MEO
                }
            }
            if ($meoVoulue && !$m->isActif()) {
                $plan['reactiverMeos'][] = $m;
            }
        }
        $reactivees = [];
        foreach ($plan['reactiverActions'] as $a) { $reactivees[$a->getId()] = true; }

        // Éléments du nouveau produit : ceux créés par le remplacement et ceux ajoutés depuis
        $creesMeos    = array_flip($c['nouvelles_meos'] ?? []);
        $creesActions = array_flip($c['nouvelles_actions'] ?? []);
        $nouvellesActions = [];
        foreach ($nouveau?->getMeoProduits() ?? [] as $m) {
            if ($m->isActif()) {
                $plan['desactiverMeos'][] = $m;
                if (!isset($creesMeos[$m->getId()])) { $plan['ajoutsMeos'][] = $m; }
            }
            foreach ($m->getActions() as $a) {
                $nouvellesActions[$a->getId()] = $a;
                if ($a->isActif()) {
                    $plan['desactiverActions'][] = $a;
                    if (!isset($creesActions[$a->getId()])) { $plan['ajoutsActions'][] = $a; }
                }
            }
        }

        // Correspondance inverse : nouvelle action → anciennes actions
        $inverse = [];
        foreach ($c['actions'] ?? [] as $old => $new) {
            if (isset($anciennes[$old])) { $inverse[$new][] = $anciennes[$old]; }
        }
        // Lignes d'origine encore intactes (fiche non réenregistrée depuis)
        $origine = [];
        foreach ($c['lignes'] ?? [] as $l) {
            if ($l['etat'] === 'bascule') { $origine[$l['ligne']] = $l; }
        }

        // Toutes les lignes de fiche qui utilisent une action du nouveau produit
        $pris = [];
        foreach ($nouvellesActions as $na) {
            foreach ($na->getSuppInterActions() as $sia) {
                $fiche = $sia->getSuppInter()?->getIntervention();
                if (!$fiche) { continue; }
                $o     = $origine[$sia->getId()] ?? null;
                $cible = null;
                $etat  = 'retour';
                if ($o && (int) $o['nouvelle'] === $na->getId() && isset($anciennes[$o['ancienne']])) {
                    $cible = $anciennes[$o['ancienne']];
                } elseif (count($inverse[$na->getId()] ?? []) === 1) {
                    $cible = $inverse[$na->getId()][0];
                } elseif (!empty($inverse[$na->getId()])) {
                    $cible = $inverse[$na->getId()][0];
                    $etat  = 'a_verifier'; // action issue d'une fusion : on reprend la 1re ancienne
                } else {
                    $etat = 'sans_equivalent'; // action ajoutée sur le nouveau produit après le remplacement
                }
                $si = $sia->getSuppInter()->getId();
                if ($cible) {
                    $deja = isset($pris[$si][$cible->getId()]);
                    foreach ($sia->getSuppInter()->getSuppInterActions() as $autre) {
                        if ($autre !== $sia && $autre->getAction() === $cible) { $deja = true; }
                    }
                    if ($deja) { $etat = 'doublon'; $cible = null; }
                    else { $pris[$si][$cible->getId()] = true; }
                }
                if ($cible && !$cible->isActif() && !isset($reactivees[$cible->getId()])) {
                    $etat = 'non_reactivee'; // la ligne revient sur une action que l'on garde désactivée
                }
                $fid = $fiche->getId();
                $plan['fiches'][$fid] ??= ['fiche' => $fiche, 'archivee' => $fiche->isContratDesactive(), 'retours' => 0, 'aVerifier' => [], 'bloquees' => []];
                if ($etat === 'retour') {
                    $plan['fiches'][$fid]['retours']++;
                } elseif ($etat === 'a_verifier') {
                    $plan['fiches'][$fid]['retours']++;
                    $plan['fiches'][$fid]['aVerifier'][] = $sia;
                } else {
                    $plan['fiches'][$fid]['bloquees'][] = ['sia' => $sia, 'etat' => $etat, 'cible' => $cible];
                }
                $plan['lignes'][] = ['sia' => $sia, 'cible' => $cible, 'etat' => $etat];
            }
        }
        // Lignes laissées sur une ancienne action (non reprise ou doublon) et retirées depuis par
        // la mise à jour de la fiche : l'annulation ne peut pas les recréer.
        foreach ($c['lignes'] ?? [] as $l) {
            if ($l['etat'] !== 'bascule' && !$this->em->find(SuppInterActions::class, $l['ligne'])) {
                $plan['lignesPerdues']++;
            }
        }

        return $plan;
    }

    /** Annule un remplacement validé (une seule transaction). */
    public function annuler(RemplacementProduit $r, ?string $auteur = null, ?array $selection = null): void
    {
        if ($raison = $this->blocageAnnulation($r)) {
            throw new \LogicException($raison);
        }
        $selection ??= $this->selectionParDefaut($r);
        $plan = $this->planAnnulation($r, $selection);

        $this->em->wrapInTransaction(function () use ($r, $plan, $auteur, $selection): void {
            $now     = new \DateTime();
            $ancien  = $r->getAncienProduit();
            $nouveau = $r->getNouveauProduit();
            $prefixe = sprintf('Remplacement de %s par %s annulé le %s', $ancien->getCode(), $nouveau->getCode(), $now->format('d/m/Y'));

            // 1. L'ancien produit revient, avec les MEO et actions que le remplacement avait désactivées
            $ancien->setActif(true)->setDateDesactivation(null)->setRemplacePar(null);
            $ancien->choisirDeclinaisonsActives($selection['sous'] ?? []);
            foreach ($plan['reactiverMeos'] as $m) { $m->setActif(true)->setDateDesactivation(null); }
            foreach ($plan['reactiverActions'] as $a) { $a->setActif(true)->setDateDesactivation(null); }

            // 2. Lignes de fiche rebranchées sur les anciennes actions
            $lignes = [];
            foreach ($plan['lignes'] as $l) {
                $sia = $l['sia'];
                $lignes[] = ['ligne' => $sia->getId(), 'de' => $sia->getAction()->getId(), 'vers' => $l['cible']?->getId(), 'etat' => $l['etat']];
                if ($l['cible']) {
                    $sia->setAction($l['cible']);
                }
            }

            // 3. Le nouveau produit, ses MEO et ses actions sont désactivés
            foreach ($plan['desactiverMeos'] as $m) { $m->setActif(false)->setDateDesactivation($now); }
            foreach ($plan['desactiverActions'] as $a) { $a->setActif(false)->setDateDesactivation($now); }
            $nouveau->desactiverDeclinaisons($now);
            $nouveau->setActif(false)->setDateDesactivation($now);

            // 4. Fiches : les alertes du remplacement sont retirées, l'annulation laisse les siennes
            $ids = array_map('intval', array_keys($r->getCorrespondances()['fiches'] ?? []));
            foreach ($ids as $fid) {
                $f = $this->em->find(Intervention::class, $fid);
                $f?->retirerAlertesRemplacement($r->getId());
            }
            foreach ($plan['fiches'] as $f) {
                /** @var Intervention $fiche */
                $fiche = $f['fiche'];
                $fiche->retirerAlertesRemplacement($r->getId());
                if ($f['archivee']) { continue; }
                foreach ($f['aVerifier'] as $sia) {
                    $fiche->ajouterAlerteRemplacement('rouge', $r->getId(), sprintf(
                        '%s : sur le support « %s », l\'action « %s » venait de 2 actions fusionnées. Vérifiez que c\'est la bonne.',
                        $prefixe, $this->nomSupport($sia), $sia->getAction()->getLabel()));
                }
                foreach ($f['bloquees'] as $b) {
                    if ($b['etat'] === 'non_reactivee') {
                        $fiche->ajouterAlerteRemplacement('rouge', $r->getId(), sprintf(
                            '%s : l\'action « %s » (support « %s ») n\'a pas été réactivée. Il faut la remplacer.',
                            $prefixe, $b['cible']->getLabel(), $this->nomSupport($b['sia'])), $b['cible']->getId());
                        continue;
                    }
                    $fiche->ajouterAlerteRemplacement('rouge', $r->getId(), sprintf(
                        $b['etat'] === 'doublon'
                            ? '%s : sur le support « %s », l\'action « %s » ferait doublon avec une ligne existante. Supprimez la ligne en trop.'
                            : '%s : l\'action « %s » (support « %s ») a été ajoutée sur le nouveau produit après le remplacement et n\'existe pas sur l\'ancien. Il faut la remplacer.',
                        ...($b['etat'] === 'doublon'
                            ? [$prefixe, $this->nomSupport($b['sia']), $b['sia']->getAction()->getLabel()]
                            : [$prefixe, $b['sia']->getAction()->getLabel(), $this->nomSupport($b['sia'])])
                    ), $b['sia']->getAction()->getId());
                }
                if ($f['retours'] > 0) {
                    $fiche->ajouterAlerteRemplacement('orange', $r->getId(), sprintf(
                        '%s : %d action(s) revenue(s) automatiquement sur %s, à vérifier.', $prefixe, $f['retours'], $ancien->getCode()));
                }
            }

            // 5. Journal
            $c = $r->getCorrespondances();
            $c['annulation'] = [
                'date'                => $now->format(\DateTimeInterface::ATOM),
                'auteur'              => $auteur,
                'lignes'              => $lignes,
                'fiches'              => array_map(fn ($f) => $f['archivee'] ? 'archivee' : (($f['aVerifier'] || $f['bloquees']) ? 'rouge' : 'orange'), $plan['fiches']),
                'reactives'           => ['meos' => array_map(fn ($m) => $m->getId(), $plan['reactiverMeos']), 'actions' => array_map(fn ($a) => $a->getId(), $plan['reactiverActions'])],
                'desactives'          => ['meos' => array_map(fn ($m) => $m->getId(), $plan['desactiverMeos']), 'actions' => array_map(fn ($a) => $a->getId(), $plan['desactiverActions'])],
                'lignes_non_restaurees' => $plan['lignesPerdues'],
            ];
            $r->setCorrespondances($c)->setStatut(RemplacementProduit::ANNULE);

            $this->em->flush();
        });
    }
}
