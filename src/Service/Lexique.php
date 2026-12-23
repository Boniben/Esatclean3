<?php

namespace App\Service;

use App\Entity\Necessaire;
use App\Entity\Produit;
use App\Entity\Declinaison;
use App\Entity\TypeNecessaire;
use App\Repository\LexiqueAImprimerRepository;
use App\Repository\NecessaireRepository;
use App\Repository\ProduitRepository;
use App\Repository\TypeNecessaireRepository;

/**
 * Lexique : le classeur papier qui reprend toutes les données (un porte-vue par élément).
 * Une famille = les produits (« produit ») ou un type de nécessaire (son id : « 3 »).
 * Chaque famille a un sommaire (actifs), un historique des codes (actifs + désactivés)
 * et une fiche descriptive par élément actif.
 */
class Lexique
{
    public const ICONES = ['materiel' => '🧹', 'reutilisable' => '♻️', 'accessoire' => '🧤', 'tache' => '✋', 'support' => '🪟', 'consommable' => '🧻'];

    public function __construct(
        private readonly TypeNecessaireRepository $types,
        private readonly NecessaireRepository $necessaires,
        private readonly ProduitRepository $produits,
        private readonly LexiqueAImprimerRepository $aImprimer,
    ) {
    }

    /** Famille d'un élément du lexique, ou null si l'objet n'en fait pas partie. */
    public static function familleDe(?object $e): ?string
    {
        return match (true) {
            $e instanceof Declinaison => self::familleDe($e->getParent()),
            $e instanceof Produit => 'produit',
            $e instanceof Necessaire => $e->getTypeNecessaire()?->getId() ? (string) $e->getTypeNecessaire()->getId() : null,
            default => null,
        };
    }

    /**
     * Toutes les familles, dans l'ordre des boutons : types de nécessaire puis produits.
     *
     * @return list<array{cle: string, libelle: string, icone: string, nb: int}> nb = documents à imprimer
     */
    public function familles(): array
    {
        $nb = $this->aImprimer->compterParFamille();
        $familles = [];
        foreach ($this->types->findBy([], ['id' => 'ASC']) as $t) {
            $familles[] = $this->decrire((string) $t->getId(), $t, $nb);
        }
        $familles[] = $this->decrire('produit', null, $nb);

        return $familles;
    }

    /** @return array{cle: string, libelle: string, icone: string, nb: int}|null */
    public function famille(string $cle): ?array
    {
        if ($cle === 'produit') {
            return $this->decrire('produit', null, $this->aImprimer->compterParFamille());
        }
        $type = ctype_digit($cle) ? $this->types->find((int) $cle) : null;

        return $type ? $this->decrire($cle, $type, $this->aImprimer->compterParFamille()) : null;
    }

    /**
     * Éléments d'une famille triés par code, chaque article suivi de ses sous-consommables ou sous-produits.
     *
     * @return list<Produit|Necessaire|Declinaison>
     */
    public function elements(string $cle, bool $avecDesactives = false): array
    {
        $critere = $avecDesactives ? [] : ['actif' => true];
        $liste = $cle === 'produit'
            ? $this->produits->findBy($critere)
            : $this->necessaires->findBy($critere + ['type_necessaire' => (int) $cle]);

        usort($liste, fn ($a, $b) => strnatcasecmp((string) $a->getCode(), (string) $b->getCode()) ?: strnatcasecmp((string) $a->getNom(), (string) $b->getNom()));

        $avecSous = [];
        foreach ($liste as $e) {
            $avecSous[] = $e;
            array_push($avecSous, ...($avecDesactives ? $e->getDeclinaisons()->toArray() : $e->getDeclinaisonsActives()));
        }

        return $avecSous;
    }

