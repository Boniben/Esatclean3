<?php

namespace App\Repository;

use App\Entity\Temperature;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Temperature>
 */
class TemperatureRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Temperature::class);
    }

    /** @return Temperature[] */
    public function findAllActif(): array
    {
        return $this->findBy(['actif' => true], ['id' => 'ASC']);
    }

    /** @return Temperature[] */
    public function findAllInactif(): array
    {
        return $this->findBy(['actif' => false], ['id' => 'ASC']);
    }
}
