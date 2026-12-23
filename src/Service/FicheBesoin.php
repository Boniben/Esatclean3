<?php

namespace App\Service;

use App\Entity\Contrat;
use App\Entity\Declinaison;
use App\Entity\Intervention;
use App\Entity\MeoProduit;
use App\Entity\Necessaire;
use App\Entity\Plage;

/**
 * Fiche des besoins au chargement d'une prestation : tout ce qu'il faut emporter pour réaliser les zones
 * d'un contrat sur une plage horaire (matériel, accessoires, réutilisables, consommables,
 * produits avec leur contenant de mise en œuvre). Chaque élément n'apparaît qu'une fois.
 * Un consommable ou un produit qui a des déclinaisons actives (tailles, contenances) est remplacé
 * par elles ; ce qu'elles n'ont pas (contenant, dosage, couleur…) vient de l'article principal.
 */
class FicheBesoin
{
    public const MATIN = 'matin';
    public const APRES_MIDI = 'apres-midi';

    /** Rubriques de la fiche, dans l'ordre d'impression (clé = type de nécessaire sans accent). */
    private const RUBRIQUES = [
        'materiel' => 'Matériel',
        'accessoire' => 'Accessoires',
        'reutilisable' => 'Réutilisables',
        'consommable' => 'Consommables',
        'produit' => 'Produits et contenants de mise en œuvre',
    ];

    /** Mise en page (px, feuille de 980 × 1386 comme le sommaire de contrat). */
    private const PAR_LIGNE = 5;
    private const HAUTEUR_FEUILLE = 1310;
    private const HAUTEUR_CARTOUCHE = 140;
    private const HAUTEUR_TITRE = 48;
    private const HAUTEUR_VIDE = 34;
    private const HAUTEUR_LIGNE = 82;

    /**
     * Prestations d'un contrat : les fiches du même jour et de la même demi-journée dont les
     * horaires se suivent ou se chevauchent forment une seule plage (8:00-10:00 et 8:59-11:00
     * donnent 8:00-11:00). Le matin commence avant 12 h, comme dans le planning des fiches.
     *
     * @return list<array{jourId: int, periode: string, debut: string, fin: string, fiches: array<int, array{fiche: Intervention, zone: string, debut: string, fin: string}>}>
     */
    public function prestations(Contrat $contrat): array
    {
        $groupes = [];
        foreach ($contrat->getInterventions() as $fiche) {
            foreach ($fiche->getPlages() as $plage) {
                if (self::estComplete($plage)) {
                    $groupes[$plage->getJourDeLaSemaine()->getId().'|'.self::periode($plage)][] = [
                        'fiche' => $fiche,
                        'zone' => (string) $fiche->getZonesClient()?->getNom(),
                        'debut' => $plage->getHeureDebut()->format('H:i'),
                        'fin' => $plage->getHeureFin()->format('H:i'),
                    ];
                }
            }
        }

        $prestations = [];
        foreach ($groupes as $cle => $lignes) {
            [$jourId, $periode] = explode('|', $cle);
            usort($lignes, fn (array $a, array $b) => [$a['debut'], $a['fin'], $a['zone']] <=> [$b['debut'], $b['fin'], $b['zone']]);
            $courante = null;
            foreach ($lignes as $l) {
                if ($courante === null || $l['debut'] > $prestations[$courante]['fin']) {
                    $prestations[] = ['jourId' => (int) $jourId, 'periode' => $periode, 'debut' => $l['debut'], 'fin' => $l['fin'], 'fiches' => []];
                    $courante = array_key_last($prestations);
                }
                $prestations[$courante]['fin'] = max($prestations[$courante]['fin'], $l['fin']);
                $prestations[$courante]['fiches'][$l['fiche']->getId()] ??= $l;
            }
        }

        return $prestations;
    }

