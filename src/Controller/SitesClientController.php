<?php

namespace App\Controller;

use App\Controller\Traits\SuppressionDesactiveTrait;
use App\Entity\Client;
use App\Entity\SitesClient;
use App\Form\SitesClientType;
use App\Repository\ClientRepository;
use App\Repository\SitesClientRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/sites/client')]
final class SitesClientController extends AbstractController
{
    use RetourListeTrait;

    use SuppressionDesactiveTrait;

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/inactif', name: 'app_sites_client_inactif', methods: ['GET'], priority: 10)]
    public function indexInactif(SitesClientRepository $sitesClientRepository): Response
    {
        return $this->render('sites_client/index_inactif.html.twig', [
            'sites' => $sitesClientRepository->findAllInactif(),
        ]);
    }

    /**
     * Désactiver un site désactive aussi ses contrats actifs (même date) : leurs fiches sont archivées.
     * Le réactiver réactive les contrats désactivés en même temps que lui. Impossible si le client est désactivé.
     */
    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/toggle-actif', name: 'app_sites_client_toggle_actif', methods: ['POST'])]
    public function toggleActif(Request $request, SitesClient $site, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('toggle_actif'.$site->getId(), $this->jetonBascule($request))) {
            if ($site->isActif()) {
                $nb = $site->desactiver(new \DateTime());
                $this->addFlash('success', sprintf('Site « %s » désactivé%s.', $site->getNom(),
                    $nb > 0 ? sprintf(' avec ses %d contrat(s) actif(s) : leurs fiches d\'intervention sont archivées', $nb) : ''));
            } elseif ($site->isClientDesactive()) {
                $this->addFlash('danger', sprintf('Le client « %s » est désactivé : réactivez d\'abord le client.', $site->getClient()->getNom()));
            } else {
                $nb = $site->reactiver();
                $this->addFlash('success', sprintf('Site « %s » réactivé%s.', $site->getNom(),
                    $nb > 0 ? sprintf(' avec les %d contrat(s) désactivé(s) en même temps que lui', $nb) : ''));
            }
            $entityManager->flush();
        }

        return $this->retourListe($request) ?? $this->redirectToRoute('app_sites_client_show', ['id' => $site->getId()], Response::HTTP_SEE_OTHER);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/bulk/reactivate', name: 'app_sites_client_bulk_reactivate', methods: ['POST'])]
    public function bulkReactivate(Request $request, SitesClientRepository $repo, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('bulk_reactivate_sites_client', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');
            return $this->redirectToRoute('app_sites_client_inactif');
        }

        $ids = $request->getPayload()->all('ids');
        $ids = array_filter(array_map('intval', is_array($ids) ? $ids : []));
        if (empty($ids)) {
            $this->addFlash('warning', 'Aucun site sélectionné.');
            return $this->redirectToRoute('app_sites_client_inactif');
        }

        $count = 0;
        $bloques = 0;
        foreach ($repo->findBy(['id' => $ids]) as $site) {
            if ($site->isActif()) {
                continue;
            }
            if ($site->isClientDesactive()) {
                $bloques++;
                continue;
            }
            $site->reactiver();
            $count++;
        }
        $entityManager->flush();

        $this->addFlash('success', sprintf('%d site(s) réactivé(s), avec les contrats désactivés en même temps qu\'eux.', $count));
        if ($bloques > 0) {
            $this->addFlash('warning', sprintf('%d site(s) non réactivé(s) : leur client est désactivé (réactivez d\'abord le client).', $bloques));
        }
        return $this->redirectToRoute('app_sites_client_inactif');
    }

    /**
     * Sans paramètre : liste des clients (filtre + clic). Avec ?client=ID : les sites actifs de ce client.
     */
    #[Route(name: 'app_sites_client_index', methods: ['GET'])]
    public function index(Request $request, SitesClientRepository $sitesClientRepository, ClientRepository $clientRepository): Response
    {
        $clientId = $request->query->getInt('client');
        $client = $clientId ? $clientRepository->find($clientId) : null;

        return $this->render('sites_client/index.html.twig', [
            'clients'    => $client ? [] : $clientRepository->findBy([], ['nom' => 'ASC']),
            'client'     => $client,
            'nbInactifs' => $sitesClientRepository->count(['actif' => false]),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/new/{client_id}', name: 'app_sites_client_new', methods: ['GET', 'POST'], defaults: ['client_id' => null])]
    public function new(Request $request, EntityManagerInterface $entityManager, ?int $client_id = null): Response
    {
        $sitesClient = new SitesClient();

        if ($client_id) {
            $client = $entityManager->getRepository(Client::class)->find($client_id);
            if ($client) {
                $sitesClient->setClient($client);
            }
        }

        $form = $this->createForm(SitesClientType::class, $sitesClient);
        $form->handleRequest($request);

        if ($sitesClient->isClientDesactive()) {
            $this->addFlash('danger', 'Ce client est désactivé : réactivez-le avant de lui ajouter un site.');

            return $this->redirectToRoute('app_client_show', ['id' => $sitesClient->getClient()->getId()], Response::HTTP_SEE_OTHER);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($sitesClient);
            $entityManager->flush();

            return $this->redirectToRoute('app_client_show', ['id' => $sitesClient->getClient()->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('sites_client/new.html.twig', [
            'sites_client' => $sitesClient,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_sites_client_show', methods: ['GET'])]
    public function show(SitesClient $sitesClient): Response
    {
        return $this->render('sites_client/show.html.twig', [
            'sites_client' => $sitesClient,
        ]);
    }
    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/edit', name: 'app_sites_client_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, SitesClient $sitesClient, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(SitesClientType::class, $sitesClient);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            return $this->redirectToRoute('app_client_show', ['id' => $sitesClient->getClient()->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('sites_client/edit.html.twig', [
            'sites_client' => $sitesClient,
            'form' => $form,
        ]);
    }
    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_sites_client_delete', methods: ['POST'])]
    public function delete(Request $request, SitesClient $sitesClient, EntityManagerInterface $entityManager): Response
    {
        // Comme les clients : seul un site désactivé se supprime, depuis « Sites désactivés ».
        // Tout part avec lui : fiches d'intervention, contrats, zones et leurs supports.
        return $this->supprimerDesactive($request, $entityManager, $sitesClient, 'app_sites_client_inactif',
            (string) $sitesClient->getNom(), function (SitesClient $site) use ($entityManager): int {
                foreach ($site->getInterventions() as $fiche) {
                    $entityManager->remove($fiche);
                }
                $entityManager->flush();
                foreach ($site->getContrats() as $contrat) {
                    $entityManager->remove($contrat);
                }
                foreach ($site->getZonesClients() as $zone) {
                    $entityManager->remove($zone); // ses supports partent avec (cascade)
                }
                $entityManager->flush();

                return 0;
            });
    }
}
