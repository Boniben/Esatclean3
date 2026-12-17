<?php

namespace App\Controller;

use App\Controller\Traits\SuppressionDesactiveTrait;
use App\Entity\SurfaceApplication;
use App\Form\SurfaceApplicationType;
use App\Repository\SurfaceApplicationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Surfaces d'application préférentielles des produits : gérées par l'admin, consultables par le moniteur. */
#[Route('/surface-application')]
#[IsGranted('ROLE_MONITEUR')]
final class SurfaceApplicationController extends AbstractController
{
    use RetourListeTrait;

    use SuppressionDesactiveTrait;

    #[Route(name: 'app_surface_application_index', methods: ['GET'])]
    public function index(SurfaceApplicationRepository $repository): Response
    {
        return $this->render('surface_application/index.html.twig', [
            'elements' => $repository->findAllActif(),
        ]);
    }

    #[Route('/inactif', name: 'app_surface_application_inactif', methods: ['GET'])]
    public function indexInactif(SurfaceApplicationRepository $repository): Response
    {
        return $this->render('surface_application/index_inactif.html.twig', [
            'elements' => $repository->findAllInactif(),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/new', name: 'app_surface_application_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $element = new SurfaceApplication();
        $form = $this->createForm(SurfaceApplicationType::class, $element);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($element);
            $entityManager->flush();

            return $this->redirectToRoute('app_surface_application_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('surface_application/new.html.twig', [
            'element' => $element,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_surface_application_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(SurfaceApplication $element): Response
    {
        return $this->render('surface_application/show.html.twig', [
            'element' => $element,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/edit', name: 'app_surface_application_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, SurfaceApplication $element, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(SurfaceApplicationType::class, $element);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            return $this->redirectToRoute('app_surface_application_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('surface_application/edit.html.twig', [
            'element' => $element,
            'form' => $form,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/toggle-actif', name: 'app_surface_application_toggle_actif', methods: ['POST'])]
    public function toggleActif(Request $request, SurfaceApplication $element, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('toggle_actif'.$element->getId(), $this->jetonBascule($request))) {
            $element->setActif(!$element->isActif());
            $element->setDateDesactivation($element->isActif() ? null : new \DateTime());
            $entityManager->flush();
            $this->addFlash('success', 'Le statut a été mis à jour.');
        }

        return $this->retourListe($request) ?? $this->redirectToRoute('app_surface_application_show', ['id' => $element->getId()], Response::HTTP_SEE_OTHER);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_surface_application_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, SurfaceApplication $element, EntityManagerInterface $entityManager): Response
    {
        // Encore liée à des produits : elle en est simplement retirée.
        return $this->supprimerDesactive($request, $entityManager, $element, 'app_surface_application_inactif', (string) $element->getNom(),
            function (SurfaceApplication $e) {
                foreach ($e->getProduits()->toArray() as $produit) {
                    $produit->setSurfaceApplication(null);
                }

                return 0;
            });
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/bulk/reactivate', name: 'app_surface_application_bulk_reactivate', methods: ['POST'])]
    public function bulkReactivate(Request $request, SurfaceApplicationRepository $repository, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('bulk_reactivate_surface_application', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');

            return $this->redirectToRoute('app_surface_application_inactif');
        }

        $ids = $request->getPayload()->all('ids');
        $ids = array_filter(array_map('intval', is_array($ids) ? $ids : []));
        if (empty($ids)) {
            $this->addFlash('warning', 'Aucune surface d\'application sélectionnée.');

            return $this->redirectToRoute('app_surface_application_inactif');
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

        $this->addFlash('success', sprintf('%d surface(s) d\'application réactivée(s).', $count));

        return $this->redirectToRoute('app_surface_application_inactif');
    }

}
