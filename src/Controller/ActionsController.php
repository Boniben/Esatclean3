<?php

namespace App\Controller;

use App\Controller\Traits\SuppressionDesactiveTrait;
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
    public function index(ActionsRepository $actionsRepository): Response
    {
        return $this->render('actions/index.html.twig', [
            'actions' => $actionsRepository->findAllActif(),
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

        $typesNecessaires = $typeNecessaireRepository->findAll();
        
        // Récupérer tous les MEO produits actifs avec leurs relations
        $meoProduits = $meoProduitRepository->findBy(['actif' => true]);
        $meoProduitsData = [];
        foreach ($meoProduits as $meo) {
            $meoProduitsData[$meo->getId()] = [
                'id' => $meo->getId(),
                'volume' => $meo->getVolumeProduit(),
                'uniteVolume' => $meo->getUniteVolume() ? $meo->getUniteVolume()->getNom() : null,
                'produit' => $meo->getProduit() ? [
                    'code' => $meo->getProduit()->getCode(),
                    'nom' => $meo->getProduit()->getNom(),
                    'couleur' => $meo->getProduit()->getCouleur()
                ] : null,
                'contenant' => $meo->getContenant() ? [
                    'id' => $meo->getContenant()->getId(),
                    'nom' => $meo->getContenant()->getNom(),
                    'volumeEau' => $meo->getContenant()->getVolumeEau(),
                    'uniteVolumeEau' => $meo->getContenant()->getUniteVolume() ? $meo->getContenant()->getUniteVolume()->getNom() : null
                ] : null,
                'moyenDosage' => $meo->getMoyenDosage() ? [
                    'id' => $meo->getMoyenDosage()->getId(),
                    'code' => $meo->getMoyenDosage()->getCode()
                ] : null,
                'tempsContact' => $meo->getTempsContact() ? [
                    'id' => $meo->getTempsContact()->getId(),
                    'temps' => $meo->getTempsContact()->getTempsContact()
                ] : null,
            ];
        }

        return $this->render('actions/new.html.twig', [
            'action' => $action,
            'form' => $form,
            'typesNecessaires' => $typesNecessaires,
            'meoProduitsData' => json_encode($meoProduitsData),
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

        $typesNecessaires = $typeNecessaireRepository->findAll();
        
        // Récupérer tous les MEO produits actifs avec leurs relations
        $meoProduits = $meoProduitRepository->findBy(['actif' => true]);
        $meoProduitsData = [];
        foreach ($meoProduits as $meo) {
            $meoProduitsData[$meo->getId()] = [
                'id' => $meo->getId(),
                'volume' => $meo->getVolumeProduit(),
                'uniteVolume' => $meo->getUniteVolume() ? $meo->getUniteVolume()->getNom() : null,
                'produit' => $meo->getProduit() ? [
                    'code' => $meo->getProduit()->getCode(),
                    'nom' => $meo->getProduit()->getNom(),
                    'couleur' => $meo->getProduit()->getCouleur()
                ] : null,
                'contenant' => $meo->getContenant() ? [
                    'id' => $meo->getContenant()->getId(),
                    'nom' => $meo->getContenant()->getNom(),
                    'volumeEau' => $meo->getContenant()->getVolumeEau(),
                    'uniteVolumeEau' => $meo->getContenant()->getUniteVolume() ? $meo->getContenant()->getUniteVolume()->getNom() : null
                ] : null,
                'moyenDosage' => $meo->getMoyenDosage() ? [
                    'id' => $meo->getMoyenDosage()->getId(),
                    'code' => $meo->getMoyenDosage()->getCode()
                ] : null,
                'tempsContact' => $meo->getTempsContact() ? [
                    'id' => $meo->getTempsContact()->getId(),
                    'temps' => $meo->getTempsContact()->getTempsContact()
                ] : null,
            ];
        }

        return $this->render('actions/edit.html.twig', [
            'action' => $action,
            'form' => $form,
            'typesNecessaires' => $typesNecessaires,
            'meoProduitsData' => json_encode($meoProduitsData),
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
}
