<?php

namespace App\Controller;

use App\Repository\ContratRepository;
use App\Repository\InterventionRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;


final class DashboardController extends AbstractController
{
    #[Route('/', name: 'app_dashboard', methods: ['GET'])]
    public function index(InterventionRepository $interventionRepository, ContratRepository $contratRepository): Response
    {
        if($this->isGranted('ROLE_ADMIN')) {
            $etats = array_count_values(array_map(fn($i) => $i->getEtatVoyant(), $interventionRepository->findAll()));
            return $this->render('dashboard/admin_index.html.twig', [
                'nbFichesACorriger' => $etats['rouge'] ?? 0,
                'nbFichesAVerifier' => $etats['orange'] ?? 0,
                'nbSommairesAReimprimer' => $contratRepository->count(['actif' => true, 'sommaireAReimprimer' => true]),
            ]);
        }
        return $this->render('dashboard/index.html.twig');
    }
}
