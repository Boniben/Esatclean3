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
 *  - une donnée encore utilisée n'est supprimée que si le contrôleur fournit $detacher,
 *    qui la retire proprement des données qui l'utilisent (sinon la suppression est refusée) ;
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
        ?callable $detacher = null,
    ): Response {
        $payload = $request->getPayload();
        $token = $payload->getString('_token_suppr') ?: $payload->getString('_token');

        if (!$this->isCsrfTokenValid('delete'.$element->getId(), $token)) {
            $this->addFlash('danger', 'Jeton de sécurité invalide, suppression annulée.');
        } elseif ($element->isActif()) {
            $this->addFlash('danger', sprintf('« %s » est actif : désactivez-le avant de le supprimer.', $nomElement));
        } elseif (($nb = $element->getNbUtilisations()) > 0 && $detacher === null) {
            $this->addFlash('danger', sprintf(
                'Impossible de supprimer « %s » : encore utilisé par %d %s.',
                $nomElement, $nb, $element->getLibelleUtilisations()
            ));
        } else {
            try {
                $nbDetaches = $detacher ? $detacher($element) : 0;
                $entityManager->remove($element);
                $entityManager->flush();
                $this->addFlash('success', sprintf('« %s » a été supprimé définitivement.', $nomElement)
                    . ($nbDetaches > 0 ? sprintf(' %d fiche(s) d\'intervention modifiée(s) : elles passent au rouge.', $nbDetaches) : ''));
            } catch (ForeignKeyConstraintViolationException) {
                $this->addFlash('danger', sprintf('Impossible de supprimer « %s » : il est encore lié à d\'autres données.', $nomElement));
            }
        }

        return $this->redirectToRoute($routeInactif, [], Response::HTTP_SEE_OTHER);
    }
}
