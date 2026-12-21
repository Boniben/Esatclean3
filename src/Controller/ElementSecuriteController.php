<?php

namespace App\Controller;

use App\Controller\Traits\ImageImportTrait;
use App\Entity\ElementSecurite;
use App\Form\ElementSecuriteType;
use App\Repository\ElementSecuriteRepository;
use App\Controller\Traits\SuppressionDesactiveTrait;
use App\Service\SuppressionReferentiel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/element/securite')]
#[IsGranted('ROLE_MONITEUR')]
final class ElementSecuriteController extends AbstractController
{
    use ImageImportTrait;

    use RetourListeTrait;
    use SuppressionDesactiveTrait;

    #[Route(name: 'app_element_securite_index', methods: ['GET'])]
    public function index(ElementSecuriteRepository $repo): Response
    {
        return $this->render('element_securite/index.html.twig', [
            'element_securites' => $repo->findAllActif(),
        ]);
    }

    #[Route('/inactif', name: 'app_element_securite_inactif', methods: ['GET'])]
    public function indexInactif(ElementSecuriteRepository $repository): Response
    {
        return $this->render('element_securite/index_inactif.html.twig', [
            'element_securites' => $repository->findAllInactif(),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/new', name: 'app_element_securite_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em): Response
    {
        $es   = new ElementSecurite();
        $form = $this->createForm(ElementSecuriteType::class, $es);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($es);
            $em->flush(); // flush d'abord → on a l'ID

            /** @var UploadedFile|null $file */
            $file = $form->get('pictoFile')->getData();
            $this->savePicto($file, $es, $em);

            return $this->redirectToRoute('app_element_securite_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('element_securite/new.html.twig', [
            'element_securite' => $es,
            'form'             => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_element_securite_show', methods: ['GET'])]
    public function show(ElementSecurite $es): Response
    {
        return $this->render('element_securite/show.html.twig', [
            'element_securite' => $es,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/edit', name: 'app_element_securite_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, ElementSecurite $es, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(ElementSecuriteType::class, $es);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile|null $file */
            $file = $form->get('pictoFile')->getData();
            $this->savePicto($file, $es, $em);
            $em->flush();

            return $this->redirectToRoute('app_element_securite_show', ['id' => $es->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('element_securite/edit.html.twig', [
            'element_securite' => $es,
            'form'             => $form,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/toggle-actif', name: 'app_element_securite_toggle_actif', methods: ['POST'])]
    public function toggleActif(Request $request, ElementSecurite $es, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('toggle_actif'.$es->getId(), $this->jetonBascule($request))) {
            $desactiver = $es->isActif();
            $now = new \DateTime();
            $es->setActif(!$desactiver);
            $es->setDateDesactivation($desactiver ? $now : null);
            $this->addFlash('success', $desactiver
                ? 'Élément de sécurité désactivé : les fiches qui l\'utilisent passent au rouge.'
                : 'Élément de sécurité réactivé.');
            $entityManager->flush();
        }

        return $this->retourListe($request) ?? $this->redirectToRoute('app_element_securite_show', ['id' => $es->getId()], Response::HTTP_SEE_OTHER);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_element_securite_delete', methods: ['POST'])]
    public function delete(Request $request, ElementSecurite $es, EntityManagerInterface $entityManager, SuppressionReferentiel $suppression): Response
    {
        $nom = (string) $es->getNom();

        return $this->supprimerDesactive($request, $entityManager, $es, 'app_element_securite_inactif', $nom,
            fn ($e) => $suppression->detacher($e, $nom));
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/bulk/reactivate', name: 'app_element_securite_bulk_reactivate', methods: ['POST'])]
    public function bulkReactivate(Request $request, ElementSecuriteRepository $repository, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('bulk_reactivate_element_securite', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');

            return $this->redirectToRoute('app_element_securite_inactif');
        }

        $ids = $request->getPayload()->all('ids');
        $ids = array_filter(array_map('intval', is_array($ids) ? $ids : []));
        $count = 0;
        foreach ($ids ? $repository->findBy(['id' => $ids]) : [] as $e) {
            if (!$e->isActif()) {
                $e->setActif(true);
                $e->setDateDesactivation(null);
                $count++;
            }
        }
        $entityManager->flush();

        $this->addFlash($count ? 'success' : 'warning', $count ? sprintf('%d élément(s) de sécurité réactivé(s).', $count) : 'Aucun élément sélectionné.');

        return $this->redirectToRoute('app_element_securite_inactif');
    }

    // ── Helper upload ─────────────────────────────────────────────────────────

    private function savePicto(?UploadedFile $file, ElementSecurite $es, EntityManagerInterface $em): void
    {
        if (!$file) {
            return;
        }

        $dir = $this->getParameter('kernel.project_dir') . '/public/PictoElementSecuritePNG';

        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $fileName = $es->getId() . '.png';
        $this->imageImport->enregistrer($file, $dir, $fileName);

        $es->setPicto($fileName);
        $em->flush();
    }
}