    /** Clé sans accent du type de nécessaire (« tache », « materiel »…), ou « produit ». */
    public static function genre(array $famille): string
    {
        return $famille['cle'] === 'produit' ? 'produit' : strtr(mb_strtolower($famille['libelle']), ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'â' => 'a']);
    }

    /** Titre des documents imprimés : « TACHES », « SUPPORTS DE REALISATION »… */
    public static function pluriel(array $famille): string
    {
        return match (self::genre($famille)) {
            'tache' => 'TACHES',
            'materiel' => 'MATERIELS',
            'reutilisable' => 'REUTILISABLES',
            'accessoire' => 'ACCESSOIRES',
            'support' => 'SUPPORTS DE REALISATION',
            'consommable' => 'CONSOMMABLES',
            'produit' => 'PRODUITS',
            default => mb_strtoupper(self::genre($famille)).'S',
        };
    }

    /**
     * Sommaire (éléments actifs) découpé en parties selon la famille :
     * tâches sans / avec action chimique, matériels non mécanisés / mécanisés,
     * produits par surface d'application préférentielle (« Autres » pour les produits sans surface).
     *
     * @return list<array{titre: ?string, couleur: ?string, elements: list<Produit|Necessaire|Declinaison>}>
     */
    public function sections(array $famille): array
    {
        $elements = $this->elements($famille['cle']);
        $partager = function (callable $critere, array $parties) use ($elements): array {
            $sections = [];
            foreach ($parties as $valeur => [$titre, $couleur]) {
                $sections[] = ['titre' => $titre, 'couleur' => $couleur, 'elements' => array_values(array_filter($elements, fn ($e) => $critere($e) === (bool) $valeur))];
            }

            return $sections;
        };

        switch (self::genre($famille)) {
            case 'tache':
                return $partager(fn ($e) => $e->isActionChimique(), [
                    0 => ['Partie 1 : tâches sans action chimique', '#9DC3E6'],
                    1 => ['Partie 2 : tâches avec action chimique', '#D59AD0'],
                ]);
            case 'materiel':
                return $partager(fn ($e) => $e->isMecanise(), [
                    0 => ['Partie 1 : matériel non mécanisé', '#9DC3E6'],
                    1 => ['Partie 2 : matériel mécanisé', '#D59AD0'],
                ]);
            case 'produit':
                $parSurface = [];
                foreach ($elements as $e) {
                    $sa = ($e instanceof Declinaison ? $e->getParent() : $e)->getSurfaceApplication();
                    $id = $sa?->getId() ?? PHP_INT_MAX;
                    $parSurface[$id] ??= ['titre' => $sa ? (string) $sa->getNom() : 'Autres', 'couleur' => $sa?->getCouleur() ?: '#F8CBAD', 'elements' => []];
                    $parSurface[$id]['elements'][] = $e;
                }
                ksort($parSurface);

                return array_values($parSurface);
            default:
                return [['titre' => null, 'couleur' => null, 'elements' => $elements]];
        }
    }

    /**
     * Répartit le sommaire en feuilles A4, chacune en $colonnes colonnes. Un bandeau de partie
     * est répété (« suite ») en haut d'une colonne qui continue une partie.
     *
     * @return list<list<list<array{bandeau?: array, element?: object, suite?: bool}>>> feuilles > colonnes > lignes
     */
    public static function paginer(array $sections, int $colonnes, int $hauteurColonne, int $hauteurLigne, int $hauteurBandeau, int $ecart): array
    {
        $feuilles = [];
        $colonne = [];
        $reste = $hauteurColonne;
        $toutesColonnes = [];
        $fermer = function () use (&$colonne, &$reste, &$toutesColonnes, $hauteurColonne) {
            $toutesColonnes[] = $colonne;
            $colonne = [];
            $reste = $hauteurColonne;
        };
        foreach ($sections as $section) {
            if (!$section['elements'] && $section['titre'] === null) {
                continue;
            }
            $avecBandeau = $section['titre'] !== null;
            $debut = true;
            $elements = $section['elements'] ?: [null];
            foreach ($elements as $e) {
                $besoin = $hauteurLigne + ($debut && $avecBandeau ? $hauteurBandeau + ($colonne ? $ecart : 0) : 0);
                if ($besoin > $reste && $colonne) {
                    $fermer();
                    $besoin = $hauteurLigne + ($avecBandeau ? $hauteurBandeau : 0);
                    if ($avecBandeau) {
                        $colonne[] = ['bandeau' => $section, 'suite' => !$debut, 'ecart' => false];
                    }
                } elseif ($debut && $avecBandeau) {
                    $colonne[] = ['bandeau' => $section, 'suite' => false, 'ecart' => (bool) $colonne];
                }
                $colonne[] = ['element' => $e];
                $reste -= $besoin;
                $debut = false;
            }
        }
        if ($colonne || !$toutesColonnes) {
            $fermer();
        }

        return array_chunk($toutesColonnes, $colonnes);
    }

    private function decrire(string $cle, ?TypeNecessaire $type, array $nb): array
    {
        $nom = $type ? (string) $type->getNom() : 'Produit';
        $sansAccent = strtr(mb_strtolower($nom), ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'â' => 'a']);

        return [
            'cle' => $cle,
            'libelle' => $nom,
            'icone' => $type ? (self::ICONES[$sansAccent] ?? '🧰') : '🧴',
            'nb' => $nb[$cle] ?? 0,
            // Mot placé devant le code dans les documents : « Tâche « T.01 » ».
            'etiquette' => match ($type ? $sansAccent : 'produit') {
                'tache' => 'Tâche', 'materiel' => 'Matériel', 'reutilisable' => 'Réutilisable',
                'accessoire' => 'Accessoire', 'support' => 'Support', 'consommable' => 'Consommable',
                'produit' => 'Produit', default => $nom,
            },
        ];
    }
}
