<?php

namespace App\EventListener;

use App\Service\SuiviChargement;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Après une page qui a modifié la base, passe en « Quantité à revoir » les fiches des besoins
 * au chargement concernées. La vérification attend la fin de la page : une fiche d'intervention
 * s'enregistre en plusieurs fois (horaires, puis supports et actions), un contrôle à chaque
 * étape verrait des changements qui n'en sont pas.
 */
#[AsDoctrineListener(event: Events::postFlush)]
#[AsEventListener]
class ChargementARevoirListener
{
    private bool $baseModifiee = false;

    public function __construct(
        private readonly SuiviChargement $suivi,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        $this->baseModifiee = true;
    }

    public function __invoke(ResponseEvent $event): void
    {
        if (!$this->baseModifiee || !$event->isMainRequest() || $event->getRequest()->isMethodSafe() || !$this->em->isOpen()) {
            return;
        }
        $this->baseModifiee = false;
        // On relit la base : les listes en mémoire datent d'avant l'enregistrement.
        $this->em->clear();
        $this->suivi->verifierTout();
    }
}
