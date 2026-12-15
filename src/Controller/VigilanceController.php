<?php

namespace App\Controller;

use App\Controller\Traits\SuppressionDesactiveTrait;
use App\Entity\Vigilance;
use App\Form\VigilanceType;
use App\Repository\VigilanceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/vigilance')]
#[IsGranted('ROLE_MONITEUR')]
final class VigilanceController extends AbstractController
{
    use SuppressionDesactiveTrait;

    #[Route(name: 'app_vigilance_index', methods: ['GET'])]
    public function index(VigilanceRepository $vigilanceRepository): Response
    {
        return $this->render('vigilance/index.html.twig', [
            'vigilances' => $vigilanceRepository->findAllActif(),
        ]);
    }

    #[Route('/inactif', name: 'app_vigilance_inactif', methods: ['GET'])]
    public function indexInactif(VigilanceRepository $vigilanceRepository): Response
    {
        return $this->render('vigilance/index_inactif.html.twig', [
            'vigilances' => $vigilanceRepository->findAllInactif(),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/new', name: 'app_vigilance_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $vigilance = new Vigilance();
        $form = $this->createForm(VigilanceType::class, $vigilance, [
            'picto_upload_mode' => true,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $uploadedPicto = $form->get('pictoFile')->getData();

            $entityManager->persist($vigilance);
            $entityManager->flush();

            if ($uploadedPicto) {
                $targetDirectory = $this->getParameter('kernel.project_dir').'/public/PictoVigilancePNG';

                if (!is_dir($targetDirectory)) {
                    mkdir($targetDirectory, 0775, true);
                }

                $pictoFileName = $vigilance->getId().'.png';
                $uploadedPicto->move($targetDirectory, $pictoFileName);

                $vigilance->setPicto($pictoFileName);
                $entityManager->flush();
            }

            return $this->redirectToRoute('app_vigilance_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('vigilance/new.html.twig', [
            'vigilance' => $vigilance,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_vigilance_show', methods: ['GET'])]
    public function show(Vigilance $vigilance): Response
    {
        return $this->render('vigilance/show.html.twig', [
            'vigilance' => $vigilance,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/edit', name: 'app_vigilance_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Vigilance $vigilance, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(VigilanceType::class, $vigilance, [
            'picto_upload_mode' => true,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $uploadedPicto = $form->get('pictoFile')->getData();

            if ($uploadedPicto) {
                $targetDirectory = $this->getParameter('kernel.project_dir').'/public/PictoVigilancePNG';

                if (!is_dir($targetDirectory)) {
                    mkdir($targetDirectory, 0775, true);
                }

                $pictoFileName = $vigilance->getId().'.png';
                $targetPath = $targetDirectory.'/'.$pictoFileName;

                if (file_exists($targetPath)) {
                    unlink($targetPath);
                }

                $uploadedPicto->move($targetDirectory, $pictoFileName);
                $vigilance->setPicto($pictoFileName);
            }

            $entityManager->flush();

            return $this->redirectToRoute('app_vigilance_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('vigilance/edit.html.twig', [
            'vigilance' => $vigilance,
            'form' => $form,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/toggle-actif', name: 'app_vigilance_toggle_actif', methods: ['POST'])]
    public function toggleActif(Request $request, Vigilance $vigilance, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('toggle_actif'.$vigilance->getId(), $request->getPayload()->getString('_token'))) {
            $vigilance->setActif(!$vigilance->isActif());
            $vigilance->setDateDesactivation($vigilance->isActif() ? null : new \DateTime());
            $entityManager->flush();
            $this->addFlash('success', 'Le statut a été mis à jour.');
        }

        return $this->redirectToRoute('app_vigilance_show', ['id' => $vigilance->getId()], Response::HTTP_SEE_OTHER);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_vigilance_delete', methods: ['POST'])]
    public function delete(Request $request, Vigilance $vigilance, EntityManagerInterface $entityManager): Response
    {
        // Une vigilance utilisée peut être supprimée : elle est retirée des fiches,
        // et chaque fiche concernée garde la mention derrière son voyant rouge.
        $detacher = function (Vigilance $v) use ($entityManager): int {
            $message = sprintf(
                'La vigilance « %s »%s a été supprimée le %s : elle a été retirée de la fiche.',
                $v->getDefinition(),
                $v->getDateDesactivation() ? ' (désactivée le '.$v->getDateDesactivation()->format('d/m/Y').')' : '',
                (new \DateTime())->format('d/m/Y')
            );
            $fiches = [];
            foreach ($v->getVigilanceInterventions()->toArray() as $vi) {
                $fiche = $vi->getIntervention();
                if ($fiche && !isset($fiches[$fiche->getId()])) {
                    $fiche->ajouterElementSupprime($message);
                    $fiches[$fiche->getId()] = true;
                }
                $v->removeVigilanceIntervention($vi);
                $fiche?->removeVigilanceIntervention($vi);
                $entityManager->remove($vi);
            }

            return count($fiches);
        };

        return $this->supprimerDesactive($request, $entityManager, $vigilance, 'app_vigilance_inactif', (string) $vigilance->getDefinition(), $detacher);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/bulk/reactivate', name: 'app_vigilance_bulk_reactivate', methods: ['POST'])]
    public function bulkReactivate(Request $request, VigilanceRepository $vigilanceRepository, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('bulk_reactivate_vigilance', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');
            return $this->redirectToRoute('app_vigilance_inactif');
        }

        $ids = $request->getPayload()->all('ids');
        $ids = array_filter(array_map('intval', is_array($ids) ? $ids : []));
        if (empty($ids)) {
            $this->addFlash('warning', 'Aucune vigilance sélectionnée.');
            return $this->redirectToRoute('app_vigilance_inactif');
        }

        $count = 0;
        foreach ($vigilanceRepository->findBy(['id' => $ids]) as $v) {
            if (!$v->isActif()) {
                $v->setActif(true);
                $v->setDateDesactivation(null);
                $count++;
            }
        }
        $entityManager->flush();

        $this->addFlash('success', sprintf('%d vigilance(s) réactivée(s).', $count));
        return $this->redirectToRoute('app_vigilance_inactif');
    }
}
