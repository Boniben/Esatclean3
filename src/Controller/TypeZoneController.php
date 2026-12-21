<?php

namespace App\Controller;

use App\Controller\Traits\ImageImportTrait;
use App\Controller\Traits\SuppressionDesactiveTrait;
use App\Entity\TypeZone;
use App\Form\TypeZoneType;
use App\Repository\TypeZoneRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/type/zone')]
#[IsGranted('ROLE_MONITEUR')]
final class TypeZoneController extends AbstractController
{
    use ImageImportTrait;

    use RetourListeTrait;

    use SuppressionDesactiveTrait;

    #[Route(name: 'app_type_zone_index', methods: ['GET'])]
    public function index(TypeZoneRepository $typeZoneRepository): Response
    {
        return $this->render('type_zone/index.html.twig', [
            'type_zones' => $typeZoneRepository->findAllActif(),
        ]);
    }

    #[Route('/inactif', name: 'app_type_zone_inactif', methods: ['GET'])]
    public function indexInactif(TypeZoneRepository $typeZoneRepository): Response
    {
        return $this->render('type_zone/index_inactif.html.twig', [
            'type_zones' => $typeZoneRepository->findAllInactif(),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/new', name: 'app_type_zone_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $typeZone = new TypeZone();
        $form = $this->createForm(TypeZoneType::class, $typeZone);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($typeZone);
            $entityManager->flush();

            $uploadedPicto = $form->get('pictoFile')->getData();
            if ($uploadedPicto) {
                $targetDirectory = $this->getParameter('kernel.project_dir') . '/public/PictoTypeZonePNG';
                if (!is_dir($targetDirectory)) {
                    mkdir($targetDirectory, 0775, true);
                }
                $pictoFileName = $typeZone->getId() . '.png';
                $this->imageImport->enregistrer($uploadedPicto, $targetDirectory, $pictoFileName);
                $typeZone->setPicto($pictoFileName);
                $entityManager->flush();
            }

            return $this->redirectToRoute('app_type_zone_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('type_zone/new.html.twig', [
            'type_zone' => $typeZone,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_type_zone_show', methods: ['GET'])]
    public function show(TypeZone $typeZone): Response
    {
        return $this->render('type_zone/show.html.twig', [
            'type_zone' => $typeZone,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/edit', name: 'app_type_zone_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, TypeZone $typeZone, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(TypeZoneType::class, $typeZone);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $uploadedPicto = $form->get('pictoFile')->getData();
            if ($uploadedPicto) {
                $targetDirectory = $this->getParameter('kernel.project_dir') . '/public/PictoTypeZonePNG';
                if (!is_dir($targetDirectory)) {
                    mkdir($targetDirectory, 0775, true);
                }
                $pictoFileName = $typeZone->getId() . '.png';
                $this->imageImport->enregistrer($uploadedPicto, $targetDirectory, $pictoFileName);
                $typeZone->setPicto($pictoFileName);
            }

            $entityManager->flush();
            return $this->redirectToRoute('app_type_zone_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('type_zone/edit.html.twig', [
            'type_zone' => $typeZone,
            'form' => $form,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_type_zone_delete', methods: ['POST'])]
    public function delete(Request $request, TypeZone $typeZone, EntityManagerInterface $entityManager): Response
    {
        return $this->supprimerDesactive($request, $entityManager, $typeZone, 'app_type_zone_inactif', (string) $typeZone->getNom());
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/toggle-actif', name: 'app_type_zone_toggle_actif', methods: ['POST'])]
    public function toggleActif(Request $request, TypeZone $typeZone, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('toggle_actif'.$typeZone->getId(), $this->jetonBascule($request))) {
            if ($typeZone->isActif()) {
                $typeZone->setActif(false);
                $typeZone->setDateDesactivation(new \DateTime());
                $nb = $typeZone->getZonesClients()->count();
                $this->addFlash('success', $nb > 0
                    ? sprintf('Type de zone désactivé. Il n\'est plus proposé pour les nouveaux ajouts ; les %d zones existant(s) qui l\'utilisent ne changent pas.', $nb)
                    : 'Type de zone désactivé.');
            } else {
                $typeZone->setActif(true);
                $typeZone->setDateDesactivation(null);
                $this->addFlash('success', 'Type de zone réactivé.');
            }
            $entityManager->flush();
        }

        return $this->retourListe($request) ?? $this->redirectToRoute('app_type_zone_show', ['id' => $typeZone->getId()], Response::HTTP_SEE_OTHER);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/bulk/reactivate', name: 'app_type_zone_bulk_reactivate', methods: ['POST'])]
    public function bulkReactivate(Request $request, TypeZoneRepository $typeZoneRepository, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('bulk_reactivate_type_zone', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');
            return $this->redirectToRoute('app_type_zone_inactif');
        }

        $ids = $request->getPayload()->all('ids');
        $ids = array_filter(array_map('intval', is_array($ids) ? $ids : []));
        if (empty($ids)) {
            $this->addFlash('warning', 'Aucun type de zone sélectionné.');
            return $this->redirectToRoute('app_type_zone_inactif');
        }

        $count = 0;
        foreach ($typeZoneRepository->findBy(['id' => $ids]) as $t) {
            if (!$t->isActif()) {
                $t->setActif(true);
                $t->setDateDesactivation(null);
                $count++;
            }
        }
        $entityManager->flush();

        $this->addFlash('success', sprintf('%d type(s) de zone réactivé(s).', $count));
        return $this->redirectToRoute('app_type_zone_inactif');
    }
}
