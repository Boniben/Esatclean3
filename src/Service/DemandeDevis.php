<?php

namespace App\Service;

use App\Entity\Fournisseur;
use App\Entity\Necessaire;
use App\Entity\Produit;
use App\Entity\SousConsommable;
use App\Entity\SousProduit;
use App\Repository\ModeleDevisRepository;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Twig\Environment;

/**
 * Demande de devis d'un fournisseur : toutes ses références actives, de produits ou de
 * consommables. Rien n'est enregistré : les quantités saisies ne servent qu'au PDF.
 */
class DemandeDevis
{
    /** Type (dans l'adresse) => mot du titre. */
    public const TYPES = ['produits' => 'PRODUITS', 'consommables' => 'CONSOMMABLES'];

    public const COLIS_MAX = 9999;

    public function __construct(
        private readonly ModeleDevisRepository $modeles,
        private readonly Environment $twig,
        #[Autowire('%kernel.project_dir%')] private readonly string $racine,
    ) {
    }

    /** Nombre de références actives chez ce fournisseur. */
    public function compter(Fournisseur $fournisseur, string $type): int
    {
        return count($this->articles($fournisseur, $type));
    }

    /**
     * Lignes du document, rangées par surface d'application préférentielle pour les produits
     * (« Autres » pour ceux sans surface), sans rubrique pour les consommables.
     *
     * @param array<string, mixed> $quantites clé de ligne => nombre de colis demandés
     *
     * @return list<array{titre: ?string, couleur: ?string, lignes: list<array{cle: string, article: Produit|SousProduit|Necessaire|SousConsommable, nom: string, colis: ?int, total: ?int}>}>
     */
    public function sections(Fournisseur $fournisseur, string $type, array $quantites = [], bool $seulementDemandees = false): array
    {
        $sections = [];
        foreach ($this->articles($fournisseur, $type) as $cle => $article) {
            $colis = self::nombreDeColis($quantites[$cle] ?? null);
            if ($seulementDemandees && !$colis) {
                continue;
            }
            $produit = $article instanceof SousProduit ? $article->getProduit() : $article;
            $surface = $produit instanceof Produit ? $produit->getSurfaceApplication() : null;
            $rang = $surface?->getId() ?? PHP_INT_MAX;
            $sections[$rang] ??= [
                'titre' => $surface ? (string) $surface->getNom() : ($type === 'produits' ? 'Autres' : null),
                'couleur' => $surface?->getCouleur() ?: '#F8CBAD',
                'lignes' => [],
            ];
            $sections[$rang]['lignes'][] = [
                'cle' => $cle,
                'article' => $article,
                'nom' => (string) ($article instanceof SousProduit || $article instanceof SousConsommable ? $article->getNomComplet() : $article->getNom()),
                'colis' => $colis,
                'total' => $colis && $article->getQuantiteColis() ? $colis * $article->getQuantiteColis() : null,
            ];
        }
        ksort($sections);
        // Aucun produit n'a de surface : le bandeau « Autres » seul n'apporte rien.
        if (array_keys($sections) === [PHP_INT_MAX]) {
            $sections[PHP_INT_MAX]['titre'] = null;
        }

        return array_values($sections);
    }

    /** Contenu du PDF A4. */
    public function pdf(Fournisseur $fournisseur, string $type, array $quantites, bool $seulementDemandees): string
    {
        $logo = $this->racine.'/public/PictoDiversPNG/logo-anais.png';
        $html = $this->twig->render('demande_devis/pdf.html.twig', [
            'fournisseur' => $fournisseur,
            'modele' => $this->modeles->courant(),
            'type' => self::TYPES[$type],
            'sections' => $this->sections($fournisseur, $type, $quantites, $seulementDemandees),
            'logo' => is_file($logo) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logo)) : null,
        ]);

        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setDefaultFont('Helvetica');
        // Dossier du projet : le temporaire de Windows n'est pas toujours accessible à Apache.
        $cache = $this->racine.'/var/dompdf';
        if (!is_dir($cache)) {
            mkdir($cache, 0775, true);
        }
        $options->setTempDir($cache);
        $options->setFontCache($cache);
        $dompdf = new Dompdf($options);
        $dompdf->setPaper('A4');
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();
        $dompdf->getCanvas()->page_text(500, 812, 'Page {PAGE_NUM} / {PAGE_COUNT}', $dompdf->getFontMetrics()->getFont('Helvetica'), 8);

        return (string) $dompdf->output();
    }

    /** « demande-de-devis-produits-sodipren-2026-12-23.pdf » */
    public function nomFichier(Fournisseur $fournisseur, string $type): string
    {
        $nom = (new AsciiSlugger('fr'))->slug((string) $fournisseur->getNom())->lower()->truncate(60);

        return sprintf('demande-de-devis-%s-%s-%s.pdf', $type, $nom, date('Y-m-d'));
    }

    private static function nombreDeColis(mixed $saisie): ?int
    {
        $nombre = is_scalar($saisie) && ctype_digit(trim((string) $saisie)) ? (int) $saisie : 0;

        return $nombre > 0 ? min($nombre, self::COLIS_MAX) : null;
    }

    /**
     * Références actives du fournisseur, triées par code. Un article qui a des déclinaisons
     * actives est remplacé par elles.
     *
     * @return array<string, Produit|SousProduit|Necessaire|SousConsommable> clé de ligne (« a12 », « s3 ») => article
     */
    private function articles(Fournisseur $fournisseur, string $type): array
    {
        [$directs, $declinaisons] = $type === 'produits'
            ? [$fournisseur->getProduits(), $fournisseur->getSousProduits()]
            : [$fournisseur->getConsommables(), $fournisseur->getSousConsommables()];

        $articles = [];
        foreach ($directs as $a) {
            if ($a->isActif() && !$a->getDeclinaisonsActives()) {
                $articles['a'.$a->getId()] = $a;
            }
        }
        foreach ($declinaisons as $s) {
            if ($s->isActif() && $s->getParent()?->isActif()) {
                $articles[$s->getCleFiche()] = $s;
            }
        }
        uasort($articles, fn ($a, $b) => strnatcasecmp((string) $a->getCode(), (string) $b->getCode()));

        return $articles;
    }
}
