<?php

namespace App\Controller;

use App\Service\ImageImport;
use App\Entity\Contenant;
use App\Entity\MeoProduit;
use App\Entity\MoyenDosage;
use App\Entity\Produit;
use App\Entity\RemplacementProduit;
use App\Entity\TempsContact;
use App\Entity\UniteVolume;
use App\Repository\ProduitRepository;
use App\Repository\RemplacementProduitRepository;
use App\Service\RemplacementProduitService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use App\Repository\NecessaireRepository;
use App\Repository\FournisseurRepository;
use App\Repository\SurfaceApplicationRepository;
use App\Repository\TempsContactRepository;
use App\Repository\TemperatureRepository;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Assistant « Remplacer un produit » (changement de fournisseur), réservé à l'admin.
 * Étapes : 1 nouveau produit, 2 mises en œuvre, 3 actions, 4 récapitulatif.
 * Chaque étape est enregistrée en brouillon : rien ne change dans l'application avant « Valider ».
 */
#[Route('/remplacement-produit')]
#[IsGranted('ROLE_ADMIN')]
final class RemplacementProduitController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $em,
        private RemplacementProduitService $service,
    ) {
    }

    /** Historique des remplacements + choix du produit à remplacer. */
    #[Route('', name: 'app_remplacement_produit_index', methods: ['GET'])]
    public function index(RemplacementProduitRepository $repo, ProduitRepository $produits): Response
    {
        return $this->render('remplacement_produit/index.html.twig', [
            'remplacements' => $repo->findHistorique(),
            'produits'      => array_filter($produits->findAllActif(), fn (Produit $p) => $p->getCode() !== 'P.00'),
        ]);
    }

    /** Démarre (ou reprend) le remplacement d'un produit. */
    #[Route('/demarrer/{id}', name: 'app_remplacement_produit_demarrer', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function demarrer(Produit $produit, RemplacementProduitRepository $repo): Response
    {
        if (!$produit->isActif() || $produit->getCode() === 'P.00') {
            $this->addFlash('danger', 'Seul un produit actif (autre que « Pas de produit ») peut être remplacé.');
            return $this->redirectToRoute('app_remplacement_produit_index');
        }

        $r = $repo->findBrouillon($produit);
        if ($r) {
            $this->addFlash('info', 'Un remplacement de ce produit était en cours : vous le reprenez là où vous l\'aviez laissé.');
        } else {
            $r = new RemplacementProduit($produit, $this->getUser()?->getUserIdentifier());
            $this->service->initialiser($r);
            $this->em->persist($r);
            $this->em->flush();
        }

        return $this->redirectToRoute('app_remplacement_produit_etape', ['id' => $r->getId(), 'n' => $r->getEtape()]);
    }

    #[Route('/{id}/etape/{n}', name: 'app_remplacement_produit_etape', methods: ['GET', 'POST'], requirements: ['id' => '\d+', 'n' => '[1-4]'])]
    public function etape(RemplacementProduit $r, int $n, Request $request, NecessaireRepository $necessaires, TemperatureRepository $temperatures, FournisseurRepository $fournisseurs, SurfaceApplicationRepository $surfaces, TempsContactRepository $tempsContacts): Response
    {
        if (!$r->isBrouillon()) {
            return $this->redirectToRoute('app_remplacement_produit_show', ['id' => $r->getId()]);
        }
        if (!$r->getAncienProduit() || !$r->getAncienProduit()->isActif()) {
            $this->addFlash('danger', 'Le produit à remplacer n\'est plus actif : ce brouillon ne peut pas aboutir. Abandonnez-le.');
            return $this->redirectToRoute('app_remplacement_produit_index');
        }
        if ($n > $r->getEtape()) {
            return $this->redirectToRoute('app_remplacement_produit_etape', ['id' => $r->getId(), 'n' => $r->getEtape()]);
        }

        $choix   = $r->getChoix();
        $erreurs = [];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('remplacement' . $r->getId(), $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Jeton invalide.');
            }
            $suivante = $n + 1;

            if ($n === 1) {
                $choix['nom']     = trim($request->request->getString('nom'));
                $choix['code']    = trim($request->request->getString('code'));
                $choix['couleur'] = trim($request->request->getString('couleur')) ?: null;
                if ($choix['nom'] === '') {
                    $erreurs[] = 'Indiquez le nom du nouveau produit.';
                }
                if ($choix['code'] === '') {
                    $erreurs[] = 'Indiquez le code du nouveau produit.';
                } elseif ($this->service->codePris($choix['code'])) {
                    $erreurs[] = sprintf('Le code « %s » est déjà utilisé par un autre produit.', $choix['code']);
                }

                // Informations propres au nouveau produit : saisies à neuf (rien n'est recopié).
                $choix['referenceClient'] = mb_substr(trim($request->request->getString('referenceClient')), 0, 25) ?: null;
                $ph = str_replace([',', ' '], ['.', ''], trim($request->request->getString('ph')));
                if ($ph !== '' && (!is_numeric($ph) || (float) $ph < 0 || (float) $ph > 14)) {
                    $erreurs[] = 'Le pH doit être un nombre entre 0 et 14 (ex. 7,5).';
                    $ph = '';
                }
                $choix['ph'] = $ph !== '' ? $ph : null;
                $choix['actionsChimiques'] = array_values(array_unique(array_map('intval', $request->request->all('actionsChimiques'))));
                $choix['temperatures']     = array_values(array_unique(array_map('intval', $request->request->all('temperatures'))));
                $choix['fournisseurs'] = array_values(array_unique(array_map('intval', $request->request->all('fournisseurs'))));
                if (count($choix['fournisseurs']) > 3) {
                    $erreurs[] = 'Un produit a au plus 3 fournisseurs.';
                }
                $choix['surfaceApplication'] = $request->request->getInt('surfaceApplication') ?: null;
                $choix['tempsContact'] = $request->request->getInt('tempsContact') ?: null;
                $precisions = trim($request->request->getString('precisionsUtilisation'));
                if (mb_strlen($precisions) > 500) {
                    $erreurs[] = 'Les précisions d\'utilisation font au plus 500 caractères (environ 3 lignes).';
                }
                $choix['precisionsUtilisation'] = $precisions !== '' ? $precisions : null;

                $photo = $request->files->get('photo');
                if ($photo instanceof UploadedFile && $photo->isValid()) {
                    if (!in_array($photo->getMimeType(), ImageImport::TYPES_ACCEPTES, true)) {
                        $erreurs[] = ImageImport::MESSAGE_TYPE;
                    } else {
                        $this->service->supprimerPhotoBrouillon($choix);
                        $choix['photo'] = $this->service->rangerPhotoBrouillon($r, $photo);
                    }
                } elseif ($request->request->getBoolean('retirer_photo')) {
                    $this->service->supprimerPhotoBrouillon($choix);
                    $choix['photo'] = null;
                }
            } elseif ($n === 2) {
                $meos = [];
                foreach ($request->request->all('meos') as $id => $c) {
                    $mode = in_array($c['mode'] ?? '', [RemplacementProduitService::GARDER, RemplacementProduitService::MODIFIER, RemplacementProduitService::ABANDONNER], true)
                        ? $c['mode'] : RemplacementProduitService::GARDER;
                    $vol = str_replace(',', '.', trim((string) ($c['volume'] ?? '')));
                    if ($mode === RemplacementProduitService::MODIFIER && $vol !== '' && !is_numeric($vol)) {
                        $erreurs[] = sprintf('MEO produit n°%d : le volume « %s » n\'est pas un nombre.', $id, $c['volume']);
                        $vol = '';
                    }
                    $meos[(int) $id] = [
                        'mode'      => $mode,
                        'contenant' => ($c['contenant'] ?? '') !== '' ? (int) $c['contenant'] : null,
                        'volume'    => $vol !== '' ? (float) $vol : null,
                        'unite'     => ($c['unite'] ?? '') !== '' ? (int) $c['unite'] : null,
                        'dosage'    => ($c['dosage'] ?? '') !== '' ? (int) $c['dosage'] : null,
                        'temps'     => ($c['temps'] ?? '') !== '' ? (int) $c['temps'] : null,
                    ];
                    // Une MEO modifiée doit rester complète, comme sur la page « Créer une MEO produit ».
                    if ($mode === RemplacementProduitService::MODIFIER) {
                        $v = $meos[(int) $id];
                        $manques = (new MeoProduit())
                            ->setContenant($v['contenant'] ? $this->em->find(Contenant::class, $v['contenant']) : null)
                            ->setVolumeProduit($v['volume'])
                            ->setUniteVolume($v['unite'] ? $this->em->find(UniteVolume::class, $v['unite']) : null)
                            ->setMoyenDosage($v['dosage'] ? $this->em->find(MoyenDosage::class, $v['dosage']) : null)
                            ->setTempsContact($v['temps'] ? $this->em->find(TempsContact::class, $v['temps']) : null)
                            ->getManques();
                        if ($manques) {
                            $erreurs[] = sprintf('MEO produit n°%d : il manque %s.', $id, implode(', ', $manques));
                        }
                    }
                }
                $choix['meos'] = $meos;
                $r->setChoix($choix);
                $plan = $this->service->plan($r);
                if ($plan['groupesMeo'] === []) {
                    $erreurs[] = 'Gardez au moins une MEO produit : sinon, désactivez simplement le produit.';
                }
                // Avertissement : des MEO deviennent identiques → doublons possibles sur des fiches
                if (!$erreurs && $plan['fusions'] !== [] && !$request->request->getBoolean('confirmer_fusion')) {
                    $this->addFlash('warning', 'Des MEO produit deviennent identiques : lisez l\'avertissement en bas de page, puis modifiez vos choix ou cochez « Continuer quand même ».');
                    $suivante = 2;
                }
            } elseif ($n === 3) {
                $actions = [];
                $cochees = array_map('intval', $request->request->all('actions'));
                foreach (array_map('intval', $request->request->all('liste')) as $id) {
                    $actions[$id] = in_array($id, $cochees, true);
                }
                $choix['actions'] = $actions;
            }

            if (!$erreurs) {
                $choix['etape'] = max($r->getEtape(), $suivante);
                $r->setChoix($choix);
                $this->em->flush();

                return $this->redirectToRoute('app_remplacement_produit_etape', ['id' => $r->getId(), 'n' => min($suivante, 4)]);
            }
            $r->setChoix($choix); // réaffiche la saisie (non enregistrée)
            $this->em->detach($r);
        }

        $plan = $this->service->plan($r);

        return $this->render('remplacement_produit/etape' . $n . '.html.twig', [
            'r'        => $r,
            'n'        => $n,
            'choix'    => $r->getChoix(),
            'erreurs'  => $erreurs,
            'plan'     => $plan,
            'vues'     => $this->vuesMeo($r, $plan),
            'listes'   => $n === 2 ? $this->listesMeo() : [],
            'rouges'   => $this->service->fichesRouges($plan),
            'oranges'  => $this->service->fichesOranges($plan),
            'service'  => $this->service,
            'actionsChimiques' => $n === 1 || $n === 4 ? $necessaires->findActionsChimiquesActives() : [],
            'temperatures'     => $n === 1 || $n === 4 ? $temperatures->findAllActif() : [],
            'fournisseurs'     => $n === 1 || $n === 4 ? $fournisseurs->findAllActif() : [],
            'surfaces'         => $n === 1 || $n === 4 ? $surfaces->findAllActif() : [],
            'tempsContacts'    => $n === 1 || $n === 4 ? $tempsContacts->findAllActif() : [],
        ], new Response(status: $erreurs ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK)); // 422 : sinon Turbo n'affiche pas les erreurs
    }

    /** Aperçu de la photo choisie à l'étape 1 (pas encore rangée dans PhotoProduit/). */
    #[Route('/{id}/photo', name: 'app_remplacement_produit_photo', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function photo(RemplacementProduit $r): Response
    {
        $chemin = $this->service->cheminPhotoBrouillon($r->getChoix());
        if (!$chemin) {
            throw $this->createNotFoundException();
        }

        return new BinaryFileResponse($chemin);
    }

    #[Route('/{id}/valider', name: 'app_remplacement_produit_valider', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function valider(RemplacementProduit $r, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('remplacement' . $r->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton invalide.');
        }
        if (!$r->isBrouillon() || $r->getEtape() < 4) {
            return $this->redirectToRoute('app_remplacement_produit_index');
        }
        $choix = $r->getChoix();
        if (trim((string) ($choix['nom'] ?? '')) === '' || $this->service->codePris((string) ($choix['code'] ?? ''))) {
            $this->addFlash('danger', 'Le nom est vide ou le code est déjà pris : corrigez l\'étape 1.');
            return $this->redirectToRoute('app_remplacement_produit_etape', ['id' => $r->getId(), 'n' => 1]);
        }

        $nouveau = $this->service->appliquer($r);
        $this->addFlash('success', sprintf('Le produit %s a été remplacé par %s.', $r->getAncienLibelle(), $nouveau->getLibelle()));

        return $this->redirectToRoute('app_remplacement_produit_show', ['id' => $r->getId()]);
    }

    #[Route('/{id}/abandonner', name: 'app_remplacement_produit_abandonner', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function abandonner(RemplacementProduit $r, Request $request): Response
    {
        if ($r->isBrouillon() && $this->isCsrfTokenValid('remplacement' . $r->getId(), $request->request->getString('_token'))) {
            $this->service->supprimerPhotoBrouillon($r->getChoix());
            $this->em->remove($r);
            $this->em->flush();
            $this->addFlash('success', 'Brouillon de remplacement abandonné : rien n\'a été modifié.');
        }

        return $this->redirectToRoute('app_remplacement_produit_index');
    }

    /** Page d'impact de l'annulation (GET) puis annulation (POST). */
    #[Route('/{id}/annuler', name: 'app_remplacement_produit_annuler', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function annuler(RemplacementProduit $r, Request $request): Response
    {
        $blocage = $this->service->blocageAnnulation($r);
        // Choix des MEO / actions à réactiver (cases cochées) ; par défaut, ce que le remplacement avait désactivé
        $source    = $request->isMethod('POST') ? $request->request : $request->query;
        $selection = $source->getBoolean('choix')
            ? ['meos' => array_map('intval', $source->all('meos')), 'actions' => array_map('intval', $source->all('actions')),
               'sous' => array_map('intval', $source->all('sous'))]
            : null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('annuler' . $r->getId(), $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Jeton invalide.');
            }
            if ($blocage) {
                $this->addFlash('danger', $blocage);
            } else {
                $this->service->annuler($r, $this->getUser()?->getUserIdentifier(), $selection);
                $this->addFlash('success', sprintf('Remplacement annulé : %s est de nouveau actif, %s est désactivé.',
                    $r->getAncienLibelle(), $r->getNouveauLibelle()));
            }

            return $this->redirectToRoute('app_remplacement_produit_show', ['id' => $r->getId()]);
        }

        return $this->render('remplacement_produit/annuler.html.twig', [
            'r'       => $r,
            'blocage' => $blocage,
            'plan'      => $blocage ? null : $this->service->planAnnulation($r, $selection),
            'candidats' => $blocage ? [] : $this->service->candidatsReactivation($r),
            'selection' => $selection ?? $this->service->selectionParDefaut($r),
            'service'   => $this->service,
        ]);
    }

    #[Route('/{id}', name: 'app_remplacement_produit_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(RemplacementProduit $r): Response
    {
        if ($r->isBrouillon()) {
            return $this->redirectToRoute('app_remplacement_produit_etape', ['id' => $r->getId(), 'n' => $r->getEtape()]);
        }
        $c = $r->getCorrespondances();

        return $this->render('remplacement_produit/show.html.twig', [
            'r'        => $r,
            'c'        => $c,
            'fiches'   => $this->em->getRepository(\App\Entity\Intervention::class)->findBy(['id' => array_keys($c['fiches'] ?? [])]),
        ]);
    }

    /** Listes de choix de l'étape 2 : données actives seulement. */
    private function listesMeo(): array
    {
        $actifs = fn (string $classe, string $tri) => $this->em->getRepository($classe)->findBy(['actif' => true], [$tri => 'ASC']);

        return [
            'contenants' => $actifs(Contenant::class, 'nom'),
            'dosages'    => $actifs(MoyenDosage::class, 'nom'),
            'temps'      => $actifs(TempsContact::class, 'tempsContact'),
            'unites'     => $this->em->getRepository(UniteVolume::class)->findBy([], ['nom' => 'ASC']),
        ];
    }

    /**
     * Données d'affichage des pictos MEO « avant / après » : clé = id de l'ancienne MEO.
     * Le picto « après » utilise le code et la couleur du nouveau produit.
     */
    private function vuesMeo(RemplacementProduit $r, array $plan): array
    {
        $choix = $r->getChoix();
        $vues  = [];
        foreach ($plan['meos'] as $pm) {
            $v = $pm['choix'];
            $vues[$pm['ancienne']->getId()] = [
                'code'      => $choix['code'] ?? '?',
                'couleur'   => $choix['couleur'] ?? null,
                'contenant' => $v['contenant'] ? $this->em->find(Contenant::class, $v['contenant']) : null,
                'volume'    => $v['volume'],
                'unite'     => $v['unite'] ? $this->em->find(UniteVolume::class, $v['unite']) : null,
                'dosage'    => $v['dosage'] ? $this->em->find(MoyenDosage::class, $v['dosage']) : null,
                'temps'     => $v['temps'] ? $this->em->find(TempsContact::class, $v['temps']) : null,
            ];
        }

        return $vues;
    }
}
