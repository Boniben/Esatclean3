<?php

namespace App\Controller;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Retour à la liste d'origine après Désactiver / Réactiver depuis une ligne de liste.
 * Les boutons de ligne passent ?retour=<adresse de la liste> ; seules les adresses
 * internes au site (commençant par un seul « / ») sont acceptées.
 */
trait RetourListeTrait
{
    private function retourListe(Request $request): ?Response
    {
        $retour = self::retourValide($request->query->getString('retour'));

        return $retour ? new RedirectResponse($retour, Response::HTTP_SEE_OTHER) : null;
    }

    /**
     * Jeton CSRF de Désactiver / Réactiver. Le bouton Réactiver d'une ligne placée dans le
     * formulaire de réactivation groupée envoie le sien sous « _token_ligne », pour ne pas
     * se mélanger avec le « _token » de ce formulaire.
     */
    private function jetonBascule(Request $request): string
    {
        $payload = $request->getPayload();

        return $payload->getString('_token_ligne') ?: $payload->getString('_token');
    }

    public static function retourValide(?string $retour): ?string
    {
        if (!$retour || $retour[0] !== '/' || str_starts_with($retour, '//') || str_contains($retour, '\\')) {
            return null;
        }

        return $retour;
    }
}
