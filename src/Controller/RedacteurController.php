<?php

namespace App\Controller;

use App\Entity\Redacteur;
use App\Form\RedacteurType;
use App\Repository\RedacteurRepository;
use App\Controller\Traits\SuppressionDesactiveTrait;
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
    use RetourListeTrait;
    use SuppressionDesactiveTrait;

    #[Route(name: 'app_redacteur_index', methods: ['GET'])]
    public function index(RedacteurRepository $redacteurRepository): Response
    {
        return $this->render('redacteur/index.html.twig', [
            'redacteurs' => $redacteurRepository->findAllActif(),
        ]);
    }

    #[Route('/inactif', name: 'app_redacteur_inactif', methods: ['GET'])]
    public function indexInactif(RedacteurRepository $redacteurRepository): Response
    {
        return $this->render('redacteur/index_inactif.html.twig', [
            'redacteurs' => $redacteurRepository->findAllInactif(),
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

    /**
     * Un rédacteur désactivé ne signe plus de nouvelle fiche et n'est plus proposé pour
     * relier un compte ; les fiches qu'il a signées gardent ses initiales.
     */
    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/toggle-actif', name: 'app_redacteur_toggle_actif', methods: ['POST'])]
    public function toggleActif(Request $request, Redacteur $redacteur, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('toggle_actif'.$redacteur->getId(), $this->jetonBascule($request))) {
            $desactiver = $redacteur->isActif();
            $redacteur->setActif(!$desactiver);
            $redacteur->setDateDesactivation($desactiver ? new \DateTime() : null);
            $entityManager->flush();
            $this->addFlash('success', sprintf('Rédacteur « %s » %s.', $redacteur->getInitial(), $desactiver ? 'désactivé' : 'réactivé'));
        }

        return $this->retourListe($request) ?? $this->redirectToRoute('app_redacteur_show', ['id' => $redacteur->getId()], Response::HTTP_SEE_OTHER);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_redacteur_delete', methods: ['POST'])]
    public function delete(Request $request, Redacteur $redacteur, EntityManagerInterface $entityManager): Response
    {
        // Un rédacteur qui a signé des fiches ne peut pas être supprimé (la base le refuse) ;
        // sinon on le détache d'abord de son compte éventuel.
        $detacher = $redacteur->getInterventions()->isEmpty()
            ? function (Redacteur $r): int { $r->getUser()?->setRedacteur(null); return 0; }
            : null;

        return $this->supprimerDesactive($request, $entityManager, $redacteur, 'app_redacteur_inactif', (string) $redacteur->getInitial(), $detacher);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/bulk/reactivate', name: 'app_redacteur_bulk_reactivate', methods: ['POST'])]
    public function bulkReactivate(Request $request, RedacteurRepository $repository, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('bulk_reactivate_redacteur', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');

            return $this->redirectToRoute('app_redacteur_inactif');
        }

        $ids = $request->getPayload()->all('ids');
        $ids = array_filter(array_map('intval', is_array($ids) ? $ids : []));
        $count = 0;
        foreach ($ids ? $repository->findBy(['id' => $ids]) : [] as $r) {
            if (!$r->isActif()) {
                $r->setActif(true);
                $r->setDateDesactivation(null);
                $count++;
            }
        }
        $entityManager->flush();

        $this->addFlash($count ? 'success' : 'warning', $count ? sprintf('%d rédacteur(s) réactivé(s).', $count) : 'Aucun rédacteur sélectionné.');

        return $this->redirectToRoute('app_redacteur_inactif');
    }
}
