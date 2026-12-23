<?php

namespace App\Service;

use App\Entity\Client;
use App\Entity\Declinaison;
use App\Entity\Magnet;
use App\Entity\MagnetAImprimer;
use App\Entity\MeoProduit;
use App\Entity\Necessaire;
use App\Entity\Produit;
use App\Entity\SousConsommable;
use App\Entity\SousProduit;
use App\Entity\Temperature;
use App\Entity\TypeNecessaire;
use App\Repository\ClientRepository;
use App\Repository\MagnetAImprimerRepository;
use App\Repository\MagnetRepository;
use App\Repository\MeoProduitRepository;
use App\Repository\NecessaireRepository;
use App\Repository\ProduitRepository;
use App\Repository\SousConsommableRepository;
use App\Repository\SousProduitRepository;
use App\Repository\TemperatureRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Réimpression des magnets en lot : familles de données qui ont des magnets, listes
 * d'éléments (nom, code) et liste des « nouveaux magnets à imprimer ».
 * Un élément est désigné par une clé « cible:id » (ex. « produit:12 »).
 */
class MagnetLot
{
    /** Ordre d'affichage des familles : cible => [libellé, icône]. */
    public const FAMILLES = [
        Magnet::CIBLE_PRODUIT => ['Produits', '🧴'],
        Magnet::CIBLE_MEO => ['MEO produits', '🧪'],
        Magnet::CIBLE_NECESSAIRE => ['Nécessaires', '🧰'],
        Magnet::CIBLE_CLIENT => ['Clients', '🏢'],
        Magnet::CIBLE_TEMPERATURE => ['Températures', '🌡️'],
    ];

    private const ROUTES = [
        Magnet::CIBLE_PRODUIT => 'app_magnet_produit',
        Magnet::CIBLE_MEO => 'app_magnet_meo_produit',
        Magnet::CIBLE_NECESSAIRE => 'app_magnet_necessaire',
        MagnetAImprimer::CIBLE_SOUS_CONSOMMABLE => 'app_magnet_sous_consommable',
        MagnetAImprimer::CIBLE_SOUS_PRODUIT => 'app_magnet_sous_produit',
        Magnet::CIBLE_CLIENT => 'app_magnet_client',
        Magnet::CIBLE_TEMPERATURE => 'app_magnet_temperature',
    ];

    /** @var Magnet[]|null */
    private ?array $modeles = null;

