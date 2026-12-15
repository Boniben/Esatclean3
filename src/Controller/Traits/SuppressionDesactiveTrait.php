<?php

namespace App\Controller\Traits;

use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Suppression définitive d'une donnée de référence (action, produit, type de zone…).
 *
 * Règles communes :
 *  - seule une donnée DÉSACTIVÉE peut être supprimée ;
 *  - une donnée encore utilisée (fiches, zones, supports, mises en œuvre…) n'est jamais supprimée ;
 *  - on revient toujours sur la page « éléments désactivés ».
 *
 * L'entité doit fournir isActif(), getNbUtilisations() et getLibelleUtilisations().
 */
trait SuppressionDesactiveTrait
{
    private function supprimerDesactive(
        Request $request,
        EntityManagerInterface $entityManager,
        object $element,
        string $routeInactif,
        string $nomElement,
    ): Response {
        $payload = $request->getPayload();
        $token = $payload->getString('_token_suppr') ?: $payload->getString('_token');

        if (!$this->isCsrfTokenValid('delete'.$element->getId(), $token)) {
            $this->addFlash('danger', 'Jeton de sécurité invalide, suppression annulée.');
        } elseif ($element->isActif()) {
            $this->addFlash('danger', sprintf('« %s » est actif : désactivez-le avant de le supprimer.', $nomElement));
        } elseif (($nb = $element->getNbUtilisations()) > 0) {
            $this->addFlash('danger', sprintf(
                'Impossible de supprimer « %s » : encore utilisé par %d %s.',
                $nomElement, $nb, $element->getLibelleUtilisations()
            ));
        } else {
            try {
                $entityManager->remove($element);
                $entityManager->flush();
                $this->addFlash('success', sprintf('« %s » a été supprimé définitivement.', $nomElement));
            } catch (ForeignKeyConstraintViolationException) {
                $this->addFlash('danger', sprintf('Impossible de supprimer « %s » : il est encore lié à d\'autres données.', $nomElement));
            }
        }

        return $this->redirectToRoute($routeInactif, [], Response::HTTP_SEE_OTHER);
    }
}
