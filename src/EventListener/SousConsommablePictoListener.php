<?php

namespace App\EventListener;

use App\Entity\SousConsommable;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Un sous-consommable supprimé (seul ou avec son consommable) emporte son fichier picto. */
#[AsEntityListener(event: Events::postRemove, entity: SousConsommable::class)]
class SousConsommablePictoListener
{
    public function __construct(#[Autowire('%kernel.project_dir%')] private readonly string $racine)
    {
    }

    public function postRemove(SousConsommable $sous): void
    {
        $chemin = $this->racine.'/public/'.SousConsommable::DOSSIER_PICTO.'/'.$sous->getPicto();
        if ($sous->getPicto() && is_file($chemin)) {
            unlink($chemin);
        }
    }
}
