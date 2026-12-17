<?php

namespace App\Repository;

use App\Entity\SommaireRubrique;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<SommaireRubrique> */
class SommaireRubriqueRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SommaireRubrique::class);
    }

    /** @return SommaireRubrique[] dans l'ordre du sommaire */
    public function findOrdonnees(): array
    {
        return $this->findBy([], ['position' => 'ASC', 'id' => 'ASC']);
    }
}
