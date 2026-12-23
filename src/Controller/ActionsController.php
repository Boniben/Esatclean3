<?php

namespace App\Controller;

use App\Controller\Traits\SuppressionDesactiveTrait;
use App\Service\ActionsRecherche;
use App\Service\SuppressionReferentiel;
use App\Entity\Actions;
use App\Form\ActionsType;
use App\Repository\ActionsRepository;
use App\Repository\TypeNecessaireRepository;
use App\Repository\MeoProduitRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;


#[Route('/actions')]
#[IsGranted('ROLE_MONITEUR')]
final class ActionsController extends AbstractController
{
    use RetourListeTrait;

    use SuppressionDesactiveTrait;

    #[Route(name: 'app_actions_index', methods: ['GET'])]
    public function index(ActionsRepository $actionsRepository, ActionsRecherche $actionsRecherche): Response
    {
        return $this->render('actions/index.html.twig', [
            'actions' => $actionsRepository->findAllActif(),
            'actionsJson' => $actionsRecherche->json(),
        ]);
    }

    #[Route('/inactif', name: 'app_actions_inactif', methods: ['GET'])]
    public function indexInactif(ActionsRepository $actionsRepository): Response
    {
        return $this->render('actions/index_inactif.html.twig', [
            'actions' => $actionsRepository->findAllInactif(),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/new', name: 'app_actions_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, TypeNecessaireRepository $typeNecessaireRepository, MeoProduitRepository $meoProduitRepository): Response
    {
        $action = new Actions();
        $form = $this->createForm(ActionsType::class, $action);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($action);
            $entityManager->flush();

            return $this->redirectToRoute('app_actions_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('actions/new.html.twig', [
            'action' => $action,
            'form' => $form,
            'typesNecessaires' => $typeNecessaireRepository->findAll(),
            'meoProduits' => $this->donneesMeo($meoProduitRepository, $action),
        ]);
    }

    #[Route('/{id}', name: 'app_actions_show', methods: ['GET'])]
    public function show(Actions $action): Response
    {
        return $this->render('actions/show.html.twig', [
            'action' => $action,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/edit', name: 'app_actions_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Actions $action, EntityManagerInterface $entityManager, TypeNecessaireRepository $typeNecessaireRepository, MeoProduitRepository $meoProduitRepository): Response
    {
        $form = $this->createForm(ActionsType::class, $action);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_actions_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('actions/edit.html.twig', [
            'action' => $action,
            'form' => $form,
            'typesNecessaires' => $typeNecessaireRepository->findAll(),
            'meoProduits' => $this->donneesMeo($meoProduitRepository, $action),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_actions_delete', methods: ['POST'])]
    public function delete(Request $request, Actions $action, EntityManagerInterface $entityManager, SuppressionReferentiel $suppression): Response
    {
        $nom = $action->getLabel();

        return $this->supprimerDesactive($request, $entityManager, $action, 'app_actions_inactif', $nom,
            fn ($e) => $suppression->detacher($e, $nom));
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/toggle-actif', name: 'app_actions_toggle_actif', methods: ['POST'])]
    public function toggleActif(Request $request, Actions $action, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('toggle_actif'.$action->getId(), $this->jetonBascule($request))) {
            $newState = !$action->isActif();
            $action->setActif($newState);
            $action->setDateDesactivation($newState ? null : new \DateTime());
            $entityManager->flush();
        }

        return $this->retourListe($request) ?? $this->redirectToRoute('app_actions_show', ['id' => $action->getId()], Response::HTTP_SEE_OTHER);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/bulk/reactivate', name: 'app_actions_bulk_reactivate', methods: ['POST'])]
    public function bulkReactivate(Request $request, ActionsRepository $actionsRepository, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('bulk_reactivate_actions', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');
            return $this->redirectToRoute('app_actions_inactif');
        }

        $ids = $request->getPayload()->all('ids');
        $ids = array_filter(array_map('intval', is_array($ids) ? $ids : []));

        if (empty($ids)) {
            $this->addFlash('warning', 'Aucune action sélectionnée.');
            return $this->redirectToRoute('app_actions_inactif');
        }

        $count = 0;
        foreach ($actionsRepository->findBy(['id' => $ids]) as $action) {
            if (!$action->isActif()) {
                $action->setActif(true);
                $action->setDateDesactivation(null);
                $count++;
            }
        }
        $entityManager->flush();

        $this->addFlash('success', sprintf('%d action(s) réactivée(s).', $count));
        return $this->redirectToRoute('app_actions_inactif');
    }

    /**
     * Mises en œuvre produit de l'écran de création/modification. Seules les
     * actives sont proposées au choix ; celle de l'action, si elle a été
     * désactivée depuis, est ajoutée uniquement pour dessiner la carte actuelle.
     */
    private function donneesMeo(MeoProduitRepository $meoProduitRepository, Actions $action): array
    {
        $meos = $meoProduitRepository->findBy(['actif' => true]);
        $actuelle = $action->getMeoProduit();
        if ($actuelle && !in_array($actuelle, $meos, true)) {
            $meos[] = $actuelle;
        }

        $donnees = [];
        foreach ($meos as $meo) {
            $produit = $meo->getProduit();
            $contenant = $meo->getContenant();
            $donnees[] = [
                'id' => $meo->getId(),
                'actif' => (bool) $meo->isActif(),
                'volume' => $meo->getVolumeProduit(),
                'uniteVolume' => $meo->getUniteVolume()?->getNom(),
                'produit' => $produit ? [
                    'code' => $produit->getCode(),
                    'nom' => $produit->getNom(),
                    'couleur' => $produit->getCouleur(),
                ] : null,
                'contenant' => $contenant ? [
                    'id' => $contenant->getId(),
                    'nom' => $contenant->getNom(),
                    'volumeEau' => $contenant->getVolumeEau(),
                    'uniteVolumeEau' => $contenant->getUniteVolume()?->getNom(),
                ] : null,
                'moyenDosage' => $meo->getMoyenDosage() ? [
                    'id' => $meo->getMoyenDosage()->getId(),
                    'code' => $meo->getMoyenDosage()->getCode(),
                ] : null,
                'tempsContact' => $meo->getTempsContact() ? [
                    'id' => $meo->getTempsContact()->getId(),
                    'temps' => $meo->getTempsContact()->getTempsContact(),
                ] : null,
            ];
        }

        // « Pas de produit » (P.00) en premier, puis par code produit
        usort($donnees, fn ($a, $b) => strnatcmp($a['produit']['code'] ?? '', $b['produit']['code'] ?? '') ?: $a['id'] <=> $b['id']);

        return $donnees;
    }
}
