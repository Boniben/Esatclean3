<?php

namespace App\Controller;

use App\Controller\Traits\ImageImportTrait;
use App\Controller\Traits\SuppressionDesactiveTrait;
use App\Entity\Temperature;
use App\Form\TemperatureType;
use App\Repository\TemperatureRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Températures des produits : gérées par l'admin, consultables par le moniteur. */
#[Route('/temperature')]
#[IsGranted('ROLE_MONITEUR')]
final class TemperatureController extends AbstractController
{
    use ImageImportTrait;

    use RetourListeTrait;

    use SuppressionDesactiveTrait;

    private const DOSSIER = 'PictoTemperaturePNG';

    #[Route(name: 'app_temperature_index', methods: ['GET'])]
    public function index(TemperatureRepository $repository): Response
    {
        return $this->render('temperature/index.html.twig', [
            'elements' => $repository->findAllActif(),
        ]);
    }

    #[Route('/inactif', name: 'app_temperature_inactif', methods: ['GET'])]
    public function indexInactif(TemperatureRepository $repository): Response
    {
        return $this->render('temperature/index_inactif.html.twig', [
            'elements' => $repository->findAllInactif(),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/new', name: 'app_temperature_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $element = new Temperature();
        $form = $this->createForm(TemperatureType::class, $element);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($element);
            $entityManager->flush();
            $this->enregistrerPicto($form->get('pictoFile')->getData(), $element);
            $entityManager->flush();

            return $this->redirectToRoute('app_temperature_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('temperature/new.html.twig', [
            'element' => $element,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_temperature_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(Temperature $element): Response
    {
        return $this->render('temperature/show.html.twig', [
            'element' => $element,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/edit', name: 'app_temperature_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Temperature $element, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(TemperatureType::class, $element);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->enregistrerPicto($form->get('pictoFile')->getData(), $element);
            $entityManager->flush();

            return $this->redirectToRoute('app_temperature_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('temperature/edit.html.twig', [
            'element' => $element,
            'form' => $form,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/toggle-actif', name: 'app_temperature_toggle_actif', methods: ['POST'])]
    public function toggleActif(Request $request, Temperature $element, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('toggle_actif'.$element->getId(), $this->jetonBascule($request))) {
            $element->setActif(!$element->isActif());
            $element->setDateDesactivation($element->isActif() ? null : new \DateTime());
            $entityManager->flush();
            $this->addFlash('success', 'Le statut a été mis à jour.');
        }

        return $this->retourListe($request) ?? $this->redirectToRoute('app_temperature_show', ['id' => $element->getId()], Response::HTTP_SEE_OTHER);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_temperature_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, Temperature $element, EntityManagerInterface $entityManager): Response
    {
        // Encore liée à des produits : elle en est simplement retirée.
        return $this->supprimerDesactive($request, $entityManager, $element, 'app_temperature_inactif', (string) $element->getNom(),
            function (Temperature $e) {
                foreach ($e->getProduits()->toArray() as $produit) {
                    $produit->removeTemperature($e);
                }

                return 0;
            });
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/bulk/reactivate', name: 'app_temperature_bulk_reactivate', methods: ['POST'])]
    public function bulkReactivate(Request $request, TemperatureRepository $repository, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('bulk_reactivate_temperature', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');

            return $this->redirectToRoute('app_temperature_inactif');
        }

        $ids = $request->getPayload()->all('ids');
        $ids = array_filter(array_map('intval', is_array($ids) ? $ids : []));
        if (empty($ids)) {
            $this->addFlash('warning', 'Aucune température sélectionnée.');

            return $this->redirectToRoute('app_temperature_inactif');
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

        $this->addFlash('success', sprintf('%d température(s) réactivée(s).', $count));

        return $this->redirectToRoute('app_temperature_inactif');
    }

    /** Range le picto sous {id}.png, comme pour les vigilances. */
    private function enregistrerPicto(?UploadedFile $fichier, Temperature $element): void
    {
        if (!$fichier) {
            return;
        }
        $dossier = $this->getParameter('kernel.project_dir').'/public/'.self::DOSSIER;
        if (!is_dir($dossier)) {
            mkdir($dossier, 0775, true);
        }
        $nom = $element->getId().'.png';
        if (is_file($dossier.'/'.$nom)) {
            unlink($dossier.'/'.$nom);
        }
        $this->imageImport->enregistrer($fichier, $dossier, $nom);
        $element->setPicto($nom);
    }
}