    /**
     * Prestation d'un jour commençant à cet horaire, avec les autres fiches du même jour
     * (hors plage) que l'on peut y ajouter à la main.
     *
     * @return array{prestation: array, autres: array<int, array{fiche: Intervention, zone: string, debut: string, fin: string}>}|null
     */
    public function prestation(Contrat $contrat, int $jourId, string $debut): ?array
    {
        $duJour = array_filter($this->prestations($contrat), fn (array $p) => $p['jourId'] === $jourId);
        foreach ($duJour as $p) {
            if ($p['debut'] === $debut) {
                $autres = [];
                foreach ($duJour as $autre) {
                    $autres += array_diff_key($autre['fiches'], $p['fiches']);
                }

                return ['prestation' => $p, 'autres' => $autres];
            }
        }

        return null;
    }

    /**
     * Fiches d'intervention du contrat sans aucun horaire : elles n'entrent dans aucune plage.
     *
     * @return list<Intervention>
     */
    public function fichesSansHoraire(Contrat $contrat): array
    {
        return array_values(array_filter(
            $contrat->getInterventions()->toArray(),
            fn (Intervention $i) => !$i->getPlages()->exists(fn ($k, Plage $p) => self::estComplete($p))
        ));
    }

    /**
     * Éléments nécessaires à ces fiches, sans doublon, triés par code dans chaque rubrique.
     * « frequences » n'est rempli que si l'élément ne sert qu'à des actions périodiques.
     *
     * @param iterable<Intervention> $fiches
     *
     * @return array<string, array{titre: string, elements: list<array{cle: string, code: string, necessaire: ?Necessaire, meo: ?MeoProduit, sous: ?Declinaison, frequences: list<string>}>}>
     */
    public function besoins(iterable $fiches): array
    {
        $rubriques = array_map(fn () => [], self::RUBRIQUES);
        foreach ($fiches as $fiche) {
            foreach ($fiche->getSuppInters() as $support) {
                foreach ($support->getSuppInterActions() as $ligne) {
                    $action = $ligne->getAction();
                    if (!$action) {
                        continue;
                    }
                    $frequence = trim((string) $ligne->getFrequence());
                    foreach ($action->getNecessaire() as $n) {
                        $type = self::cleType($n);
                        if (isset($rubriques[$type]) && !self::estAucun($n->getCode())) {
                            foreach ($n->getDeclinaisonsActives() ?: [null] as $sous) {
                                self::ajouter($rubriques[$type], $sous?->getCode() ?? $n->getCode(), $n, null, $sous, $frequence);
                            }
                        }
                    }
                    $meo = $action->getMeoProduit();
                    if ($meo?->getProduit() && !self::estAucun($meo->getProduit()->getCode())) {
                        $dosage = $meo->getMoyenDosage();
                        foreach ($meo->getProduit()->getDeclinaisonsActives() ?: [null] as $sous) {
                            $code = $sous?->getCode() ?? $meo->getProduit()->getCode();
                            self::ajouter($rubriques['produit'], $code.($dosage?->getCode() ? '.'.$dosage->getCode() : ''), null, $meo, $sous, $frequence);
                        }
                    }
                }
            }
        }

        $resultat = [];
        foreach (self::RUBRIQUES as $cle => $titre) {
            $elements = array_values($rubriques[$cle]);
            usort($elements, fn (array $a, array $b) => strnatcasecmp($a['code'], $b['code']));
            foreach ($elements as &$e) {
                $e['frequences'] = $e['courant'] ? [] : array_keys($e['frequences']);
                unset($e['courant']);
            }
            unset($e);
            $resultat[$cle] = ['titre' => $titre, 'elements' => $elements];
        }

        return $resultat;
    }

