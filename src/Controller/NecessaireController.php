<?php

namespace App\Controller;

use App\Controller\Traits\SuppressionDesactiveTrait;
use App\Service\SuppressionReferentiel;
use App\Entity\Necessaire;
use App\Form\NecessaireType;
use App\Repository\NecessaireRepository;
use App\Repository\TypeNecessaireRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/necessaire')]
#[IsGranted('ROLE_MONITEUR')]
final class NecessaireController extends AbstractController
{
    use RetourListeTrait;

    use SuppressionDesactiveTrait;

    /**
     * Sans paramètre : choix du type (avec le nombre de nécessaires actifs de chacun).
     * ?type=ID : les nécessaires actifs de ce type ; ?type=aucun : ceux sans type.
     */
    #[Route(name: 'app_necessaire_index', methods: ['GET'])]
    public function index(Request $request, NecessaireRepository $necessaireRepository, TypeNecessaireRepository $typeRepository): Response
    {
        $actifs = $necessaireRepository->findAllActif();
        $types = $typeRepository->findBy([], ['nom' => 'ASC']);

        $compte = ['aucun' => 0];
        foreach ($actifs as $n) {
            $cle = $n->getTypeNecessaire()?->getId() ?? 'aucun';
            $compte[$cle] = ($compte[$cle] ?? 0) + 1;
        }

        $choix = $request->query->getString('type');
        $type = null;
        $necessaires = [];
        if ($choix !== '') {
            $type = $choix === 'aucun' ? null : $typeRepository->find((int) $choix);
            if ($choix !== 'aucun' && !$type) {
                return $this->redirectToRoute('app_necessaire_index');
            }
            $necessaires = array_values(array_filter($actifs, fn ($n) => $n->getTypeNecessaire() === $type));
            usort($necessaires, fn ($a, $b) => strcasecmp((string) $a->getNom(), (string) $b->getNom()));
        }

        return $this->render('necessaire/index.html.twig', [
            'types'       => $types,
            'compte'      => $compte,
            'choix'       => $choix,
            'type'        => $type,
            'necessaires' => $necessaires,
        ]);
    }

    #[Route('/inactif', name: 'app_necessaire_inactif', methods: ['GET'])]
    public function indexInactif(NecessaireRepository $necessaireRepository): Response
    {
        return $this->render('necessaire/index_inactif.html.twig', [
            'necessaires' => $necessaireRepository->findAllInactif(),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/new', name: 'app_necessaire_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $necessaire = new Necessaire();
        $form = $this->createForm(NecessaireType::class, $necessaire);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($necessaire);
            $entityManager->flush();
            $this->enregistrerPicto($form->get('pictoFile')->getData(), $necessaire, null);

            return $this->redirectToRoute('app_necessaire_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('necessaire/new.html.twig', [
            'necessaire' => $necessaire,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_necessaire_show', methods: ['GET'])]
    public function show(Necessaire $necessaire): Response
    {
        return $this->render('necessaire/show.html.twig', [
            'necessaire' => $necessaire,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/edit', name: 'app_necessaire_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Necessaire $necessaire, EntityManagerInterface $entityManager): Response
    {
        $ancienPicto = $necessaire->getPictoFichier();
        $form = $this->createForm(NecessaireType::class, $necessaire);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();
            $this->enregistrerPicto($form->get('pictoFile')->getData(), $necessaire, $ancienPicto);

            return $this->redirectToRoute('app_necessaire_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('necessaire/edit.html.twig', [
            'necessaire' => $necessaire,
            'form' => $form,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_necessaire_delete', methods: ['POST'])]
    public function delete(Request $request, Necessaire $necessaire, EntityManagerInterface $entityManager, SuppressionReferentiel $suppression): Response
    {
        $nom = (string) $necessaire->getNom();

        return $this->supprimerDesactive($request, $entityManager, $necessaire, 'app_necessaire_inactif', $nom,
            fn ($e) => $suppression->detacher($e, $nom));
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/toggle-actif', name: 'app_necessaire_toggle_actif', methods: ['POST'])]
    public function toggleActif(Request $request, Necessaire $necessaire, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('toggle_actif'.$necessaire->getId(), $this->jetonBascule($request))) {
            $necessaire->setActif(!$necessaire->isActif());
            $now = new \DateTime();

            if (!$necessaire->isActif()) {
            $necessaire->setDateDesactivation($now);
            $actionsLiees = $necessaire->getActions(); // Récupère directement les actions via la relation
            $nbActionsDesactivees = 0;

            foreach ($actionsLiees as $action) {
                if ($action->isActif()) {
                    $action->setActif(false);
                    $action->setDateDesactivation($now);
                    $entityManager->persist($action);
                    $nbActionsDesactivees++;
                }
            }

            if ($nbActionsDesactivees > 0) {
                $this->addFlash('warning', sprintf(
                    'Le nécessaire a été désactivé. %d action(s) lié(es) ont également été désactivée(s).',
                    $nbActionsDesactivees
                ));
            } else {
                $this->addFlash('success', 'Le nécessaire a été désactivé (aucune action liée).');
            }
        } else {
            $necessaire->setDateDesactivation(null);
            $this->addFlash('success', 'Le nécessaire a été réactivé.');
        }

            $entityManager->flush();
        }

        return $this->retourListe($request) ?? $this->redirectToRoute('app_necessaire_show', ['id' => $necessaire->getId()], Response::HTTP_SEE_OTHER);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/bulk/reactivate', name: 'app_necessaire_bulk_reactivate', methods: ['POST'])]
    public function bulkReactivate(Request $request, NecessaireRepository $necessaireRepository, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid('bulk_reactivate_necessaire', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');
            return $this->redirectToRoute('app_necessaire_inactif');
        }

        $ids = $request->getPayload()->all('ids');
        $ids = array_filter(array_map('intval', is_array($ids) ? $ids : []));

        if (empty($ids)) {
            $this->addFlash('warning', 'Aucun nécessaire sélectionné.');
            return $this->redirectToRoute('app_necessaire_inactif');
        }

        $count = 0;
        foreach ($necessaireRepository->findBy(['id' => $ids]) as $necessaire) {
            if (!$necessaire->isActif()) {
                $necessaire->setActif(true);
                $necessaire->setDateDesactivation(null);
                $count++;
            }
        }
        $entityManager->flush();

        $this->addFlash('success', sprintf('%d nécessaire(s) réactivé(s).', $count));
        return $this->redirectToRoute('app_necessaire_inactif');
    }

    /**
     * Range le picto dans public/PictoNecessairePNG sous le nom attendu par le reste
     * de l'application (CODE.png, ou _CODE.png pour un consommable).
     * Si le code ou le type change sans nouveau fichier, l'ancien picto est renommé.
     */
    private function enregistrerPicto(?UploadedFile $fichier, Necessaire $necessaire, ?string $ancienNom): void
    {
        $dossier = $this->getParameter('kernel.project_dir') . '/public/PictoNecessairePNG';
        $nom = $necessaire->getPictoFichier();
        if (!$nom) {
            return;
        }
        if (!is_dir($dossier)) {
            mkdir($dossier, 0775, true);
        }

        if ($fichier) {
            if (is_file($dossier . '/' . $nom)) {
                unlink($dossier . '/' . $nom);
            }
            $fichier->move($dossier, $nom);
            return;
        }

        if ($ancienNom && $ancienNom !== $nom && is_file($dossier . '/' . $ancienNom) && !is_file($dossier . '/' . $nom)) {
            rename($dossier . '/' . $ancienNom, $dossier . '/' . $nom);
        }
    }
}
