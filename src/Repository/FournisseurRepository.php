<?php

namespace App\Repository;

use App\Entity\Fournisseur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Fournisseur>
 */
class FournisseurRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Fournisseur::class);
    }

    /** @return Fournisseur[] */
    public function findAllActif(): array
    {
        return $this->findBy(['actif' => true], ['nom' => 'ASC']);
    }

    /** @return Fournisseur[] */
    public function findAllInactif(): array
    {
        return $this->findBy(['actif' => false], ['nom' => 'ASC']);
    }
}
