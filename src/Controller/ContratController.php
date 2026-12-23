<?php

namespace App\Controller;

use App\Controller\Traits\SuppressionDesactiveTrait;
use App\Entity\Contrat;
use App\Entity\ContratDocument;
use App\Entity\Intervention;
use App\Entity\SitesClient;
use App\Form\ContratType;
use App\Repository\ClientRepository;
use App\Repository\ContratRepository;
use App\Service\ContratStockage;
use App\Service\Sommaire;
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
    public function new(Request $request, EntityManagerInterface $entityManager, ContratStockage $stockage, ?int $site_id = null): Response
    {
        $contrat = new Contrat();

        if ($site_id) {
            $sitesClient = $entityManager->getRepository(SitesClient::class)->find($site_id);
            if ($sitesClient) {
                $contrat->setSitesClient($sitesClient);
            }
        }

        $form = $this->createForm(ContratType::class, $contrat, ['avec_documents' => true]);
        $form->handleRequest($request);

        if ($contrat->isParentDesactive()) {
            $this->addFlash('danger', 'Ce site ou son client est désactivé : réactivez-le avant d\'ajouter un contrat.');

            return $this->redirectToRoute('app_client_show', ['id' => $contrat->getSitesClient()->getClient()->getId()], Response::HTTP_SEE_OTHER);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($contrat);
            $entityManager->flush(); // le nom des fichiers contient l'id du contrat

            $deposes = [];
            foreach (ContratDocument::TYPES as $type => $infos) {
                if ($fichier = $form->get('document_' . $type)->getData()) {
                    $entityManager->persist($stockage->enregistrer($fichier, $contrat, $type, $this->getUser()?->getUserIdentifier(), new \DateTime()));
                    $deposes[] = mb_strtolower($infos['titre']) . ' (' . $infos['format'] . ')';
                }
            }
            $entityManager->flush();
            $this->addFlash('success', sprintf('Contrat « %s » créé%s.', $contrat->getNumero(), $deposes ? ' avec : ' . implode(', ', $deposes) : ', sans document'));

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
     * Réservé aux moniteurs et aux administrateurs (les fiches, elles, restent ouvertes à tous).
     */
    #[Route('/{id}/sommaire', name: 'app_contrat_sommaire', methods: ['GET'])]
    #[IsGranted('ROLE_MONITEUR')]
    public function sommaire(Contrat $contrat, Sommaire $sommaire): Response
    {
        return $this->render('contrat/sommaire.html.twig', ['contrat' => $contrat] + $sommaire->pages($contrat));
    }

    /** Le sommaire vient d'être réimprimé : on éteint le voyant rouge. */
    #[Route('/{id}/sommaire/reimprime', name: 'app_contrat_sommaire_reimprime', methods: ['POST'])]
    #[IsGranted('ROLE_MONITEUR')]
    public function sommaireReimprime(Request $request, Contrat $contrat, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('sommaire_reimprime'.$contrat->getId(), $request->getPayload()->getString('_token'))) {
            $contrat->marquerSommaireReimprime();
            $entityManager->flush();
            $this->addFlash('success', 'Sommaire « '.$contrat->getNumero().' » noté comme réimprimé.');
        }
        $retour = self::retourValide($request->getPayload()->getString('retour'));

        return $retour ? $this->redirect($retour, Response::HTTP_SEE_OTHER)
            : $this->redirectToRoute('app_contrat_sommaire', ['id' => $contrat->getId()], Response::HTTP_SEE_OTHER);
    }

    /** Monte ou descend une fiche d'un cran dans le sommaire (fige l'ordre de tout le sommaire). */
    #[Route('/{id}/sommaire/fiche/{intervention}/deplacer', name: 'app_contrat_sommaire_deplacer', methods: ['POST'])]
    #[IsGranted('ROLE_MONITEUR')]
    public function sommaireDeplacer(Request $request, Contrat $contrat, Intervention $intervention, EntityManagerInterface $entityManager, Sommaire $sommaire): Response
    {
        if ($intervention->getContrat()?->getId() !== $contrat->getId()) {
            throw $this->createNotFoundException();
        }
        if ($this->isCsrfTokenValid('sommaire'.$intervention->getId(), $request->getPayload()->getString('_token'))) {
            $fiches = array_column($sommaire->fiches($contrat), 'intervention');
            $i = array_search($intervention, $fiches, true);
            $j = $request->getPayload()->getString('sens') === 'haut' ? $i - 1 : $i + 1;
            if ($i !== false && isset($fiches[$j])) {
                [$fiches[$i], $fiches[$j]] = [$fiches[$j], $fiches[$i]];
            }
            $sommaire->figerOrdre($fiches);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_contrat_sommaire', ['id' => $contrat->getId(), '_fragment' => 'fiche-'.$intervention->getId()], Response::HTTP_SEE_OTHER);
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
