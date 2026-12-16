<?php

namespace App\Repository;

use App\Entity\Redacteur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Redacteur>
 */
class RedacteurRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Redacteur::class);
    }

    /** @return Redacteur[] */
    public function findAllActif(): array
    {
        return $this->findBy(['actif' => true], ['initial' => 'ASC']);
    }

    /** @return Redacteur[] */
    public function findAllInactif(): array
    {
        return $this->findBy(['actif' => false], ['dateDesactivation' => 'DESC']);
    }

    //    /**
    //     * @return Redacteur[] Returns an array of Redacteur objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('r')
    //            ->andWhere('r.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('r.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Redacteur
    //    {
    //        return $this->createQueryBuilder('r')
    //            ->andWhere('r.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
