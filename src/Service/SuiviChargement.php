<?php

namespace App\Service;

use App\Entity\Contrat;
use App\Entity\FicheChargement;
use App\Entity\FicheChargementIntervention;
use App\Entity\FicheChargementLigne;
use App\Entity\Intervention;
use App\Entity\JourDeLaSemaine;
use App\Entity\User;
use App\Repository\FicheChargementRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Quantités enregistrées des fiches des besoins au chargement : retrouve la fiche d'une
 * prestation, l'enregistre, et la passe « à revoir » quand les besoins ont changé depuis.
 *
 * Une prestation est recalculée à partir des horaires (App\Service\FicheBesoin) : elle est
 * reliée à sa fiche enregistrée par le jour, la demi-journée et les fiches d'intervention en commun.
 */
class SuiviChargement
{
    public function __construct(
        private readonly FicheBesoin $ficheBesoin,
        private readonly FicheChargementRepository $chargements,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * Prestations du contrat avec leur fiche enregistrée (null si les quantités n'ont jamais été saisies).
     *
     * @return list<array{jourId: int, periode: string, debut: string, fin: string, fiches: array, chargement: ?FicheChargement}>
     */
    public function prestations(Contrat $contrat): array
    {
        $prestations = $this->ficheBesoin->prestations($contrat);
        $enregistrees = $this->chargements->findBy(['contrat' => $contrat], ['id' => 'ASC']);

        // Toutes les paires possibles, celle qui partage le plus de fiches d'abord.
        $paires = [];
        foreach ($prestations as $i => $p) {
            $prestations[$i]['chargement'] = null;
            foreach ($enregistrees as $j => $c) {
                if ($c->getJourDeLaSemaine()->getId() !== $p['jourId'] || $c->getPeriode() !== $p['periode']) {
                    continue;
                }
                $communes = 0;
                foreach ($c->getInterventions() as $ci) {
                    $communes += isset($p['fiches'][$ci->getIntervention()?->getId()]) ? 1 : 0;
                }
                if ($communes || $c->getHeureDebut()->format('H:i') === $p['debut']) {
                    $paires[] = [$communes, $i, $j];
                }
            }
        }
        usort($paires, fn (array $a, array $b) => $b[0] <=> $a[0]);
        $prises = [];
        foreach ($paires as [, $i, $j]) {
            if ($prestations[$i]['chargement'] === null && !isset($prises[$j])) {
                $prestations[$i]['chargement'] = $enregistrees[$j];
                $prises[$j] = true;
            }
        }

        return $prestations;
    }

    /** Fiche enregistrée de la prestation qui commence ce jour-là à cet horaire. */
    public function chargement(Contrat $contrat, int $jourId, string $debut): ?FicheChargement
    {
        foreach ($this->prestations($contrat) as $p) {
            if ($p['jourId'] === $jourId && $p['debut'] === $debut) {
                return $p['chargement'];
            }
        }

        return null;
    }

    /**
     * Fiches d'intervention cochées d'avance : le choix enregistré, plus les fiches arrivées
     * depuis dans la plage ; sans enregistrement, toutes celles de la plage.
     *
     * @param array{prestation: array, autres: array} $selection voir FicheBesoin::prestation()
     *
     * @return list<int>
     */
    public function fichesCochees(array $selection, ?FicheChargement $chargement): array
    {
        $cochees = array_fill_keys(array_keys($selection['prestation']['fiches']), true);
        foreach ($chargement?->getInterventions() ?? [] as $ci) {
            $id = $ci->getIntervention()?->getId();
            if ($id && isset(($selection['prestation']['fiches'] + $selection['autres'])[$id])) {
                $cochees[$id] = $ci->isRetenue();
            }
        }

        return array_keys(array_filter($cochees)) ?: array_keys($selection['prestation']['fiches']);
    }

    /**
     * Quantités enregistrées, par clé d'élément (voir FicheBesoin::cle()).
     *
     * @return array<string, ?int>
     */
    public function quantites(?FicheChargement $chargement): array
    {
        $quantites = [];
        foreach ($chargement?->getLignes() ?? [] as $l) {
            $quantites[FicheBesoin::cle($l->getNecessaire(), $l->getMeoProduit())] = $l->getQuantite();
        }

        return $quantites;
    }

    /**
     * Enregistre les quantités d'une prestation et éteint « Quantité à revoir ».
     *
     * @param array{prestation: array, autres: array} $selection
     * @param list<int>                               $retenues  ids des fiches d'intervention cochées
     * @param array                                   $besoins   voir FicheBesoin::besoins()
     * @param array<string, mixed>                    $quantites saisies, par clé d'élément
     */
    public function enregistrer(Contrat $contrat, JourDeLaSemaine $jour, array $selection, array $retenues, array $besoins, array $quantites, ?User $par): FicheChargement
    {
        $p = $selection['prestation'];
        $chargement = $this->chargement($contrat, $p['jourId'], $p['debut']) ?? new FicheChargement($contrat, $jour, $p['periode']);
        $chargement->valider($p['debut'], $p['fin'], $par);

        $chargement->getInterventions()->clear();
        foreach ($p['fiches'] + $selection['autres'] as $id => $f) {
            $retenue = in_array($id, $retenues, true);
            if ($retenue || isset($p['fiches'][$id])) {
                $chargement->getInterventions()->add(new FicheChargementIntervention($chargement, $f['fiche'], $f['zone'], $retenue, $this->empreinte($f['fiche'], $p['jourId'])));
            }
        }

        $chargement->getLignes()->clear();
        foreach ($besoins as $rubrique) {
            foreach ($rubrique['elements'] as $e) {
                $chargement->getLignes()->add(new FicheChargementLigne($chargement, $e['necessaire'], $e['meo'], self::nombre($quantites[$e['cle']] ?? null)));
            }
        }

        $this->em->persist($chargement);
        $this->em->flush();

        return $chargement;
    }

    /** Passe en orange les fiches enregistrées du contrat dont les besoins ont changé. */
    public function verifier(Contrat $contrat): void
    {
        $this->signaler($contrat);
        $this->em->flush();
    }

    /** Même vérification pour tous les contrats actifs qui ont des quantités enregistrées. */
    public function verifierTout(): void
    {
        $contrats = [];
        foreach ($this->chargements->findAll() as $c) {
            $contrats[$c->getContrat()->getId()] = $c->getContrat();
        }
        foreach ($contrats as $contrat) {
            $this->signaler($contrat);
        }
        $this->em->flush();
    }

    private function signaler(Contrat $contrat): void
    {
        if (!$contrat->isActif()) {
            return;
        }
        $fichesDe = [];
        foreach ($this->prestations($contrat) as $p) {
            if ($p['chargement']) {
                $fichesDe[$p['chargement']->getId()] = $p['fiches'];
            }
        }
        foreach ($this->chargements->findBy(['contrat' => $contrat]) as $chargement) {
            $raisons = $this->changements($chargement, $fichesDe[$chargement->getId()] ?? []);
            if ($raisons) {
                $chargement->signalerARevoir($raisons);
            }
        }
    }

    /**
     * @param array<int, array{fiche: Intervention, zone: string}> $fiches fiches actuelles de la plage
     *
     * @return list<string>
     */
    private function changements(FicheChargement $chargement, array $fiches): array
    {
        $jourId = $chargement->getJourDeLaSemaine()->getId();
        $raisons = [];
        $retenues = [];
        foreach ($chargement->getInterventions() as $ci) {
            $fiche = $ci->getIntervention();
            unset($fiches[$fiche?->getId()]);
            if (!$ci->isRetenue()) {
                continue;
            }
            if (!$fiche) {
                $raisons[] = 'Fiche supprimée : '.$ci->getZone();
            } elseif ($this->empreinte($fiche, $jourId) !== $ci->getEmpreinte()) {
                $raisons[] = 'Fiche modifiée : '.$ci->getZone();
            }
            if ($fiche) {
                $retenues[] = $fiche;
            }
        }
        foreach ($fiches as $f) {
            $raisons[] = 'Fiche ajoutée : '.$f['zone'];
        }
        if ($raisons) {
            return $raisons;
        }

        // Fiches inchangées, mais une action ou un produit a pu être modifié par l'admin.
        $actuels = [];
        foreach ($this->ficheBesoin->besoins($retenues) as $rubrique) {
            array_push($actuels, ...array_column($rubrique['elements'], 'cle'));
        }
        $enregistres = array_keys($this->quantites($chargement));

        return array_diff($actuels, $enregistres) || array_diff($enregistres, $actuels)
            ? ['Matériel ou produit modifié dans une action'] : [];
    }

    /** Résumé de ce qui, dans une fiche d'intervention, joue sur les quantités à emporter ce jour-là. */
    private function empreinte(Intervention $fiche, int $jourId): string
    {
        $horaires = [];
        foreach ($fiche->getPlages() as $plage) {
            if ($plage->getJourDeLaSemaine()?->getId() === $jourId) {
                $horaires[] = $plage->getHeureDebut()?->format('H:i').'-'.$plage->getHeureFin()?->format('H:i');
            }
        }
        $actions = [];
        foreach ($fiche->getSuppInters() as $support) {
            foreach ($support->getSuppInterActions() as $ligne) {
                $actions[] = $support->getSupportClient()?->getId().'|'.$ligne->getAction()?->getId().'|'.trim((string) $ligne->getFrequence());
            }
        }
        sort($horaires);
        sort($actions);

        return sha1(json_encode([$horaires, $fiche->getNbTravailleur(), $actions]));
    }

    /** Quantité saisie : un nombre entier, ou null si la case est vide ou illisible. */
    private static function nombre(mixed $saisie): ?int
    {
        $saisie = is_scalar($saisie) ? trim((string) $saisie) : '';

        return preg_match('/^\d{1,4}$/', $saisie) ? (int) $saisie : null;
    }
}
