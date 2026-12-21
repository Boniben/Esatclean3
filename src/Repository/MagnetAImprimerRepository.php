<?php

namespace App\Repository;

use App\Entity\MagnetAImprimer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MagnetAImprimer>
 */
class MagnetAImprimerRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MagnetAImprimer::class);
    }

    /** @return MagnetAImprimer[] du plus récent au plus ancien */
    public function findTous(): array
    {
        return $this->findBy([], ['dateSignalement' => 'DESC', 'id' => 'DESC']);
    }

    /** Retire les lignes de ces clés (« produit:12 »…), une fois leurs magnets imprimés. */
    public function retirerCles(array $cles): int
    {
        $n = 0;
        foreach ($cles as $cle) {
            if (!preg_match('/^([a-z_]+):(\d+)$/', (string) $cle, $m)) {
                continue;
            }
            $n += $this->createQueryBuilder('m')->delete()
                ->where('m.cible = :c AND m.elementId = :id')
                ->setParameter('c', $m[1])->setParameter('id', (int) $m[2])
                ->getQuery()->execute();
        }

        return $n;
    }
}
