<?php

namespace App\Controller;

use App\Controller\Traits\DeclinaisonsTrait;
use App\Controller\Traits\ImageImportTrait;
use App\Controller\Traits\ReactivationArticlesTrait;
use App\Controller\Traits\SuppressionDesactiveTrait;
use App\Service\ReactivationArticles;
use App\Service\SuppressionReferentiel;
use App\Entity\Produit;
use App\Form\ProduitType;
use App\Repository\LexiqueAImprimerRepository;
use App\Repository\ProduitRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/produit')]
#[IsGranted('ROLE_MONITEUR')]
final class ProduitController extends AbstractController
{
    use DeclinaisonsTrait;

    use ImageImportTrait;

    use ReactivationArticlesTrait;

    use RetourListeTrait;

    use SuppressionDesactiveTrait;

    #[Route(name: 'app_produit_index', methods: ['GET'])]
    public function index(ProduitRepository $produitRepository): Response
    {
        return $this->render('produit/index.html.twig', [
            'produits' => $produitRepository->findAllActif(),
        ]);
    }

    #[Route('/inactif', name: 'app_produit_inactif', methods: ['GET'])]
    public function indexInactif(ProduitRepository $produitRepository): Response
    {
        return $this->render('produit/index_inactif.html.twig', [
            'produits' => $produitRepository->findAllInactif(),
        ]);
    }

