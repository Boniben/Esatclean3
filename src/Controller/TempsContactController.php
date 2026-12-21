<?php

namespace App\Controller;

use App\Controller\Traits\ImageImportTrait;
use App\Entity\TempsContact;
use App\Form\TempsContactType;
use App\Repository\TempsContactRepository;
use App\Controller\Traits\SuppressionDesactiveTrait;
use App\Service\SuppressionReferentiel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/temps/contact')]
#[IsGranted('ROLE_MONITEUR')]
final class TempsContactController extends AbstractController
{
    use ImageImportTrait;

    use RetourListeTrait;
    use SuppressionDesactiveTrait;

    #[Route(name: 'app_temps_contact_index', methods: ['GET'])]
    public function index(TempsContactRepository $tempsContactRepository): Response
    {
        return $this->render('temps_contact/index.html.twig', [
            'temps_contacts' => $tempsContactRepository->findAllActif(),
        ]);
    }

    #[Route('/inactif', name: 'app_temps_contact_inactif', methods: ['GET'])]
    public function indexInactif(TempsContactRepository $repository): Response
    {
        return $this->render('temps_contact/index_inactif.html.twig', [
            'temps_contacts' => $repository->findAllInactif(),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/new', name: 'app_temps_contact_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $tempsContact = new TempsContact();
        $form = $this->createForm(TempsContactType::class, $tempsContact, [
            'picto_upload_mode' => true,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $uploadedPicto = $form->get('pictoFile')->getData();

            $entityManager->persist($tempsContact);
            $entityManager->flush();

            if ($uploadedPicto) {
                $targetDirectory = $this->getParameter('kernel.project_dir').'/public/PictoTempContactPNG';

                if (!is_dir($targetDirectory)) {
                    mkdir($targetDirectory, 0775, true);
                }

                $pictoFileName = $tempsContact->getId().'.png';
                $this->imageImport->enregistrer($uploadedPicto, $targetDirectory, $pictoFileName);

                $tempsContact->setPicto($pictoFileName);
                $entityManager->flush();
            }

            return $this->redirectToRoute('app_temps_contact_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('temps_contact/new.html.twig', [
            'temps_contact' => $tempsContact,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_temps_contact_show', methods: ['GET'])]
    public function show(TempsContact $tempsContact): Response
    {
        return $this->render('temps_contact/show.html.twig', [
            'temps_contact' => $tempsContact,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/edit', name: 'app_temps_contact_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, TempsContact $tempsContact, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(TempsContactType::class, $tempsContact, [
            'picto_upload_mode' => true,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $uploadedPicto = $form->get('pictoFile')->getData();

            if ($uploadedPicto) {
                $targetDirectory = $this->getParameter('kernel.project_dir').'/public/PictoTempContactPNG';

                if (!is_dir($targetDirectory)) {
                    mkdir($targetDirectory, 0775, true);
                }

                $pictoFileName = $tempsContact->getId().'.png';
                $targetPath = $targetDirectory.'/'.$pictoFileName;

                if (file_exists($targetPath)) {
                    unlink($targetPath);
                }

                $this->imageImport->enregistrer($uploadedPicto, $targetDirectory, $pictoFileName);
                $tempsContact->setPicto($pictoFileName);
            }

            $entityManager->flush();

            return $this->redirectToRoute('app_temps_contact_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('temps_contact/edit.html.twig', [
            'temps_contact' => $tempsContact,
            'form' => $form,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/toggle-actif', name: 'app_temps_contact_toggle_actif', methods: ['POST'])]
    public function toggleActif(Request $request, TempsContact $tempsContact, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('toggle_actif'.$tempsContact->getId(), $this->jetonBascule($request))) {
            $desactiver = $tempsContact->isActif();
            $now = new \DateTime();
            $tempsContact->setActif(!$desactiver);
            $tempsContact->setDateDesactivation($desactiver ? $now : null);
            if ($desactiver) {
                // Même cascade qu'un contenant : ses mises en œuvre puis leurs actions
                $nbMeo = 0;
                $nbAct = 0;
                foreach ($tempsContact->getMeoProduits() as $meo) {
                    if ($meo->isActif()) {
                        $meo->setActif(false);
                        $meo->setDateDesactivation($now);
                        $nbMeo++;
                    }
                    foreach ($meo->getActions() as $action) {
                        if ($action->isActif()) {
                            $action->setActif(false);
                            $action->setDateDesactivation($now);
                            $nbAct++;
                        }
                    }
                }
                $this->addFlash($nbAct ? 'warning' : 'success', sprintf(
                    'Temps de contact désactivé%s.',
                    $nbMeo ? sprintf(' (%d MEO produit(s) et %d action(s) liée(s) désactivé(e)s)', $nbMeo, $nbAct) : ''
                ));
            } else {
                $this->addFlash('success', 'Temps de contact réactivé.');
            }
            $entityManager->flush();
        }

        return $this->retourListe($request) ?? $this->redirectToRoute('app_temps_contact_show', ['id' => $tempsContact->getId()], Response::HTTP_SEE_OTHER);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_temps_contact_delete', methods: ['POST'])]
    public function delete(Request $request, TempsContact $tempsContact, EntityManagerInterface $entityManager, SuppressionReferentiel $suppression): Response
    {
        $nom = $tempsContact->getTempsContact().' min';

        return $this->supprimerDesactive($request, $entityManager, $tempsContact, 'app_temps_contact_inactif', $nom,
            fn ($e) => $suppression->detacher($e, $nom));
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/bulk/reactivate', name: 'app_temps_contact_bulk_reactivate', methods: ['POST'])]
    public function bulkReactivate(Request $request, TempsContactRepository $repository, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('bulk_reactivate_temps_contact', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');

            return $this->redirectToRoute('app_temps_contact_inactif');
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

        $this->addFlash($count ? 'success' : 'warning', $count ? sprintf('%d temps de contact réactivé(s).', $count) : 'Aucun élément sélectionné.');

        return $this->redirectToRoute('app_temps_contact_inactif');
    }
}
