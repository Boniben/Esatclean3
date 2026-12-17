<?php

namespace App\Repository;

use App\Entity\SurfaceApplication;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SurfaceApplication>
 */
class SurfaceApplicationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SurfaceApplication::class);
    }

    /** @return SurfaceApplication[] */
    public function findAllActif(): array
    {
        return $this->findBy(['actif' => true], ['nom' => 'ASC']);
    }

    /** @return SurfaceApplication[] */
    public function findAllInactif(): array
    {
        return $this->findBy(['actif' => false], ['nom' => 'ASC']);
    }
}
