<?php

namespace App\Controller;

use App\Entity\Contrat;
use App\Entity\SitesClient;
use App\Form\ContratType;
use App\Repository\ClientRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/contrat')]
final class ContratController extends AbstractController
{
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
    #[Route('/{id}', name: 'app_contrat_delete', methods: ['POST'])]
    public function delete(Request $request, Contrat $contrat, EntityManagerInterface $entityManager): Response
    {
        $clientId = $contrat->getSitesClient()->getClient()->getId();
        if ($this->isCsrfTokenValid('delete' . $contrat->getId(), $request->getPayload()->getString('_token'))) {
            $numero   = $contrat->getNumero();
            $nbFiches = $contrat->getInterventions()->count();
            // Les fiches du contrat (et leurs supports, plages, vigilances) sont supprimées en cascade.
            $entityManager->remove($contrat);
            $entityManager->flush();
            $this->addFlash('success', sprintf('Contrat « %s » supprimé%s.', $numero, $nbFiches ? sprintf(' avec ses %d fiche(s) d\'intervention', $nbFiches) : ''));
        }
        return $this->redirectToRoute('app_client_show', ['id' => $clientId], Response::HTTP_SEE_OTHER);
    }
}
