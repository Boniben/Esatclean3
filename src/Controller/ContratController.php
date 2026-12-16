<?php

namespace App\Controller;

use App\Controller\Traits\SuppressionDesactiveTrait;
use App\Entity\Contrat;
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