    /** Choix des sous-produits, MEO et actions à réactiver avec leurs produits. */
    #[IsGranted('ROLE_ADMIN')]
    #[Route('/reactiver', name: 'app_produit_reactiver', methods: ['GET', 'POST'])]
    public function reactiver(Request $request, ProduitRepository $produitRepository, EntityManagerInterface $entityManager, ReactivationArticles $reactivation): Response
    {
        return $this->choisirReactivation($request, $produitRepository, $entityManager, $reactivation, 'app_produit', 'sous-produits');
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/new', name: 'app_produit_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, ProduitRepository $produitRepository): Response
    {
        $produit = new Produit();
        $produit->setCode($produitRepository->getNextCode());
        $form = $this->createForm(ProduitType::class, $produit);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->gererPhoto($form, $produit, null);
            $this->enregistrerDeclinaisons($form->get('sousProduits'), $produit, $produitRepository);
            $entityManager->persist($produit);
            $entityManager->flush();

            // Dans la foulée : création de la première MEO produit, produit déjà choisi.
            $this->addFlash('success', sprintf('Produit « %s » créé. Ajoutez maintenant sa MEO produit.', $produit->getLibelle()));

            return $this->redirectToRoute('app_meo_produit_new', ['produit' => $produit->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('produit/new.html.twig', [
            'produit' => $produit,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_produit_show', methods: ['GET'])]
    public function show(Produit $produit): Response
    {
        return $this->render('produit/show.html.twig', [
            'produit' => $produit,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/edit', name: 'app_produit_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Produit $produit, EntityManagerInterface $entityManager, LexiqueAImprimerRepository $lexique, ProduitRepository $produitRepository): Response
    {
        $ancienCode = $produit->getCode();
        $dernierNumero = $this->dernierNumero($produit);
        $form = $this->createForm(ProduitType::class, $produit);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->gererPhoto($form, $produit, $ancienCode);
            $this->enregistrerDeclinaisons($form->get('sousProduits'), $produit, $produitRepository, $dernierNumero);
            $entityManager->flush();
            if ($form->get('photoFile')->getData()) {
                $lexique->signalerNouvelleImage($produit);
            }

            return $this->redirectToRoute('app_produit_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('produit/edit.html.twig', [
            'produit' => $produit,
            'dernier_numero' => $dernierNumero,
            'form' => $form,
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}', name: 'app_produit_delete', methods: ['POST'])]
    public function delete(Request $request, Produit $produit, EntityManagerInterface $entityManager, SuppressionReferentiel $suppression): Response
    {
        $nom = (string) $produit->getNom();

        return $this->supprimerDesactive($request, $entityManager, $produit, 'app_produit_inactif', $nom,
            fn ($e) => $suppression->detacher($e, $nom));
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/{id}/toggle-actif', name: 'app_produit_toggle_actif', methods: ['POST'])]
    public function toggleActif(Request $request, Produit $produit, EntityManagerInterface $entityManager, ReactivationArticles $reactivation): Response
    {
        if ($this->isCsrfTokenValid('toggle_actif'.$produit->getId(), $this->jetonBascule($request))) {
            $shouldDeactivate = $produit->isActif();
            if (!$shouldDeactivate && $reactivation->aChoisir($produit)) {
                return $this->versChoixReactivation($request, [$produit], 'app_produit');
            }

            $produit->setActif(!$shouldDeactivate);
            $now = new \DateTime();

            if ($shouldDeactivate) {
                $produit->setDateDesactivation($now);
                $this->annoncerDeclinaisonsDesactivees($produit->desactiverDeclinaisons($now), 'sous-produit(s)');
                $nbMeoDesactives    = 0;
                $nbActionsDesactivees = 0;

                foreach ($produit->getMeoProduits() as $meoProduit) {
                    if ($meoProduit->isActif()) {
                        $meoProduit->setActif(false);
                        $meoProduit->setDateDesactivation($now);
                        $nbMeoDesactives++;
                    }
                    // Cascade : désactiver toutes les actions qui utilisent ce MeoProduit
                    foreach ($meoProduit->getActions() as $action) {
                        if ($action->isActif()) {
                            $action->setActif(false);
                            $action->setDateDesactivation($now);
                            $entityManager->persist($action);
                            $nbActionsDesactivees++;
                        }
                    }
                }

                if ($nbActionsDesactivees > 0) {
                    $this->addFlash('warning', sprintf(
                        'Le produit a été désactivé. %d MEO produit(s) et %d action(s) liée(s) ont également été désactivé(e)s.',
                        $nbMeoDesactives,
                        $nbActionsDesactivees
                    ));
                } elseif ($nbMeoDesactives > 0) {
                    $this->addFlash('success', sprintf(
                        'Le produit a été désactivé (%d MEO produit(s) désactivé(s), aucune action liée).',
                        $nbMeoDesactives
                    ));
                } else {
                    $this->addFlash('success', 'Le produit a été désactivé.');
                }
            } else {
                $produit->setDateDesactivation(null);
                $this->addFlash('success', 'Le produit a été réactivé.');
                $this->rappelerRemplacement($produit);
            }

            $entityManager->flush();
        }

        return $this->retourListe($request) ?? $this->redirectToRoute('app_produit_show', ['id' => $produit->getId()], Response::HTTP_SEE_OTHER);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/bulk/reactivate', name: 'app_produit_bulk_reactivate', methods: ['POST'])]
    public function bulkReactivate(Request $request, ProduitRepository $produitRepository, EntityManagerInterface $entityManager, ReactivationArticles $reactivation): Response
    {
        if (!$this->isCsrfTokenValid('bulk_reactivate_produit', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton CSRF invalide.');
            return $this->redirectToRoute('app_produit_inactif');
        }

        $ids = $request->getPayload()->all('ids');
        $ids = array_filter(array_map('intval', is_array($ids) ? $ids : []));

        if (empty($ids)) {
            $this->addFlash('warning', 'Aucun produit sélectionné.');
            return $this->redirectToRoute('app_produit_inactif');
        }

        $produits = $produitRepository->findBy(['id' => $ids, 'actif' => false]);
        if (array_filter($produits, fn (Produit $p) => $reactivation->aChoisir($p))) {
            return $this->versChoixReactivation($request, $produits, 'app_produit');
        }

        $count = 0;
        foreach ($produits as $produit) {
            if (!$produit->isActif()) {
                $produit->setActif(true);
                $produit->setDateDesactivation(null);
                $count++;
            }
        }
        $entityManager->flush();

        $this->addFlash('success', sprintf('%d produit(s) réactivé(s).', $count));
        return $this->redirectToRoute('app_produit_inactif');
    }

    /**
     * Photo du produit, rangée comme les pictos : public/PhotoProduit/<code>.png (ou .jpg).
     * Nouveau fichier → remplace l'ancien ; case « Retirer la photo » → supprimée ;
     * code modifié sans nouveau fichier → la photo est renommée selon le nouveau code.
     */
    private function gererPhoto(FormInterface $form, Produit $produit, ?string $ancienCode): void
    {
        $dossier = $this->getParameter('kernel.project_dir').'/public/'.Produit::DOSSIER_PHOTO;
        if (!is_dir($dossier)) {
            mkdir($dossier, 0775, true);
        }
        $ancienne = $produit->getPhoto();
        $supprimer = function (?string $nom) use ($dossier): void {
            if ($nom && is_file($dossier.'/'.$nom)) {
                unlink($dossier.'/'.$nom);
            }
        };

        /** @var UploadedFile|null $fichier */
        $fichier = $form->get('photoFile')->getData();
        if ($fichier) {
            $ext = $this->imageImport->aDeLaTransparence($fichier) ? 'png' : 'jpg';
            $nom = Produit::nomFichierPhoto((string) $produit->getCode(), $ext);
            $supprimer($ancienne);
            $supprimer($nom);
            $this->imageImport->enregistrer($fichier, $dossier, $nom);
            $produit->setPhoto($nom);

            return;
        }

        if ($form->get('retirerPhoto')->getData()) {
            $supprimer($ancienne);
            $produit->setPhoto(null);

            return;
        }

        if ($ancienne && $ancienCode !== null && $ancienCode !== $produit->getCode()) {
            $ext = pathinfo($ancienne, PATHINFO_EXTENSION) ?: 'png';
            $nom = Produit::nomFichierPhoto((string) $produit->getCode(), $ext);
            if (is_file($dossier.'/'.$ancienne) && !is_file($dossier.'/'.$nom)) {
                rename($dossier.'/'.$ancienne, $dossier.'/'.$nom);
            }
            $produit->setPhoto($nom);
        }
    }
}
