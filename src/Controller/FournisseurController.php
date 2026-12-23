<?php

namespace App\Controller;

use App\Controller\Traits\SuppressionDesactiveTrait;
use App\Entity\Fournisseur;
use App\Form\FournisseurType;
use App\Repository\FournisseurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Fournisseurs des produits et consommables : gérés par l'admin, consultables par le moniteur. */
#[Route('/fournisseur')]
#[IsGranted('ROLE_MONITEUR')]
final class FournisseurController extends AbstractController
{
    use RetourListeTrait;

    use SuppressionDesactiveTrait;

    #[Route(name: 'app_fournisseur_index', methods: ['GET'])]
    public function index(FournisseurRepository $repository): Response
    {
        return $this->render('fournisseur/index.html.twig', [
            'elements' => $repository->findAllActif(),
        ]);
    }

    #[Route('/inactif', name: 'app_fournisseur_inactif', methods: ['GET'])]
    public function indexInactif(FournisseurRepository $repository): Response
    {
        return $this->render('fournisseur/index_inactif.html.twig', [
            'elements' => $repository->findAllInactif(),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/new', name: 'app_fournisseur_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $element = new Fournisseur();
        $form = $this->createForm(FournisseurType::class, $element);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($element);
            $entityManager->flush();

            return $this->redirectToRoute('app_fournisseur_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('fournisseur/new.html.twig', [
            'element' => $element,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_fournisseur_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(Fournisseur $element): Response
    {
        return $this->render('fournisseur/show.html.twig', [
            'element' => $element,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/edit', name: 'app_fournisseur_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Fournisseur $element, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(FournisseurType::class, $element);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_fournisseur_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('fournisseur/edit.html.twig', [
            'element' => $element,
            'form' => $form,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/toggle-actif', name: 'app_fournisseur_toggle_actif', methods: ['POST'])]
    public function toggleActif(Request $request, Fournisseur $element, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('toggle_actif'.$element->getId(), $this->jetonBascule($request))) {
            $element->setActif(!$element->isActif());
            $element->setDateDesactivation($element->isActif() ? null : new \DateTime());
            $entityManager->flush();
            $this->addFlash('success', 'Le statut a été mis à jour.');
        }

        return $this->retourListe($request) ?? $this->redirectToRoute('app_fournisseur_show', ['id' => $element->getId()], Response::HTTP_SEE_OTHER);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_fournisseur_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, Fournisseur $element, EntityManagerInterface $entityManager): Response
    {
        // Encore lié à des produits ou consommables : il en est simplement retiré.
        return $this->supprimerDesactive($request, $entityManager, $element, 'app_fournisseur_inactif', (string) $element->getNom(),
            function (Fournisseur $e) {
                foreach ($e->getProduits()->toArray() as $produit) {
                    $produit->removeFournisseur($e);
                }
                foreach ($e->getConsommables()->toArray() as $consommable) {
                    $consommable->setFournisseur(null);
                }
                foreach ($e->getSousConsommables()->toArray() as $sous) {
                    $sous->setFournisseur(null);
                }
                foreach ($e->getSousProduits()->toArray() as $sous) {
                    $sous->setFournisseur(null);
                }

                return 0;
            });
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/bulk/reactivate', name: 'app_fournisseur_bulk_reactivate', methods: ['POST'])]
    public function bulkReactivate(Request $request, FournisseurRepository $repository, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('bulk_reactivate_fournisseur', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');

            return $this->redirectToRoute('app_fournisseur_inactif');
        }

        $ids = $request->getPayload()->all('ids');
        $ids = array_filter(array_map('intval', is_array($ids) ? $ids : []));
        if (empty($ids)) {
            $this->addFlash('warning', 'Aucun fournisseur sélectionné.');

            return $this->redirectToRoute('app_fournisseur_inactif');
        }

        $count = 0;
        foreach ($repository->findBy(['id' => $ids]) as $e) {
            if (!$e->isActif()) {
                $e->setActif(true);
                $e->setDateDesactivation(null);
                $count++;
            }
        }
        $entityManager->flush();

        $this->addFlash('success', sprintf('%d fournisseur(s) réactivé(s).', $count));

        return $this->redirectToRoute('app_fournisseur_inactif');
    }

}
