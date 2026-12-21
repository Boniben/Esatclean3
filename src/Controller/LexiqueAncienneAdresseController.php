<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Ancienne adresse du lexique (/admin/lexique/…, avant son ouverture aux moniteurs et
 * visiteurs) : redirige vers /lexique/… pour les onglets et favoris restés dessus.
 */
final class LexiqueAncienneAdresseController extends AbstractController
{
    #[Route('/admin/lexique/{chemin}', name: 'app_lexique_ancienne_adresse', requirements: ['chemin' => '.*'], defaults: ['chemin' => ''], methods: ['GET'])]
    public function __invoke(string $chemin, Request $request): Response
    {
        // « fiches/imprimer » s'appelle maintenant « fiches/voir ».
        $chemin = preg_replace('#/fiches/imprimer$#', '/fiches/voir', trim($chemin, '/'));
        $url = $this->generateUrl('app_lexique_index').($chemin !== '' ? '/'.$chemin : '');
        if ($request->getQueryString()) {
            $url .= '?'.$request->getQueryString();
        }

        return $this->redirect($url, Response::HTTP_MOVED_PERMANENTLY);
    }
}
