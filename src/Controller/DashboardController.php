<?php

namespace App\Controller;

use App\Repository\ContratRepository;
use App\Repository\InterventionRepository;
use App\Repository\TypeNecessaireRepository;
use App\Service\Lexique;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;


final class DashboardController extends AbstractController
{
    #[Route('/', name: 'app_dashboard', methods: ['GET'])]
    public function index(InterventionRepository $interventionRepository, ContratRepository $contratRepository, TypeNecessaireRepository $typeNecessaireRepository, Lexique $lexique): Response
    {
        if($this->isGranted('ROLE_ADMIN')) {
            $etats = array_count_values(array_map(fn($i) => $i->getEtatVoyant(), $interventionRepository->findAll()));
            return $this->render('dashboard/admin_index.html.twig', [
                'nbFichesACorriger' => $etats['rouge'] ?? 0,
                'nbFichesAVerifier' => $etats['orange'] ?? 0,
                'nbSommairesAReimprimer' => $contratRepository->count(['actif' => true, 'sommaireAReimprimer' => true]),
                // Un bouton par type de nécessaire (Matériel, Réutilisable, Tâche…) dans la carte Nécessaires.
                'typesNecessaire' => $typeNecessaireRepository->findBy([], ['id' => 'ASC']),
                // Carte Lexique : un bouton par famille, en rouge s'il y a des documents à imprimer.
                'lexique' => $lexique->familles(),
            ]);
        }
        return $this->render('dashboard/index.html.twig');
    }
}
