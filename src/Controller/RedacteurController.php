<?php

namespace App\Controller;

use App\Entity\Redacteur;
use App\Form\RedacteurType;
use App\Repository\RedacteurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/redacteur')]
#[IsGranted('ROLE_MONITEUR')]
final class RedacteurController extends AbstractController
{
    #[Route(name: 'app_redacteur_index', methods: ['GET'])]
    public function index(RedacteurRepository $redacteurRepository): Response
    {
        return $this->render('redacteur/index.html.twig', [
            'redacteurs' => $redacteurRepository->findBy([], ['initial' => 'ASC']),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/new', name: 'app_redacteur_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $redacteur = new Redacteur();
        $form = $this->createForm(RedacteurType::class, $redacteur);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $redacteur->setInitial(mb_strtoupper(trim((string) $redacteur->getInitial())));
            $entityManager->persist($redacteur);
            $entityManager->flush();
            $this->addFlash('success', sprintf('Rédacteur « %s » créé.', $redacteur->getInitial()));

            return $this->redirectToRoute('app_redacteur_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('redacteur/new.html.twig', [
            'redacteur' => $redacteur,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_redacteur_show', methods: ['GET'])]
    public function show(Redacteur $redacteur): Response
    {
        return $this->render('redacteur/show.html.twig', [
            'redacteur' => $redacteur,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/edit', name: 'app_redacteur_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Redacteur $redacteur, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(RedacteurType::class, $redacteur);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $redacteur->setInitial(mb_strtoupper(trim((string) $redacteur->getInitial())));
            $entityManager->flush();
            $this->addFlash('success', sprintf('Rédacteur « %s » modifié.', $redacteur->getInitial()));

            return $this->redirectToRoute('app_redacteur_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('redacteur/edit.html.twig', [
            'redacteur' => $redacteur,
            'form' => $form,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_redacteur_delete', methods: ['POST'])]
    public function delete(Request $request, Redacteur $redacteur, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$redacteur->getId(), $request->getPayload()->getString('_token'))) {
            $nbFiches = $redacteur->getInterventions()->count();
            if ($nbFiches > 0) {
                // La base refuse la suppression (fiches signées par ce rédacteur)
                $this->addFlash('warning', sprintf(
                    'Impossible de supprimer « %s » : il a rédigé %d fiche(s). Pour qu\'il ne rédige plus, coupe plutôt l\'accès de son compte.',
                    $redacteur->getInitial(),
                    $nbFiches
                ));

                return $this->redirectToRoute('app_redacteur_show', ['id' => $redacteur->getId()], Response::HTTP_SEE_OTHER);
            }
            $this->addFlash('success', sprintf('Rédacteur « %s » supprimé.', $redacteur->getInitial()));
            $entityManager->remove($redacteur);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_redacteur_index', [], Response::HTTP_SEE_OTHER);
    }
}
