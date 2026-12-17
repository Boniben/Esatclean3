<?php

namespace App\Service;

use App\Entity\Contrat;
use App\Entity\Intervention;
use App\Entity\ZonesClient;
use App\Repository\SommaireRubriqueRepository;

/**
 * Construit le sommaire d'un contrat : rubriques fixes (modifiables dans l'admin)
 * et, sous la rubrique « liste des zones », un point par fiche d'intervention.
 */
class Sommaire
{
    public function __construct(private SommaireRubriqueRepository $rubriques)
    {
    }

    /**
     * Fiches du contrat dans l'ordre du sommaire : ordre de création (zone puis fiche),
     * sauf si on a déplacé des points (sommaireOrdre) ; une fiche jamais déplacée va à la fin.
     * « rang » = n° de la fiche dans sa zone (pour « (fiche 2) »).
     *
     * @return array<int, array{intervention: Intervention, zone: ZonesClient, rang: int, nbFichesZone: int, num: int}>
     */
    public function fiches(Contrat $contrat): array
    {
        $liste = [];
        $zones = $contrat->getSitesClient()->getZonesClients()->toArray();
        usort($zones, fn ($a, $b) => $a->getId() <=> $b->getId());
        foreach ($zones as $zone) {
            $fiches = $zone->getInterventions()
                ->filter(fn (Intervention $i) => $i->getContrat() && $i->getContrat()->getId() === $contrat->getId())
                ->toArray();
            usort($fiches, fn ($a, $b) => $a->getId() <=> $b->getId());
            foreach ($fiches as $rang => $fiche) {
                $liste[] = ['intervention' => $fiche, 'zone' => $zone, 'rang' => $rang + 1, 'nbFichesZone' => count($fiches), 'creation' => count($liste)];
            }
        }
        usort($liste, function ($a, $b) {
            $oa = $a['intervention']->getSommaireOrdre();
            $ob = $b['intervention']->getSommaireOrdre();

            return [$oa === null, $oa, $a['creation']] <=> [$ob === null, $ob, $b['creation']];
        });
        foreach ($liste as $n => &$f) {
            $f['num'] = $n + 1;
        }

        return $liste;
    }

    /** Fige l'ordre donné (liste de fiches) dans sommaireOrdre = 1, 2, 3… */
    public function figerOrdre(array $fiches): void
    {
        foreach (array_values($fiches) as $n => $fiche) {
            $fiche->setSommaireOrdre($n + 1);
        }
    }

    /**
     * Répartit le sommaire en feuilles A4. Hauteurs en px d'écran (feuille 980 × 1386,
     * cadre utile ≈ 1110 px sous le cartouche) ; un point et son détail ne sont jamais coupés.
     * Les rubriques après la liste des zones restent ensemble (bloc « fin »).
     */
    public function pages(Contrat $contrat): array
    {
        $section = fn (string $lettre, string $titre, bool $suite = false) => ['type' => 'section', 'lettre' => $lettre, 'titre' => $titre, 'suite' => $suite, 'liste' => false, 'h' => 46];

        $elements = [];
        $fin      = [];
        $titreListe = null;
        $lettreListe = null;
        $points   = $this->fiches($contrat);
        foreach ($this->rubriques->findOrdonnees() as $i => $r) {
            $lettre = self::lettre($i);
            if ($r->isListeZones() && $titreListe === null) {
                $titreListe  = $r->getTitre();
                $lettreListe = $lettre;
                $elements[]  = ['liste' => true] + $section($lettre, $r->getTitre());
                foreach ($points as $p) {
                    $elements[] = $p + ['type' => 'point', 'h' => 38 + 22 * count($p['intervention']->getSommaireLignes())];
                }
                if (!$points) {
                    $elements[] = ['type' => 'vide', 'h' => 38];
                }
            } elseif ($titreListe === null) {
                $elements[] = $section($lettre, $r->getTitre());
            } else {
                $fin[] = $section($lettre, $r->getTitre());
            }
        }
        if ($fin) {
            $elements[] = ['type' => 'fin', 'sections' => $fin, 'h' => 46 * count($fin) + 16];
        }

        $budget = 1110;
        $suite  = 34;
        $pages  = [[]];
        $reste  = $budget;
        foreach ($elements as $el) {
            if ($el['h'] > $reste - $suite && $pages[count($pages) - 1]) {
                $pages[count($pages) - 1][] = ['type' => 'suite'];
                $pages[] = [];
                $reste   = $budget;
                if ($el['type'] === 'point') {
                    $entete = ['liste' => true] + $section($lettreListe, $titreListe, true);
                    $pages[count($pages) - 1][] = $entete;
                    $reste -= $entete['h'];
                }
            }
            $pages[count($pages) - 1][] = $el;
            $reste -= $el['h'];
        }

        return ['pages' => $pages, 'nbPoints' => count($points)];
    }

    /** 0 → A, 1 → B… 25 → Z, 26 → AA */
    public static function lettre(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }
}
