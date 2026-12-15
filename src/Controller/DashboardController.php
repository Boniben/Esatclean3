<?php

namespace App\Controller;

use App\Repository\InterventionRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;


final class DashboardController extends AbstractController
{
    #[Route('/', name: 'app_dashboard', methods: ['GET'])]
    public function index(InterventionRepository $interventionRepository): Response
    {
        if($this->isGranted('ROLE_ADMIN')) {
            $nbACorriger = count(array_filter(
                $interventionRepository->findAll(),
                fn($i) => !$i->isContratDesactive() && $i->getIncoherences() !== []
            ));
            return $this->render('dashboard/admin_index.html.twig', [
                'nbFichesACorriger' => $nbACorriger,
            ]);
        }
        return $this->render('dashboard/index.html.twig');
    }
}
