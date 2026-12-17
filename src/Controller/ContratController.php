<?php

namespace App\Controller;

use App\Controller\Traits\SuppressionDesactiveTrait;
use App\Entity\Contrat;
use App\Entity\Intervention;
use App\Entity\SitesClient;
use App\Form\ContratType;
use App\Repository\ClientRepository;
use App\Repository\ContratRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/contrat')]
final class ContratController extends AbstractController
{
    use RetourListeTrait;

    use SuppressionDesactiveTrait;

    #[Route(name: 'app_contrat_index', methods: ['GET'])]
    public function index(Request $request, ClientRepository $clientRepository): Response
    {
        $clients = $clientRepository->findBy([], ['nom' => 'ASC']);
        $clientId = $request->query->getInt('client');
        $client = $clientId ? $clientRepository->find($clientId) : null;

        return $this->render('contrat/index.html.twig', [
            'clients' => $clients,
            'client'  => $client,
        ]);
    }
    #[IsGranted('ROLE_ADMIN')]
    #[Route('/new/{site_id}', name: 'app_contrat_new', methods: ['GET', 'POST'], defaults: ['site_id' => null])]
    public function new(Request $request, EntityManagerInterface $entityManager, ?int $site_id = null): Response
    {
        $contrat = new Contrat();

        if ($site_id) {
            $sitesClient = $entityManager->getRepository(SitesClient::class)->find($site_id);
            if ($sitesClient) {
                $contrat->setSitesClient($sitesClient);
            }
        }

        $form = $this->createForm(ContratType::class, $contrat);
        $form->handleRequest($request);

        if ($contrat->isParentDesactive()) {
            $this->addFlash('danger', 'Ce site ou son client est désactivé : réactivez-le avant d\'ajouter un contrat.');

            return $this->redirectToRoute('app_client_show', ['id' => $contrat->getSitesClient()->getClient()->getId()], Response::HTTP_SEE_OTHER);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($contrat);
            $entityManager->flush();

            return $this->redirectToRoute('app_client_show', ['id' => $contrat->getSitesClient()->getClient()->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('contrat/new.html.twig', [
            'contrat' => $contrat,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_contrat_show', methods: ['GET'])]
    public function show(?Contrat $contrat): Response
    {
        if (!$contrat) {
            throw $this->createNotFoundException('Le contrat demandé n\'existe pas.');
        }
        
        return $this->render('contrat/show.html.twig', [
            'contrat' => $contrat,
        ]);
    }
    /**
     * Sommaire imprimable du contrat (feuilles A4) : A) à D) fixes, E) une ligne par fiche
     * d'intervention du contrat (zones qui en ont au moins une), F) et G) fixes.
     * Lecture/impression ouvertes à tous, comme les fiches.
     */
    #[Route('/{id}/sommaire', name: 'app_contrat_sommaire', methods: ['GET'])]
    public function sommaire(Contrat $contrat): Response
    {
        $points = [];
        foreach ($this->fichesDuSommaire($contrat) as $f) {
            $points[] = $f + ['type' => 'point', 'num' => count($points) + 1];
        }

        return $this->render('contrat/sommaire.html.twig', [
            'contrat'  => $contrat,
            'pages'    => $this->paginerSommaire($points),
            'nbPoints' => count($points),
        ]);
    }

    /**
     * Fiches du contrat dans l'ordre du sommaire : ordre de création (zone puis fiche),
     * sauf si on a déplacé des points (sommaireOrdre) ; une fiche jamais déplacée va à la fin.
     * « rang » = n° de la fiche dans sa zone (pour « (fiche 2) »).
     *
     * @return array<int, array{intervention: Intervention, zone: \App\Entity\ZonesClient, rang: int, nbFichesZone: int}>
     */
    private function fichesDuSommaire(Contrat $contrat): array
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

        return $liste;
    }

    /** Monte ou descend une fiche d'un cran dans le sommaire (fige l'ordre de tout le sommaire). */
    #[Route('/{id}/sommaire/fiche/{intervention}/deplacer', name: 'app_contrat_sommaire_deplacer', methods: ['POST'])]
    #[IsGranted('ROLE_MONITEUR')]
    public function sommaireDeplacer(Request $request, Contrat $contrat, Intervention $intervention, EntityManagerInterface $entityManager): Response
    {
        if ($intervention->getContrat()?->getId() !== $contrat->getId()) {
            throw $this->createNotFoundException();
        }
        if ($this->isCsrfTokenValid('sommaire'.$intervention->getId(), $request->getPayload()->getString('_token'))) {
            $fiches = array_column($this->fichesDuSommaire($contrat), 'intervention');
            $i = array_search($intervention, $fiches, true);
            $j = $request->getPayload()->getString('sens') === 'haut' ? $i - 1 : $i + 1;
            if ($i !== false && isset($fiches[$j])) {
                [$fiches[$i], $fiches[$j]] = [$fiches[$j], $fiches[$i]];
            }
            foreach ($fiches as $n => $f) {
                $f->setSommaireOrdre($n + 1);
            }
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_contrat_sommaire', ['id' => $contrat->getId(), '_fragment' => 'fiche-'.$intervention->getId()], Response::HTTP_SEE_OTHER);
    }

    /**
     * Répartit le sommaire en feuilles A4. Hauteurs en px d'écran (feuille 980 × 1386,
     * cadre utile ≈ 1110 px sous le cartouche) ; un point et son détail ne sont jamais coupés.
     */
    private function paginerSommaire(array $points): array
    {
        $titres = [
            'A' => 'SUIVI DES PRESTATIONS',
            'B' => 'PLAN DU SITE',
            'C' => 'FICHE DES BONNES PRATIQUES',
            'D' => 'ORGANISATION DE LA PRESTATION',
            'E' => 'LISTE DES INTERVENTIONS PAR ZONE',
            'F' => 'VALIDATION CLIENT DE RÉALISATION DE PRESTATION',
            'G' => 'ARCHIVES DES DOCUMENTS DE SUIVI DES PRESTATIONS',
        ];
        $section = fn (string $l, bool $suite = false) => ['type' => 'section', 'lettre' => $l, 'titre' => $titres[$l], 'suite' => $suite, 'h' => 46];

        $elements = [$section('A'), $section('B'), $section('C'), $section('D'), $section('E')];
        foreach ($points as $p) {
            $p['h'] = 38 + 22 * count($p['intervention']->getSommaireLignes());
            $elements[] = $p;
        }
        if (!$points) {
            $elements[] = ['type' => 'vide', 'h' => 38];
        }
        // F et G restent ensemble.
        $elements[] = ['type' => 'fin', 'sections' => [$section('F'), $section('G')], 'h' => 2 * 46 + 16];

        $budget = 1110;   // hauteur utile du cadre d'une feuille
        $suite  = 34;     // mention « suite page suivante »
        $pages  = [[]];
        $reste  = $budget;
        foreach ($elements as $el) {
            if ($el['h'] > $reste - $suite && $pages[count($pages) - 1]) {
                $pages[count($pages) - 1][] = ['type' => 'suite'];
                $pages[] = [];
                $reste   = $budget;
                if ($el['type'] === 'point') {
                    $entete = $section('E', true);
                    $pages[count($pages) - 1][] = $entete;
                    $reste -= $entete['h'];
                }
            }
            $pages[count($pages) - 1][] = $el;
            $reste -= $el['h'];
        }

        return $pages;
    }

    /** Enregistre le complément et le détail d'une fiche dans le sommaire (depuis la page du sommaire). */
    #[Route('/{id}/sommaire/fiche/{intervention}', name: 'app_contrat_sommaire_detail', methods: ['POST'])]
    #[IsGranted('ROLE_MONITEUR')]
    public function sommaireDetail(Request $request, Contrat $contrat, Intervention $intervention, EntityManagerInterface $entityManager): Response
    {
        if ($intervention->getContrat()?->getId() !== $contrat->getId()) {
            throw $this->createNotFoundException();
        }
        if ($this->isCsrfTokenValid('sommaire'.$intervention->getId(), $request->getPayload()->getString('_token'))) {
            $intervention->setSommaireComplement($request->getPayload()->getString('complement'));
            $intervention->setSommaireDetail($request->getPayload()->getString('detail'));
            $entityManager->flush();
            $this->addFlash('success', 'Sommaire mis à jour.');
        }

        return $this->redirectToRoute('app_contrat_sommaire', ['id' => $contrat->getId(), '_fragment' => 'fiche-'.$intervention->getId()], Response::HTTP_SEE_OTHER);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/edit', name: 'app_contrat_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Contrat $contrat, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(ContratType::class, $contrat);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            return $this->redirectToRoute('app_client_show', ['id' => $contrat->getSitesClient()->getClient()->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('contrat/edit.html.twig', [
            'contrat' => $contrat,
            'form' => $form,
        ]);
    }
    #[IsGranted('ROLE_ADMIN')]
    #[Route('/inactif', name: 'app_contrat_inactif', methods: ['GET'], priority: 10)]
    public function indexInactif(ContratRepository $contratRepository): Response
    {
        return $this->render('contrat/index_inactif.html.twig', [
            'contrats' => $contratRepository->findAllInactif(),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/toggle-actif', name: 'app_contrat_toggle_actif', methods: ['POST'])]
    public function toggleActif(Request $request, Contrat $contrat, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('toggle_actif'.$contrat->getId(), $this->jetonBascule($request))) {
            if ($contrat->isActif()) {
                $contrat->setActif(false);
                $contrat->setDateDesactivation(new \DateTime());
                $nb = $contrat->getInterventions()->count();
                $this->addFlash('success', sprintf('Contrat « %s » désactivé%s.', $contrat->getNumero(),
                    $nb > 0 ? sprintf(' : ses %d fiche(s) d\'intervention sont archivées avec lui', $nb) : ''));
            } elseif ($contrat->isParentDesactive()) {
                $this->addFlash('danger', sprintf('Le site « %s » ou son client est désactivé : réactivez-le d\'abord.',
                    $contrat->getSitesClient()->getNom()));
            } else {
                $contrat->setActif(true);
                $contrat->setDateDesactivation(null);
                $this->addFlash('success', sprintf('Contrat « %s » réactivé.', $contrat->getNumero()));
            }
            $entityManager->flush();
        }

        return $this->retourListe($request) ?? $this->redirectToRoute('app_contrat_show', ['id' => $contrat->getId()], Response::HTTP_SEE_OTHER);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/bulk/reactivate', name: 'app_contrat_bulk_reactivate', methods: ['POST'])]
    public function bulkReactivate(Request $request, ContratRepository $contratRepository, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('bulk_reactivate_contrat', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');
            return $this->redirectToRoute('app_contrat_inactif');
        }

        $ids = $request->getPayload()->all('ids');
        $ids = array_filter(array_map('intval', is_array($ids) ? $ids : []));
        if (empty($ids)) {
            $this->addFlash('warning', 'Aucun contrat sélectionné.');
            return $this->redirectToRoute('app_contrat_inactif');
        }

        $count = 0;
        $bloques = 0;
        foreach ($contratRepository->findBy(['id' => $ids]) as $c) {
            if ($c->isActif()) {
                continue;
            }
            if ($c->isParentDesactive()) {
                $bloques++;
                continue;
            }
            $c->setActif(true);
            $c->setDateDesactivation(null);
            $count++;
        }
        $entityManager->flush();

        $this->addFlash('success', sprintf('%d contrat(s) réactivé(s).', $count));
        if ($bloques > 0) {
            $this->addFlash('warning', sprintf('%d contrat(s) non réactivé(s) : leur site ou leur client est désactivé (réactivez-le d\'abord).', $bloques));
        }
        return $this->redirectToRoute('app_contrat_inactif');
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_contrat_delete', methods: ['POST'])]
    public function delete(Request $request, Contrat $contrat, EntityManagerInterface $entityManager): Response
    {
        // Comme les autres données : seul un contrat désactivé se supprime, depuis « Contrats désactivés ».
        // Ses fiches d'intervention (et leurs supports, plages, vigilances) partent avec lui (cascade ORM).
        return $this->supprimerDesactive($request, $entityManager, $contrat, 'app_contrat_inactif',
            (string) $contrat->getNumero(), fn () => 0);
    }
}
