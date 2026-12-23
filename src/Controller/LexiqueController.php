<?php

namespace App\Controller;

use App\Entity\LexiqueAImprimer;
use App\Entity\SousConsommable;
use App\Repository\LexiqueAImprimerRepository;
use App\Service\Lexique;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Lexique (classeur papier des données) : menu par famille, sommaire, historique des codes
 * et fiches descriptives.
 * Consultation ouverte à tous, visiteur compris, sans impression ; impression, voyants et
 * « C'est imprimé » pour les moniteurs et l'administrateur (demande de Benjamin, 21/12).
 */
#[Route('/lexique')]
final class LexiqueController extends AbstractController
{
    /** Lignes par colonne d'une feuille de l'historique des codes. */
    private const LIGNES_HISTORIQUE = 34;

    public function __construct(
        private readonly Lexique $lexique,
        private readonly LexiqueAImprimerRepository $aImprimer,
    ) {
    }

    /** Choix de la famille (accès des non-administrateurs, depuis l'accueil). */
    #[Route('', name: 'app_lexique_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('lexique/index.html.twig', ['familles' => $this->lexique->familles()]);
    }

    #[Route('/{famille}', name: 'app_lexique_menu', requirements: ['famille' => 'produit|\d+'], methods: ['GET'])]
    public function menu(string $famille): Response
    {
        $f = $this->familleOu404($famille);
        $fiches = $this->aImprimer->fichesDeLaFamille($famille);

        return $this->render('lexique/menu.html.twig', [
            'f' => $f,
            'sommaire' => $this->aImprimer->documentDeLaFamille($famille, LexiqueAImprimer::SOMMAIRE),
            'historique' => $this->aImprimer->documentDeLaFamille($famille, LexiqueAImprimer::HISTORIQUE),
            'nbFichesAImprimer' => \count($fiches),
            'nbActifs' => \count($this->lexique->elements($famille)),
        ]);
    }

    #[Route('/{famille}/sommaire', name: 'app_lexique_sommaire', requirements: ['famille' => 'produit|\d+'], methods: ['GET'])]
    public function sommaire(string $famille): Response
    {
        return $this->liste($famille, LexiqueAImprimer::SOMMAIRE);
    }

    #[Route('/{famille}/historique', name: 'app_lexique_historique', requirements: ['famille' => 'produit|\d+'], methods: ['GET'])]
    public function historique(string $famille): Response
    {
        return $this->liste($famille, LexiqueAImprimer::HISTORIQUE);
    }

    #[Route('/{famille}/fiches', name: 'app_lexique_fiches', requirements: ['famille' => 'produit|\d+'], methods: ['GET'])]
    public function fiches(string $famille): Response
    {
        return $this->render('lexique/fiches.html.twig', [
            'f' => $this->familleOu404($famille),
            'elements' => $this->lexique->elements($famille),
            'aImprimer' => $this->aImprimer->fichesDeLaFamille($famille),
        ]);
    }

    #[Route('/{famille}/fiches/voir', name: 'app_lexique_fiches_imprimer', requirements: ['famille' => 'produit|\d+'], methods: ['GET'])]
    public function imprimerFiches(string $famille, Request $request): Response
    {
        $f = $this->familleOu404($famille);
        $ids = array_map('strval', $request->query->all('ids'));
        $elements = array_values(array_filter($this->lexique->elements($famille), fn ($e) => \in_array($e instanceof SousConsommable ? $e->getCleFiche() : (string) $e->getId(), $ids, true)));

        return $this->render('lexique/fiches_imprimer.html.twig', [
            'f' => $f,
            'elements' => $elements,
            'aImprimer' => $this->aImprimer->fichesDeLaFamille($famille),
        ]);
    }

    /** « C'est imprimé » : éteint le voyant d'un sommaire, d'un historique ou de fiches. */
    #[IsGranted('ROLE_MONITEUR')]
    #[Route('/{famille}/imprime', name: 'app_lexique_imprime', requirements: ['famille' => 'produit|\d+'], methods: ['POST'])]
    public function imprime(string $famille, Request $request): Response
    {
        $this->familleOu404($famille);
        if (!$this->isCsrfTokenValid('lexique_imprime', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $document = (string) $request->request->get('document');
        if ($document === LexiqueAImprimer::FICHE) {
            $this->aImprimer->marquerImprime($famille, $document, $request->request->all('ids'));
            $this->addFlash('success', 'Fiches marquées comme imprimées.');

            return $this->redirectToRoute('app_lexique_fiches', ['famille' => $famille], Response::HTTP_SEE_OTHER);
        }
        if (\in_array($document, [LexiqueAImprimer::SOMMAIRE, LexiqueAImprimer::HISTORIQUE], true)) {
            $this->aImprimer->marquerImprime($famille, $document);
            $this->addFlash('success', ($document === LexiqueAImprimer::SOMMAIRE ? 'Sommaire' : 'Historique des codes').' marqué comme imprimé.');
        }

        return $this->redirectToRoute('app_lexique_menu', ['famille' => $famille], Response::HTTP_SEE_OTHER);
    }

    private function liste(string $famille, string $document): Response
    {
        $f = $this->familleOu404($famille);
        $alerte = $this->aImprimer->documentDeLaFamille($famille, $document);

        if ($document === LexiqueAImprimer::HISTORIQUE) {
            // Historique : liste code + nom, actifs et désactivés, deux colonnes par feuille
            // (une seule pour les produits, avec fournisseur et réf. client).
            $elements = $this->lexique->elements($famille, true);
            $colonnes = $elements ? array_chunk($elements, self::LIGNES_HISTORIQUE) : [[]];

            return $this->render('lexique/historique.html.twig', [
                'f' => $f,
                'pluriel' => Lexique::pluriel($f),
                // Produits : une seule colonne large (fournisseur et réf. client en plus).
                'pages' => array_chunk($colonnes, $famille === 'produit' ? 1 : 2),
                'nb' => \count($elements),
                'alerte' => $alerte,
            ]);
        }

        $genre = Lexique::genre($f);
        $sections = $this->lexique->sections($f);
        $produit = $genre === 'produit';
        // Hauteurs en px, au plus près des trames Publisher (feuille 980 × 1386).
        $hauteur = 1090 - ($genre === 'consommable' ? 40 : 0);
        $pages = Lexique::paginer($sections, $genre === 'tache' ? 2 : 1, $hauteur, $produit ? 56 : 42, 40, 22);

        return $this->render('lexique/sommaire.html.twig', [
            'f' => $f,
            'genre' => $genre,
            'pluriel' => Lexique::pluriel($f),
            'pages' => $pages,
            'nb' => array_sum(array_map(fn ($s) => \count($s['elements']), $sections)),
            'alerte' => $alerte,
        ]);
    }

    private function familleOu404(string $famille): array
    {
        return $this->lexique->famille($famille) ?? throw $this->createNotFoundException('Famille du lexique inconnue.');
    }
}
