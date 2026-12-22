<?php

namespace App\Service;

use App\Entity\Contrat;
use App\Entity\Intervention;
use App\Entity\MeoProduit;
use App\Entity\Necessaire;
use App\Entity\Plage;

/**
 * Fiche besoin d'une prestation : tout ce qu'il faut emporter pour réaliser les zones
 * d'un contrat à un horaire de début (matériel, accessoires, réutilisables, consommables,
 * produits avec leur contenant de mise en œuvre). Chaque élément n'apparaît qu'une fois.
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
    private const PAR_LIGNE = 4;
    private const HAUTEUR_FEUILLE = 1310;
    private const HAUTEUR_CARTOUCHE = 140;
    private const HAUTEUR_TITRE = 48;
    private const HAUTEUR_VIDE = 34;
    private const HAUTEUR_LIGNE = 122;
    private const HAUTEUR_LIGNE_PRODUIT = 142;

    /**
     * Horaires de début du contrat, rangés comme dans le planning des fiches d'intervention :
     * par demi-journée (le matin commence avant 12 h) puis par jour.
     *
     * @return array<string, array<int, array<string, list<string>>>> [periode][id du jour][« 08:00 »] => zones
     */
    public function planning(Contrat $contrat): array
    {
        $planning = [self::MATIN => [], self::APRES_MIDI => []];
        foreach ($contrat->getInterventions() as $fiche) {
            foreach ($fiche->getPlages() as $plage) {
                if (self::estComplete($plage)) {
                    $planning[self::periode($plage)][$plage->getJourDeLaSemaine()->getId()][$plage->getHeureDebut()->format('H:i')][] = (string) $fiche->getZonesClient()?->getNom();
                }
            }
        }
        foreach ($planning as &$jours) {
            foreach ($jours as &$heures) {
                ksort($heures);
            }
            unset($heures);
        }
        unset($jours);

        return $planning;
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
     * Toutes les fiches à réaliser ce jour-là. Une fiche faite deux fois dans la journée n'est
     * comptée qu'une fois, avec l'horaire demandé s'il en fait partie.
     *
     * @return list<array{fiche: Intervention, zone: string, debut: string, fin: string}> triées par heure
     */
    public function fichesDuJour(Contrat $contrat, int $jourId, string $debut): array
    {
        $liste = [];
        foreach ($contrat->getInterventions() as $fiche) {
            foreach ($fiche->getPlages() as $plage) {
                if (!self::estComplete($plage) || $plage->getJourDeLaSemaine()->getId() !== $jourId) {
                    continue;
                }
                $d = $plage->getHeureDebut()->format('H:i');
                if (!isset($liste[$fiche->getId()]) || $d === $debut) {
                    $liste[$fiche->getId()] = ['fiche' => $fiche, 'zone' => (string) $fiche->getZonesClient()?->getNom(), 'debut' => $d, 'fin' => $plage->getHeureFin()->format('H:i')];
                }
            }
        }
        usort($liste, fn (array $a, array $b) => [$a['debut'], $a['fin'], $a['zone']] <=> [$b['debut'], $b['fin'], $b['zone']]);

        return $liste;
    }

    /**
     * Éléments nécessaires à ces fiches, sans doublon, triés par code dans chaque rubrique.
     * « frequences » n'est rempli que si l'élément ne sert qu'à des actions périodiques.
     *
     * @param iterable<Intervention> $fiches
     *
     * @return array<string, array{titre: string, elements: list<array{code: string, necessaire: ?Necessaire, meo: ?MeoProduit, frequences: list<string>}>}>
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
                            self::ajouter($rubriques[$type], (string) $n->getId(), $n->getCode(), $n, null, $frequence);
                        }
                    }
                    $meo = $action->getMeoProduit();
                    if ($meo?->getProduit() && !self::estAucun($meo->getProduit()->getCode())) {
                        $dosage = $meo->getMoyenDosage();
                        // Deux dilutions du même produit dans le même contenant = deux contenants à préparer.
                        $cle = implode('|', [$meo->getProduit()->getId(), $meo->getContenant()?->getId(), $dosage?->getId(), $meo->getVolumeProduit()]);
                        self::ajouter($rubriques['produit'], $cle, $meo->getProduit()->getCode().($dosage?->getCode() ? '.'.$dosage->getCode() : ''), null, $meo, $frequence);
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
            $hauteur = $cle === 'produit' ? self::HAUTEUR_LIGNE_PRODUIT : self::HAUTEUR_LIGNE;
            $lignes = array_chunk($rubrique['elements'], self::PAR_LIGNE);
            $bloc = null;
            foreach ($lignes ?: [null] as $ligne) {
                $besoin = ($bloc === null ? self::HAUTEUR_TITRE : 0) + ($ligne === null ? self::HAUTEUR_VIDE : $hauteur);
                if ($besoin > $reste && end($pages) !== []) {
                    $suite = $bloc !== null;
                    $pages[] = [];
                    $reste = self::HAUTEUR_FEUILLE - self::HAUTEUR_CARTOUCHE;
                    $bloc = null;
                    $besoin = self::HAUTEUR_TITRE + ($ligne === null ? self::HAUTEUR_VIDE : $hauteur);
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

    private static function ajouter(array &$rubrique, string $cle, ?string $code, ?Necessaire $necessaire, ?MeoProduit $meo, string $frequence): void
    {
        $rubrique[$cle] ??= ['code' => (string) $code, 'necessaire' => $necessaire, 'meo' => $meo, 'frequences' => [], 'courant' => false];
        if ($frequence === '') {
            $rubrique[$cle]['courant'] = true;
        } else {
            $rubrique[$cle]['frequences'][$frequence] = true;
        }
    }
}
