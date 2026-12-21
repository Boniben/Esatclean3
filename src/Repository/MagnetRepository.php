<?php

namespace App\Repository;

use App\Entity\Magnet;
use App\Entity\Necessaire;
use App\Entity\Produit;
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

    /** Modèles utilisables pour ce produit / ce nécessaire. @return Magnet[] */
    public function findPour(Produit|Necessaire $element): array
    {
        return array_values(array_filter($this->findBy([], ['nom' => 'ASC']), fn (Magnet $m) => $m->convientPour($element)));
    }
}
