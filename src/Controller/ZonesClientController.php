<?php

namespace App\Controller;

use App\Entity\SitesClient;
use App\Entity\ZonesClient;
use App\Form\ZonesClientType;
use App\Repository\ZonesClientRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/zones/client')]
final class ZonesClientController extends AbstractController
{
    #[Route(name: 'app_zones_client_index', methods: ['GET'])]
    public function index(ZonesClientRepository $zonesClientRepository): Response
    {
        return $this->render('zones_client/index.html.twig', [
            'zones_clients' => $zonesClientRepository->findAll(),
        ]);
    }

    #[IsGranted('ROLE_MONITEUR')]
    #[Route('/new/{site_id}', name: 'app_zones_client_new', methods: ['GET', 'POST'], defaults: ['site_id' => null])]
    public function new(Request $request, EntityManagerInterface $entityManager, ?int $site_id = null): Response
    {
        $zonesClient = new ZonesClient();

        if ($site_id) {
            $sitesClient = $entityManager->getRepository(SitesClient::class)->find($site_id);
            if ($sitesClient) {
                $zonesClient->setSitesClient($sitesClient);
            }
        }

        $form = $this->createForm(ZonesClientType::class, $zonesClient);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($zonesClient);
            $entityManager->flush();

            // Une zone sans support n'a pas de sens : on enchaîne sur sa page, prête à ajouter les supports
            $this->addFlash('success', sprintf('Zone « %s » créée : ajoutez maintenant ses supports.', $zonesClient->getNom()));

            return $this->redirectToRoute('app_zones_client_show', ['id' => $zonesClient->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('zones_client/new.html.twig', [
            'zones_client' => $zonesClient,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_zones_client_show', methods: ['GET'])]
    public function show(ZonesClient $zonesClient): Response
    {
        return $this->render('zones_client/show.html.twig', [
            'zones_client' => $zonesClient,
        ]);
    }

    #[IsGranted('ROLE_MONITEUR')]
    #[Route('/{id}/edit', name: 'app_zones_client_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, ZonesClient $zonesClient, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(ZonesClientType::class, $zonesClient);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $clientId = $zonesClient->getSitesClient()->getClient()->getId();
            return $this->redirectToRoute('app_client_show', ['id' => $clientId], Response::HTTP_SEE_OTHER);
        }

        return $this->render('zones_client/edit.html.twig', [
            'zones_client' => $zonesClient,
            'form' => $form,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_zones_client_delete', methods: ['POST'])]
    public function delete(Request $request, ZonesClient $zonesClient, EntityManagerInterface $entityManager): Response
    {
        $clientId = $zonesClient->getSitesClient()->getClient()->getId();
        if ($this->isCsrfTokenValid('delete' . $zonesClient->getId(), $request->getPayload()->getString('_token'))) {
            // Une zone qui a encore des fiches ne se supprime pas (la base le refuse aussi)
            $nbFiches = $zonesClient->getInterventions()->count();
            if ($nbFiches > 0) {
                $this->addFlash('warning', sprintf(
                    $nbFiches > 1
                        ? 'La zone « %s » n\'a pas été supprimée : elle a encore %d fiches d\'intervention. Supprimez d\'abord ces fiches, y compris celles des contrats désactivés.'
                        : 'La zone « %s » n\'a pas été supprimée : elle a encore %d fiche d\'intervention. Supprimez d\'abord cette fiche (elle peut être dans un contrat désactivé).',
                    $zonesClient->getNom(),
                    $nbFiches
                ));

                return $this->redirectToRoute('app_zones_client_show', ['id' => $zonesClient->getId()], Response::HTTP_SEE_OTHER);
            }

            $nom = $zonesClient->getNom();
            $entityManager->remove($zonesClient);
            $entityManager->flush();
            $this->addFlash('success', sprintf('La zone « %s » a été supprimée.', $nom));
        }
        return $this->redirectToRoute('app_client_show', ['id' => $clientId], Response::HTTP_SEE_OTHER);
    }
}
