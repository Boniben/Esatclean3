<?php

namespace App\Controller;

use App\Entity\Redacteur;
use App\Entity\User;
use App\Form\UserType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Gestion des accès : créateurs de fiches (moniteurs) et administrateurs.
 */
#[Route('/admin/user')]
#[IsGranted('ROLE_ADMIN', message: 'Accès réservé aux administrateurs.')]
final class UserController extends AbstractController
{
    #[Route(name: 'app_user_index', methods: ['GET'])]
    public function index(UserRepository $userRepository): Response
    {
        return $this->render('user/index.html.twig', [
            'users' => $userRepository->findBy([], ['actif' => 'DESC', 'identifiant' => 'ASC']),
        ]);
    }

    #[Route('/new', name: 'app_user_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em, UserPasswordHasherInterface $hasher): Response
    {
        $user = new User();
        $user->setRoles([User::ROLE_MONITEUR]);
        $form = $this->createForm(UserType::class, $user, ['is_edit' => false]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword($hasher->hashPassword($user, $form->get('plainPassword')->getData()));
            $this->appliquerNouveauRedacteur($form, $user, $em);

            $em->persist($user);
            $em->flush();

            $this->addFlash('success', sprintf('Accès « %s » créé.', $user->getIdentifiant()));
            return $this->redirectToRoute('app_user_index');
        }

        return $this->render('user/new.html.twig', [
            'user' => $user,
            'form' => $form,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_user_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, User $user, EntityManagerInterface $em, UserPasswordHasherInterface $hasher): Response
    {
        $form = $this->createForm(UserType::class, $user, ['is_edit' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($this->estSoiMeme($user) && (!$user->isActif() || !$user->isAdmin())) {
                $this->addFlash('warning', 'Vous ne pouvez pas désactiver votre propre accès ni retirer votre rôle administrateur.');
                return $this->redirectToRoute('app_user_edit', ['id' => $user->getId()]);
            }

            $plainPassword = $form->get('plainPassword')->getData();
            if (!empty($plainPassword)) {
                $user->setPassword($hasher->hashPassword($user, $plainPassword));
            }
            $this->appliquerNouveauRedacteur($form, $user, $em);
            $em->flush();

            $this->addFlash('success', sprintf('Accès « %s » modifié.', $user->getIdentifiant()));
            return $this->redirectToRoute('app_user_index');
        }

        return $this->render('user/edit.html.twig', [
            'user' => $user,
            'form' => $form,
        ]);
    }

    /**
     * Interrupteur : coupe ou rétablit l'accès d'un compte sans le supprimer.
     */
    #[Route('/{id}/toggle-actif', name: 'app_user_toggle_actif', methods: ['POST'])]
    public function toggleActif(Request $request, User $user, EntityManagerInterface $em): Response
    {
        if (!$this->isCsrfTokenValid('toggle_actif' . $user->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');
            return $this->redirectToRoute('app_user_index');
        }

        if ($this->estSoiMeme($user)) {
            $this->addFlash('warning', 'Vous ne pouvez pas couper votre propre accès.');
            return $this->redirectToRoute('app_user_index');
        }

        $user->setActif(!$user->isActif());
        $em->flush();

        $this->addFlash('success', sprintf(
            $user->isActif() ? 'Accès de « %s » rétabli.' : 'Accès de « %s » coupé : la personne est déconnectée et ne peut plus se connecter.',
            $user->getIdentifiant()
        ));

        return $this->redirectToRoute('app_user_index');
    }

    #[Route('/{id}', name: 'app_user_delete', methods: ['POST'])]
    public function delete(Request $request, User $user, EntityManagerInterface $em): Response
    {
        if (!$this->isCsrfTokenValid('delete' . $user->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');
            return $this->redirectToRoute('app_user_index');
        }

        if ($this->estSoiMeme($user)) {
            $this->addFlash('warning', 'Vous ne pouvez pas supprimer votre propre compte.');
            return $this->redirectToRoute('app_user_index');
        }

        // Le rédacteur (et donc la signature des fiches) est conservé : seul le compte est supprimé.
        $identifiant = $user->getIdentifiant();
        $em->remove($user);
        $em->flush();

        $this->addFlash('success', sprintf('Compte « %s » supprimé (son rédacteur et ses fiches sont conservés).', $identifiant));
        return $this->redirectToRoute('app_user_index');
    }

    private function estSoiMeme(User $user): bool
    {
        $moi = $this->getUser();

        return $moi instanceof User && $moi->getId() === $user->getId();
    }

    /**
     * Si des initiales ont été saisies, crée le rédacteur et le relie au compte.
     */
    private function appliquerNouveauRedacteur(FormInterface $form, User $user, EntityManagerInterface $em): void
    {
        $initiales = trim((string) $form->get('nouvellesInitiales')->getData());
        if ($initiales === '') {
            return;
        }

        $redacteur = (new Redacteur())->setInitial(mb_strtoupper($initiales));
        $em->persist($redacteur);
        $user->setRedacteur($redacteur);
    }
}
