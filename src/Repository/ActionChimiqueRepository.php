<?php

namespace App\Repository;

use App\Entity\ActionChimique;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ActionChimique>
 */
class ActionChimiqueRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ActionChimique::class);
    }

    /** @return ActionChimique[] */
    public function findAllActif(): array
    {
        return $this->findBy(['actif' => true], ['nom' => 'ASC']);
    }

    /** @return ActionChimique[] */
    public function findAllInactif(): array
    {
        return $this->findBy(['actif' => false], ['nom' => 'ASC']);
    }
}
