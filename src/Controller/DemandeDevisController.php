<?php

namespace App\Controller;

use App\Entity\Fournisseur;
use App\Form\ModeleDevisType;
use App\Repository\FournisseurRepository;
use App\Repository\ModeleDevisRepository;
use App\Service\DemandeDevis;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Demandes de devis aux fournisseurs, ouvertes à tous (visiteurs compris). Rien n'est enregistré :
 * on télécharge le PDF ou on l'imprime. Le modèle (coordonnées de l'ESAT) est réservé à l'admin.
 */
final class DemandeDevisController extends AbstractController
{
    public function __construct(private readonly DemandeDevis $devis)
    {
    }

    #[Route('/demande-devis', name: 'app_demande_devis', methods: ['GET'])]
    public function index(FournisseurRepository $fournisseurs): Response
    {
        return $this->render('demande_devis/index.html.twig', [
            'lignes' => array_map(fn (Fournisseur $f) => [
                'fournisseur' => $f,
                'produits' => $this->devis->compter($f, 'produits'),
                'consommables' => $this->devis->compter($f, 'consommables'),
            ], $fournisseurs->findAllActif()),
        ]);
    }

    #[Route('/demande-devis/{id}/{type}', name: 'app_demande_devis_saisie', methods: ['GET'], requirements: ['id' => '\d+', 'type' => 'produits|consommables'])]
    public function saisie(Fournisseur $fournisseur, string $type, ModeleDevisRepository $modeles): Response
    {
        $this->refuserInactif($fournisseur);

        return $this->render('demande_devis/saisie.html.twig', [
            'fournisseur' => $fournisseur,
            'type' => $type,
            'sections' => $this->devis->sections($fournisseur, $type),
            'modele' => $modeles->courant(),
            'colis_max' => DemandeDevis::COLIS_MAX,
        ]);
    }

    #[Route('/demande-devis/{id}/{type}/pdf', name: 'app_demande_devis_pdf', methods: ['POST'], requirements: ['id' => '\d+', 'type' => 'produits|consommables'])]
    public function pdf(Request $request, Fournisseur $fournisseur, string $type): Response
    {
        $this->refuserInactif($fournisseur);
        $envoi = $request->getPayload();
        $pdf = $this->devis->pdf($fournisseur, $type, $envoi->all('q'), $envoi->getBoolean('seulement'));

        return new Response($pdf, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $this->devis->nomFichier($fournisseur, $type)),
        ]);
    }

    #[IsGranted('ROLE_ADMIN')]
    #[Route('/admin/demande-devis/modele', name: 'app_demande_devis_modele', methods: ['GET', 'POST'])]
    public function modele(Request $request, ModeleDevisRepository $modeles, EntityManagerInterface $entityManager): Response
    {
        $modele = $modeles->courant();
        $form = $this->createForm(ModeleDevisType::class, $modele);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($modele);
            $entityManager->flush();
            $this->addFlash('success', 'Le modèle est enregistré : il sert à toutes les demandes de devis.');

            return $this->redirectToRoute('app_demande_devis', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('demande_devis/modele.html.twig', ['form' => $form]);
    }

    private function refuserInactif(Fournisseur $fournisseur): void
    {
        if (!$fournisseur->isActif()) {
            throw $this->createNotFoundException('Ce fournisseur est désactivé.');
        }
    }
}