    /**
     * Répartit les rubriques sur des feuilles A4 : une ligne n'est jamais coupée et un titre
     * n'est jamais seul en bas de feuille.
     *
     * @return list<list<array{cle: string, titre: string, suite: bool, lignes: list<list<array>>}>>
     */
    public function pages(array $besoins, int $nbZones): array
    {
        $pages = [[]];
        // Première feuille : bandeau de la plage et liste des zones (deux par ligne).
        $reste = self::HAUTEUR_FEUILLE - self::HAUTEUR_CARTOUCHE - 60 - 28 * (int) ceil($nbZones / 2);
        foreach ($besoins as $cle => $rubrique) {
            $lignes = array_chunk($rubrique['elements'], self::PAR_LIGNE);
            $bloc = null;
            foreach ($lignes ?: [null] as $ligne) {
                $besoin = ($bloc === null ? self::HAUTEUR_TITRE : 0) + ($ligne === null ? self::HAUTEUR_VIDE : self::HAUTEUR_LIGNE);
                if ($besoin > $reste && end($pages) !== []) {
                    $suite = $bloc !== null;
                    $pages[] = [];
                    $reste = self::HAUTEUR_FEUILLE - self::HAUTEUR_CARTOUCHE;
                    $bloc = null;
                    $besoin = self::HAUTEUR_TITRE + ($ligne === null ? self::HAUTEUR_VIDE : self::HAUTEUR_LIGNE);
                } else {
                    $suite = false;
                }
                $page = array_key_last($pages);
                if ($bloc === null) {
                    $pages[$page][] = ['cle' => $cle, 'titre' => $rubrique['titre'], 'suite' => $suite, 'lignes' => []];
                    $bloc = array_key_last($pages[$page]);
                }
                if ($ligne !== null) {
                    $pages[$page][$bloc]['lignes'][] = $ligne;
                }
                $reste -= $besoin;
            }
        }

        return $pages;
    }

    /**
     * Clé d'un élément de la fiche : « n12 » pour un nécessaire, « p7-4-2-20 » pour un produit.
     * Deux dilutions du même produit dans le même contenant = deux contenants à préparer.
     * Une déclinaison ajoute la sienne à la fin (« n12-s3 »).
     */
    public static function cle(?Necessaire $necessaire, ?MeoProduit $meo, ?Declinaison $sous = null): string
    {
        return ($necessaire
            ? 'n'.$necessaire->getId()
            : 'p'.implode('-', [$meo?->getProduit()?->getId(), $meo?->getContenant()?->getId(), $meo?->getMoyenDosage()?->getId(), $meo?->getVolumeProduit()])).($sous ? '-'.$sous->getCleFiche() : '');
    }

    private static function estComplete(Plage $plage): bool
    {
        return $plage->getJourDeLaSemaine() && $plage->getHeureDebut() && $plage->getHeureFin();
    }

    private static function periode(Plage $plage): string
    {
        return (int) $plage->getHeureDebut()->format('H') < 12 ? self::MATIN : self::APRES_MIDI;
    }

    /** Les codes « .00 » veulent dire « aucun » (pas d'accessoire, pas de produit, à la main). */
    private static function estAucun(?string $code): bool
    {
        return str_ends_with((string) $code, '.00');
    }

    private static function cleType(Necessaire $n): string
    {
        $nom = strtr(mb_strtolower((string) $n->getTypeNecessaire()?->getNom()), ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'â' => 'a']);

        return rtrim($nom, 's');
    }

    private static function ajouter(array &$rubrique, ?string $code, ?Necessaire $necessaire, ?MeoProduit $meo, ?Declinaison $sous, string $frequence): void
    {
        $cle = self::cle($necessaire, $meo, $sous);
        $rubrique[$cle] ??= ['cle' => $cle, 'code' => (string) $code, 'necessaire' => $necessaire, 'meo' => $meo, 'sous' => $sous, 'frequences' => [], 'courant' => false];
        if ($frequence === '') {
            $rubrique[$cle]['courant'] = true;
        } else {
            $rubrique[$cle]['frequences'][$frequence] = true;
        }
    }
}
