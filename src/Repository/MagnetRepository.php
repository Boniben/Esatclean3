<?php

namespace App\Repository;

use App\Entity\Client;
use App\Entity\Magnet;
use App\Entity\MeoProduit;
use App\Entity\Necessaire;
use App\Entity\Produit;
use App\Entity\SousConsommable;
use App\Entity\Temperature;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Magnet>
 */
class MagnetRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Magnet::class);
    }

    /** @return Magnet[] */
    public function findAllTries(): array
    {
        return $this->findBy([], ['cible' => 'DESC', 'nom' => 'ASC']);
    }

    /** Modèles utilisables pour ce produit / ce nécessaire / ce client. @return Magnet[] */
    public function findPour(Produit|Necessaire|SousConsommable|Client|MeoProduit|Temperature $element): array
    {
        return array_values(array_filter($this->findBy([], ['nom' => 'ASC']), fn (Magnet $m) => $m->convientPour($element)));
    }
}
