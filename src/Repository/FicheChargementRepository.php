<?php

namespace App\Repository;

use App\Entity\FicheChargement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FicheChargement>
 */
class FicheChargementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FicheChargement::class);
    }

    /**
     * Nombre de fiches « quantité à revoir » par contrat, là où on peut les revoir
     * (contrat, site et client actifs).
     *
     * @return array<int, int> id du contrat => nombre
     */
    public function compterARevoir(): array
    {
        $lignes = $this->createQueryBuilder('f')
            ->select('c.id AS contrat, COUNT(f.id) AS nb')
            ->join('f.contrat', 'c')
            ->join('c.sitesClient', 's')
            ->join('s.client', 'cl')
            ->where('f.aRevoir = true AND c.actif = true AND s.actif = true AND cl.actif = true')
            ->groupBy('c.id')
            ->getQuery()->getArrayResult();

        return array_map('intval', array_column($lignes, 'nb', 'contrat'));
    }
}