    public function __construct(
        private readonly MagnetRepository $magnets,
        private readonly MagnetAImprimerRepository $aImprimer,
        private readonly ProduitRepository $produits,
        private readonly MeoProduitRepository $meos,
        private readonly NecessaireRepository $necessaires,
        private readonly SousConsommableRepository $sousConsommables,
        private readonly SousProduitRepository $sousProduits,
        private readonly ClientRepository $clients,
        private readonly TemperatureRepository $temperatures,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * Familles qui ont au moins un élément avec un modèle de magnet. Les nécessaires sont
     * séparés par type (comme la liste des nécessaires).
     *
     * @return list<array{famille: string, libelle: string, icone: string, type: ?TypeNecessaire, nb: int}>
     */
    public function familles(): array
    {
        $resultat = [];
        foreach (self::FAMILLES as $famille => [$libelle, $icone]) {
            $elements = $this->elementsActifs($famille);
            if ($famille !== Magnet::CIBLE_NECESSAIRE) {
                if ($elements) {
                    $resultat[] = ['famille' => $famille, 'libelle' => $libelle, 'icone' => $icone, 'type' => null, 'nb' => count($elements)];
                }
                continue;
            }
            $parType = [];
            foreach ($elements as $n) {
                $t = $n->getTypeNecessaire();
                $parType[$t?->getId() ?? 0] ??= ['type' => $t, 'nb' => 0];
                ++$parType[$t?->getId() ?? 0]['nb'];
            }
            uasort($parType, fn ($a, $b) => strcasecmp((string) $a['type']?->getNom(), (string) $b['type']?->getNom()));
            foreach ($parType as $g) {
                $resultat[] = ['famille' => $famille, 'libelle' => $libelle.' : '.($g['type']?->getNom() ?? 'sans type'), 'icone' => $icone, 'type' => $g['type'], 'nb' => $g['nb']];
            }
        }

        return $resultat;
    }

    /**
     * Lignes d'une famille (et d'un type de nécessaire) : éléments actifs qui ont un modèle.
     *
     * @return list<array{cle: string, nom: string, code: string, url: string, nb_modeles: int}>
     */
    public function lignes(string $famille, ?int $typeId = null): array
    {
        $elements = $this->elementsActifs($famille);
        if ($famille === Magnet::CIBLE_NECESSAIRE) {
            $elements = array_filter($elements, fn (Necessaire|SousConsommable $n) => ($n->getTypeNecessaire()?->getId() ?? 0) === (int) $typeId);
        }
        $lignes = array_map(fn ($e) => $this->ligne($e), $elements);
        usort($lignes, fn ($a, $b) => strnatcasecmp($a['nom'], $b['nom']));

        return $lignes;
    }

    /**
     * Lignes « Nouveaux magnets à imprimer » (les plus récentes d'abord). Les données
     * supprimées, désactivées ou sans modèle de magnet sont ignorées.
     *
     * @return list<array{cle: string, nom: string, code: string, url: string, nb_modeles: int, famille: string, motif: string, date: \DateTimeInterface}>
     */
    public function nouveaux(): array
    {
        $lignes = [];
        foreach ($this->aImprimer->findTous() as $a) {
            $element = $this->element($a->getCle());
            if (!$element || !$this->modelesPour($element)) {
                continue;
            }
            $lignes[] = $this->ligne($element) + [
                'famille' => $element instanceof Declinaison ? $element::libelleType().'s' : (self::FAMILLES[$a->getCible()][0] ?? $a->getCible()),
                'motif' => $a->getLibelleMotif(),
                'date' => $a->getDateSignalement(),
            ];
        }

        return $lignes;
    }

    /** Élément actif désigné par « cible:id », ou null. */
    public function element(string $cle): Produit|Necessaire|Declinaison|Client|MeoProduit|Temperature|null
    {
        if (!preg_match('/^([a-z_]+):(\d+)$/', $cle, $m)) {
            return null;
        }
        $repo = match ($m[1]) {
            Magnet::CIBLE_PRODUIT => $this->produits,
            Magnet::CIBLE_MEO => $this->meos,
            Magnet::CIBLE_NECESSAIRE => $this->necessaires,
            MagnetAImprimer::CIBLE_SOUS_CONSOMMABLE => $this->sousConsommables,
            MagnetAImprimer::CIBLE_SOUS_PRODUIT => $this->sousProduits,
            Magnet::CIBLE_CLIENT => $this->clients,
            Magnet::CIBLE_TEMPERATURE => $this->temperatures,
            default => null,
        };
        $element = $repo?->find((int) $m[2]);

        if ($element instanceof Declinaison && $element->getParent()?->isActif() === false) {
            return null;
        }

        return $element && $element->isActif() !== false ? $element : null;
    }

    /** « Produit Enzypin (P.07) », pour les titres de la page d'impression. */
    public function titre(Produit|Necessaire|Declinaison|Client|MeoProduit|Temperature $element): string
    {
        $l = $this->ligne($element);
        $famille = match (true) {
            $element instanceof Produit => 'Produit',
            $element instanceof MeoProduit => 'MEO',
            $element instanceof Necessaire => (string) ($element->getTypeNecessaire()?->getNom() ?? 'Nécessaire'),
            $element instanceof Declinaison => $element::libelleType(),
            $element instanceof Client => 'Client',
            default => 'Température',
        };

        return $famille.' '.$l['nom'].($l['code'] !== '' ? ' ('.$l['code'].')' : '');
    }

    /** @return Magnet[] */
    public function modelesPour(Produit|Necessaire|Declinaison|Client|MeoProduit|Temperature $element): array
    {
        return array_values(array_filter($this->modeles(), fn (Magnet $m) => $m->convientPour($element)));
    }

    /** « P.07.D2 – sceau » : code MEO et contenant. */
    public static function libelleMeo(MeoProduit $meo): string
    {
        return trim(self::codeMeo($meo).($meo->getContenant() ? ' – '.$meo->getContenant()->getNom() : ''), ' –');
    }

    public static function codeMeo(MeoProduit $meo): string
    {
        return (string) $meo->getProduit()?->getCode().($meo->getMoyenDosage() ? '.'.$meo->getMoyenDosage()->getCode() : '');
    }

    /** @return array{cle: string, nom: string, code: string, url: string, nb_modeles: int} */
    private function ligne(Produit|Necessaire|Declinaison|Client|MeoProduit|Temperature $e): array
    {
        $cible = match (true) {
            $e instanceof Produit => Magnet::CIBLE_PRODUIT,
            $e instanceof MeoProduit => Magnet::CIBLE_MEO,
            $e instanceof Necessaire => Magnet::CIBLE_NECESSAIRE,
            $e instanceof SousConsommable => MagnetAImprimer::CIBLE_SOUS_CONSOMMABLE,
            $e instanceof SousProduit => MagnetAImprimer::CIBLE_SOUS_PRODUIT,
            $e instanceof Client => Magnet::CIBLE_CLIENT,
            default => Magnet::CIBLE_TEMPERATURE,
        };
        [$nom, $code] = match (true) {
            $e instanceof MeoProduit => [trim($e->getProduit()?->getNom().($e->getContenant() ? ' – '.$e->getContenant()->getNom() : ''), ' –'), self::codeMeo($e)],
            $e instanceof Produit, $e instanceof Necessaire => [(string) $e->getNom(), (string) $e->getCode()],
            $e instanceof Declinaison => [$e->getNomComplet(), $e->getCode()],
            default => [(string) $e->getNom(), ''],
        };

        return [
            'cle' => $cible.':'.$e->getId(),
            'nom' => $nom,
            'code' => $code,
            'url' => $this->urls->generate(self::ROUTES[$cible], ['id' => $e->getId()]),
            'nb_modeles' => count($this->modelesPour($e)),
        ];
    }

    /** Éléments actifs de la famille qui ont au moins un modèle de magnet. */
    private function elementsActifs(string $famille): array
    {
        if (!array_filter($this->modeles(), fn (Magnet $m) => $m->getCible() === $famille)) {
            return [];
        }
        $elements = match ($famille) {
            // Chaque produit est suivi de ses sous-produits.
            Magnet::CIBLE_PRODUIT => array_merge(...array_map(fn (Produit $p) => [$p, ...$p->getSousProduitsActifs()], $this->produits->findAllActif())),
            Magnet::CIBLE_MEO => array_filter($this->meos->findAllActif(), fn (MeoProduit $m) => $m->getProduit()?->isActif() !== false),
            // Chaque consommable est suivi de ses sous-consommables.
            Magnet::CIBLE_NECESSAIRE => array_merge(...array_map(fn (Necessaire $n) => [$n, ...$n->getSousConsommablesActifs()], $this->necessaires->findAllActif())),
            Magnet::CIBLE_CLIENT => $this->clients->findAllActif(),
            Magnet::CIBLE_TEMPERATURE => $this->temperatures->findAllActif(),
            default => [],
        };

        return array_values(array_filter($elements, fn ($e) => $this->modelesPour($e) !== []));
    }

    /** @return Magnet[] */
    private function modeles(): array
    {
        return $this->modeles ??= $this->magnets->findBy([], ['nom' => 'ASC']);
    }
}
