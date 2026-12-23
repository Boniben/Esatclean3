<?php

namespace App\Repository;

use App\Entity\ModeleDevis;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ModeleDevis>
 */
class ModeleDevisRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ModeleDevis::class);
    }

    /** Le modèle enregistré, ou un modèle vide tant que l'admin ne l'a pas rempli. */
    public function courant(): ModeleDevis
    {
        return $this->findOneBy([], ['id' => 'ASC']) ?? new ModeleDevis();
    }
}
