<?php

namespace App\Controller;

use App\Controller\Traits\SuppressionDesactiveTrait;
use App\Service\SuppressionReferentiel;
use App\Entity\MeoProduit;
use App\Form\MeoProduitType;
use App\Repository\MeoProduitRepository;
use App\Repository\ProduitRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/meo/produit')]
#[IsGranted('ROLE_MONITEUR')]
final class MeoProduitController extends AbstractController
{
    use RetourListeTrait;

    use SuppressionDesactiveTrait;

    #[Route(name: 'app_meo_produit_index', methods: ['GET'])]
    public function index(Request $request, MeoProduitRepository $meoProduitRepository, ProduitRepository $produitRepository): Response
    {
        $selectedProduitId = $request->query->getInt('produit');

        if ($selectedProduitId <= 0) {
            $selectedProduitId = null;
        }

        return $this->render('meo_produit/index.html.twig', [
            'meo_produits' => $meoProduitRepository->findAllActif($selectedProduitId),
            'produits' => $produitRepository->findBy([], ['id' => 'ASC']),
            'selected_produit_id' => $selectedProduitId,
        ]);
    }

    #[Route('/inactif', name: 'app_meo_produit_inactif', methods: ['GET'])]
    public function indexInactif(Request $request, MeoProduitRepository $meoProduitRepository, ProduitRepository $produitRepository): Response
    {
        $selectedProduitId = $request->query->getInt('produit');

        if ($selectedProduitId <= 0) {
            $selectedProduitId = null;
        }

        return $this->render('meo_produit/index_inactif.html.twig', [
            'meo_produits' => $meoProduitRepository->findAllInactif($selectedProduitId),
            'produits' => $produitRepository->findBy([], ['id' => 'ASC']),
            'selected_produit_id' => $selectedProduitId,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/new', name: 'app_meo_produit_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, ProduitRepository $produitRepository): Response
    {
        $meoProduit = new MeoProduit();

        // Arrivée depuis la création d'un produit (ou « Ajouter une autre MEO produit ») :
        // le produit est déjà choisi et on revient ensuite sur sa page.
        $produitDepart = null;
        if ($idProduit = $request->query->getInt('produit')) {
            $produitDepart = $produitRepository->find($idProduit);
            if ($produitDepart && $produitDepart->isActif()) {
                $meoProduit->setProduit($produitDepart);
                // Temps de contact du produit proposé par défaut (modifiable).
                if ($produitDepart->getTempsContact()?->isActif()) {
                    $meoProduit->setTempsContact($produitDepart->getTempsContact());
                }
            } else {
                $produitDepart = null;
            }
        }

        $form = $this->createForm(MeoProduitType::class, $meoProduit);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($meoProduit);
            $entityManager->flush();

            if ($produitDepart) {
                $this->addFlash('success', 'MEO produit enregistrée.');

                return $this->redirectToRoute('app_produit_show', ['id' => $meoProduit->getProduit()->getId()], Response::HTTP_SEE_OTHER);
            }

            return $this->redirectToRoute('app_meo_produit_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('meo_produit/new.html.twig', [
            'meo_produit' => $meoProduit,
            'form' => $form,
            'produit_depart' => $produitDepart,
        ]);
    }

    #[Route('/{id}', name: 'app_meo_produit_show', methods: ['GET'])]
    public function show(MeoProduit $meoProduit): Response
    {
        return $this->render('meo_produit/show.html.twig', [
            'meo_produit' => $meoProduit,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/edit', name: 'app_meo_produit_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, MeoProduit $meoProduit, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(MeoProduitType::class, $meoProduit);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_meo_produit_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('meo_produit/edit.html.twig', [
            'meo_produit' => $meoProduit,
            'form' => $form,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_meo_produit_delete', methods: ['POST'])]
    public function delete(Request $request, MeoProduit $meoProduit, EntityManagerInterface $entityManager, SuppressionReferentiel $suppression): Response
    {
        $nom = 'MEO produit n°'.$meoProduit->getId();

        return $this->supprimerDesactive($request, $entityManager, $meoProduit, 'app_meo_produit_inactif', $nom,
            fn ($e) => $suppression->detacher($e, $nom));
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/toggle-actif', name: 'app_meo_produit_toggle_actif', methods: ['POST'])]
    public function toggleActif(Request $request, MeoProduit $meoProduit, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('toggle_actif'.$meoProduit->getId(), $this->jetonBascule($request))) {
            $meoProduit->setActif(!$meoProduit->isActif());
            $now = new \DateTime();

            if (!$meoProduit->isActif()) {
                $meoProduit->setDateDesactivation($now);
                $actionsLiees = $meoProduit->getActions();
                $nbActionsDesactivees = 0;

                foreach ($actionsLiees as $action) {
                    if ($action->isActif()) {
                        $action->setActif(false);
                        $action->setDateDesactivation($now);
                        $entityManager->persist($action);
                        $nbActionsDesactivees++;
                    }
                }

                if ($nbActionsDesactivees > 0) {
                    $this->addFlash('warning', sprintf(
                        'Le produit a été désactivé. %d action(s) liée(s) ont également été désactivée(s).',
                        $nbActionsDesactivees
                    ));
                } else {
                    $this->addFlash('success', 'Le produit a été désactivé (aucune action liée).');
                }
            } else {
                $meoProduit->setDateDesactivation(null);
                $this->addFlash('success', 'Le produit a été réactivé.');
            }

            $entityManager->flush();
        }

        return $this->retourListe($request) ?? $this->redirectToRoute('app_meo_produit_show', ['id' => $meoProduit->getId()], Response::HTTP_SEE_OTHER);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/bulk/reactivate', name: 'app_meo_produit_bulk_reactivate', methods: ['POST'])]
    public function bulkReactivate(Request $request, MeoProduitRepository $meoProduitRepository, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('bulk_reactivate_meo_produit', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');
            return $this->redirectToRoute('app_meo_produit_inactif');
        }

        $ids = $request->getPayload()->all('ids');
        $ids = array_filter(array_map('intval', is_array($ids) ? $ids : []));

        if (empty($ids)) {
            $this->addFlash('warning', 'Aucune MEO produit sélectionnée.');
            return $this->redirectToRoute('app_meo_produit_inactif');
        }

        $count = 0;
        foreach ($meoProduitRepository->findBy(['id' => $ids]) as $meo) {
            if (!$meo->isActif()) {
                $meo->setActif(true);
                $meo->setDateDesactivation(null);
                $count++;
            }
        }
        $entityManager->flush();

        $this->addFlash('success', sprintf('%d MEO produit réactivée(s).', $count));
        return $this->redirectToRoute('app_meo_produit_inactif');
    }
}
