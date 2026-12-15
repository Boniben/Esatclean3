<?php

namespace App\Controller;

use App\Controller\Traits\SuppressionDesactiveTrait;
use App\Entity\Client;
use App\Form\ClientType;
use App\Repository\ClientRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/client')]
final class ClientController extends AbstractController
{
    use SuppressionDesactiveTrait;

    #[Route(name: 'app_client_index', methods: ['GET'])]
    public function index(ClientRepository $clientRepository): Response
    {
        return $this->render('client/index.html.twig', [
            'clients'     => $clientRepository->findAllActif(),
            'nbInactifs'  => count($clientRepository->findAllInactif()),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/inactif', name: 'app_client_inactif', methods: ['GET'], priority: 10)]
    public function indexInactif(ClientRepository $clientRepository): Response
    {
        return $this->render('client/index_inactif.html.twig', [
            'clients' => $clientRepository->findAllInactif(),
        ]);
    }

    /**
     * Désactiver un client désactive aussi ses contrats actifs (même date) : leurs fiches sont archivées.
     * Le réactiver réactive les contrats désactivés en même temps que lui (même date),
     * pas ceux qui étaient déjà désactivés avant.
     */
    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/toggle-actif', name: 'app_client_toggle_actif', methods: ['POST'])]
    public function toggleActif(Request $request, Client $client, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('toggle_actif'.$client->getId(), $request->getPayload()->getString('_token'))) {
            if ($client->isActif()) {
                $date = new \DateTime();
                $client->setActif(false);
                $client->setDateDesactivation($date);
                $nbContrats = 0;
                foreach ($client->getContrats() as $contrat) {
                    if ($contrat->isActif()) {
                        $contrat->setActif(false);
                        $contrat->setDateDesactivation($date);
                        $nbContrats++;
                    }
                }
                $this->addFlash('success', sprintf('Client « %s » désactivé%s.', $client->getNom(),
                    $nbContrats > 0 ? sprintf(' avec ses %d contrat(s) actif(s) : leurs fiches d\'intervention sont archivées', $nbContrats) : ''));
            } else {
                $nbContrats = $this->reactiver($client);
                $this->addFlash('success', sprintf('Client « %s » réactivé%s.', $client->getNom(),
                    $nbContrats > 0 ? sprintf(' avec les %d contrat(s) désactivé(s) en même temps que lui', $nbContrats) : ''));
            }
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_client_show', ['id' => $client->getId()], Response::HTTP_SEE_OTHER);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/bulk/reactivate', name: 'app_client_bulk_reactivate', methods: ['POST'])]
    public function bulkReactivate(Request $request, ClientRepository $clientRepository, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('bulk_reactivate_client', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');
            return $this->redirectToRoute('app_client_inactif');
        }

        $ids = $request->getPayload()->all('ids');
        $ids = array_filter(array_map('intval', is_array($ids) ? $ids : []));
        if (empty($ids)) {
            $this->addFlash('warning', 'Aucun client sélectionné.');
            return $this->redirectToRoute('app_client_inactif');
        }

        $count = 0;
        foreach ($clientRepository->findBy(['id' => $ids]) as $c) {
            if (!$c->isActif()) {
                $this->reactiver($c);
                $count++;
            }
        }
        $entityManager->flush();

        $this->addFlash('success', sprintf('%d client(s) réactivé(s), avec les contrats désactivés en même temps qu\'eux.', $count));
        return $this->redirectToRoute('app_client_inactif');
    }

    /** Réactive le client et les contrats désactivés à la même date que lui. Retourne le nombre de contrats réactivés. */
    private function reactiver(Client $client): int
    {
        $dateClient = $client->getDateDesactivation()?->format('Y-m-d H:i:s');
        $nb = 0;
        foreach ($client->getContrats() as $contrat) {
            if (!$contrat->isActif() && $dateClient !== null
                && $contrat->getDateDesactivation()?->format('Y-m-d H:i:s') === $dateClient) {
                $contrat->setActif(true);
                $contrat->setDateDesactivation(null);
                $nb++;
            }
        }
        $client->setActif(true);
        $client->setDateDesactivation(null);

        return $nb;
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/new', name: 'app_client_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $client = new Client();
        $form = $this->createForm(ClientType::class, $client);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($client);
            $entityManager->flush();

            $uploadedPicto = $form->get('pictoFile')->getData();
            if ($uploadedPicto) {
                $targetDirectory = $this->getParameter('kernel.project_dir') . '/public/PictoClientsPNG';
                if (!is_dir($targetDirectory)) {
                    mkdir($targetDirectory, 0775, true);
                }
                $pictoFileName = $client->getId() . '.png';
                $uploadedPicto->move($targetDirectory, $pictoFileName);
                $client->setPicto($pictoFileName);
                $entityManager->flush();
            }

            return $this->redirectToRoute('app_client_index', [], Response::HTTP_SEE_OTHER);
        }
        return $this->render('client/new.html.twig', [
            'client' => $client,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_client_show', methods: ['GET'])]
    public function show(Client $client): Response
    {
        return $this->render('client/show.html.twig', [
            'client' => $client,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/edit', name: 'app_client_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Client $client, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(ClientType::class, $client);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $uploadedPicto = $form->get('pictoFile')->getData();
            if ($uploadedPicto) {
                $targetDirectory = $this->getParameter('kernel.project_dir') . '/public/PictoClientsPNG';
                if (!is_dir($targetDirectory)) {
                    mkdir($targetDirectory, 0775, true);
                }
                $pictoFileName = $client->getId() . '.png';
                $uploadedPicto->move($targetDirectory, $pictoFileName);
                $client->setPicto($pictoFileName);
            }
            $entityManager->flush();
            return $this->redirectToRoute('app_client_index', [], Response::HTTP_SEE_OTHER);
        }
        return $this->render('client/edit.html.twig', [
            'client' => $client,
            'form' => $form,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_client_delete', methods: ['POST'])]
    public function delete(Request $request, Client $client, EntityManagerInterface $entityManager): Response
    {
        // Comme les contrats : seul un client désactivé se supprime, depuis « Clients désactivés ».
        // Tout part avec lui : fiches d'intervention, contrats, supports, zones et sites.
        return $this->supprimerDesactive($request, $entityManager, $client, 'app_client_inactif',
            (string) $client->getNom(), function (Client $c) use ($entityManager): int {
                foreach ($c->getInterventions() as $fiche) {
                    $entityManager->remove($fiche);
                }
                $entityManager->flush();
                foreach ($c->getSitesClients() as $site) {
                    foreach ($site->getContrats() as $contrat) {
                        $entityManager->remove($contrat);
                    }
                    foreach ($site->getZonesClients() as $zone) {
                        $entityManager->remove($zone); // ses supports partent avec (cascade)
                    }
                    $entityManager->remove($site);
                }
                $entityManager->flush();

                return 0;
            });
    }
}
