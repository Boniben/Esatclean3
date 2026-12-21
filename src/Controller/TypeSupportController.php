<?php

namespace App\Controller;

use App\Controller\Traits\ImageImportTrait;
use App\Controller\Traits\SuppressionDesactiveTrait;
use App\Entity\TypeSupport;
use App\Form\TypeSupportType;
use App\Repository\TypeSupportRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/type/support')]
#[IsGranted('ROLE_MONITEUR')]
final class TypeSupportController extends AbstractController
{
    use ImageImportTrait;

    use RetourListeTrait;

    use SuppressionDesactiveTrait;

    #[Route(name: 'app_type_support_index', methods: ['GET'])]
    public function index(TypeSupportRepository $typeSupportRepository): Response
    {
        return $this->render('type_support/index.html.twig', [
            'type_supports' => $typeSupportRepository->findAllActif(),
        ]);
    }

    #[Route('/inactif', name: 'app_type_support_inactif', methods: ['GET'])]
    public function indexInactif(TypeSupportRepository $typeSupportRepository): Response
    {
        return $this->render('type_support/index_inactif.html.twig', [
            'type_supports' => $typeSupportRepository->findAllInactif(),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/new', name: 'app_type_support_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $typeSupport = new TypeSupport();
        $form = $this->createForm(TypeSupportType::class, $typeSupport);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($typeSupport);
            $entityManager->flush();

            $uploadedPicto = $form->get('pictoFile')->getData();
            if ($uploadedPicto) {
                $targetDirectory = $this->getParameter('kernel.project_dir') . '/public/PictoTypeSupportPNG';
                if (!is_dir($targetDirectory)) {
                    mkdir($targetDirectory, 0775, true);
                }
                $pictoFileName = $typeSupport->getId() . '.png';
                $this->imageImport->enregistrer($uploadedPicto, $targetDirectory, $pictoFileName);
                $typeSupport->setPicto($pictoFileName);
                $entityManager->flush();
            }

            return $this->redirectToRoute('app_type_support_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('type_support/new.html.twig', [
            'type_support' => $typeSupport,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_type_support_show', methods: ['GET'])]
    public function show(TypeSupport $typeSupport): Response
    {
        return $this->render('type_support/show.html.twig', [
            'type_support' => $typeSupport,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/edit', name: 'app_type_support_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, TypeSupport $typeSupport, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(TypeSupportType::class, $typeSupport);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $uploadedPicto = $form->get('pictoFile')->getData();
            if ($uploadedPicto) {
                $targetDirectory = $this->getParameter('kernel.project_dir') . '/public/PictoTypeSupportPNG';
                if (!is_dir($targetDirectory)) {
                    mkdir($targetDirectory, 0775, true);
                }
                $pictoFileName = $typeSupport->getId() . '.png';
                $this->imageImport->enregistrer($uploadedPicto, $targetDirectory, $pictoFileName);
                $typeSupport->setPicto($pictoFileName);
            }
            $entityManager->flush();
            return $this->redirectToRoute('app_type_support_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('type_support/edit.html.twig', [
            'type_support' => $typeSupport,
            'form' => $form,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_type_support_delete', methods: ['POST'])]
    public function delete(Request $request, TypeSupport $typeSupport, EntityManagerInterface $entityManager): Response
    {
        return $this->supprimerDesactive($request, $entityManager, $typeSupport, 'app_type_support_inactif', (string) $typeSupport->getNom());
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/toggle-actif', name: 'app_type_support_toggle_actif', methods: ['POST'])]
    public function toggleActif(Request $request, TypeSupport $typeSupport, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('toggle_actif'.$typeSupport->getId(), $this->jetonBascule($request))) {
            if ($typeSupport->isActif()) {
                $typeSupport->setActif(false);
                $typeSupport->setDateDesactivation(new \DateTime());
                $nb = $typeSupport->getSupportClients()->count();
                $this->addFlash('success', $nb > 0
                    ? sprintf('Type de support désactivé. Il n\'est plus proposé pour les nouveaux ajouts ; les %d supports existant(s) qui l\'utilisent ne changent pas.', $nb)
                    : 'Type de support désactivé.');
            } else {
                $typeSupport->setActif(true);
                $typeSupport->setDateDesactivation(null);
                $this->addFlash('success', 'Type de support réactivé.');
            }
            $entityManager->flush();
        }

        return $this->retourListe($request) ?? $this->redirectToRoute('app_type_support_show', ['id' => $typeSupport->getId()], Response::HTTP_SEE_OTHER);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/bulk/reactivate', name: 'app_type_support_bulk_reactivate', methods: ['POST'])]
    public function bulkReactivate(Request $request, TypeSupportRepository $typeSupportRepository, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('bulk_reactivate_type_support', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');
            return $this->redirectToRoute('app_type_support_inactif');
        }

        $ids = $request->getPayload()->all('ids');
        $ids = array_filter(array_map('intval', is_array($ids) ? $ids : []));
        if (empty($ids)) {
            $this->addFlash('warning', 'Aucun type de support sélectionné.');
            return $this->redirectToRoute('app_type_support_inactif');
        }

        $count = 0;
        foreach ($typeSupportRepository->findBy(['id' => $ids]) as $t) {
            if (!$t->isActif()) {
                $t->setActif(true);
                $t->setDateDesactivation(null);
                $count++;
            }
        }
        $entityManager->flush();

        $this->addFlash('success', sprintf('%d type(s) de support réactivé(s).', $count));
        return $this->redirectToRoute('app_type_support_inactif');
    }
}
