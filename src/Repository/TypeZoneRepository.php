<?php

namespace App\Repository;

use App\Entity\TypeZone;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class TypeZoneRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TypeZone::class);
    }

    /** @return TypeZone[] */
    public function findAllActif(): array
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.actif = :actif')
            ->setParameter('actif', true)
            ->orderBy('t.nom', 'ASC')
            ->getQuery()->getResult();
    }

    /** @return TypeZone[] */
    public function findAllInactif(): array
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.actif = :actif')
            ->setParameter('actif', false)
            ->orderBy('t.dateDesactivation', 'DESC')
            ->addOrderBy('t.id', 'DESC')
            ->getQuery()->getResult();
    }

    public function searchByNomOrDescription(string $query): array
    {
        $conn = $this->getEntityManager()->getConnection();
        $sql = 'SELECT * FROM type_zone WHERE actif = 1 AND (nom LIKE :q OR description LIKE :q) ORDER BY nom ASC';
        $result = $conn->executeQuery($sql, ['q' => '%' . $query . '%']);
        return $result->fetchAllAssociative();
    }
}
