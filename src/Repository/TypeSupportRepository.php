<?php

namespace App\Repository;

use App\Entity\TypeSupport;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class TypeSupportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TypeSupport::class);
    }

    /** @return TypeSupport[] */
    public function findAllActif(): array
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.actif = :actif')
            ->setParameter('actif', true)
            ->orderBy('t.nom', 'ASC')
            ->getQuery()->getResult();
    }

    /** @return TypeSupport[] */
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
        $sql = 'SELECT * FROM type_support WHERE actif = 1 AND (nom LIKE :q OR description LIKE :q) ORDER BY nom ASC';
        $result = $conn->executeQuery($sql, ['q' => '%' . $query . '%']);
        return $result->fetchAllAssociative();
    }
}
