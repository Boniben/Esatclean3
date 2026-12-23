<?php

namespace App\EventListener;

use App\Entity\ContratDocument;
use App\Service\ContratStockage;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Events;

/**
 * Efface le fichier d'un document de contrat supprimé, y compris quand il part avec son
 * contrat, son site ou son client. On attend la fin de l'enregistrement : si la base
 * refuse la suppression, le fichier reste.
 */
#[AsDoctrineListener(event: Events::postRemove)]
#[AsDoctrineListener(event: Events::postFlush)]
class ContratDocumentSupprimeListener
{
    /** @var ContratDocument[] */
    private array $supprimes = [];

    public function __construct(private ContratStockage $stockage)
    {
    }

    public function postRemove(PostRemoveEventArgs $args): void
    {
        if ($args->getObject() instanceof ContratDocument) {
            $this->supprimes[] = $args->getObject();
        }
    }

    public function postFlush(): void
    {
        $supprimes = $this->supprimes;
        $this->supprimes = [];
        array_map($this->stockage->supprimer(...), $supprimes);
    }
}
