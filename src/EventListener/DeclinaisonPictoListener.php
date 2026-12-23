<?php

namespace App\EventListener;

use App\Entity\Declinaison;
use App\Entity\SousConsommable;
use App\Entity\SousProduit;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Un sous-consommable ou sous-produit supprimé (seul ou avec son article) emporte son fichier picto. */
#[AsEntityListener(event: Events::postRemove, entity: SousConsommable::class)]
#[AsEntityListener(event: Events::postRemove, entity: SousProduit::class)]
class DeclinaisonPictoListener
{
    public function __construct(#[Autowire('%kernel.project_dir%')] private readonly string $racine)
    {
    }

    public function postRemove(Declinaison $sous): void
    {
        $chemin = $this->racine.'/public/'.$sous::dossierPicto().'/'.$sous->getPicto();
        if ($sous->getPicto() && is_file($chemin)) {
            unlink($chemin);
        }
    }
}
