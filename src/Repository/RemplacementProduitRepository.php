<?php

namespace App\Repository;

use App\Entity\Produit;
use App\Entity\RemplacementProduit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RemplacementProduit>
 */
class RemplacementProduitRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RemplacementProduit::class);
    }

    public function findBrouillon(Produit $ancien): ?RemplacementProduit
    {
        return $this->findOneBy(['ancienProduit' => $ancien, 'statut' => RemplacementProduit::BROUILLON], ['id' => 'DESC']);
    }

    /** @return RemplacementProduit[] les plus récents d'abord */
    public function findHistorique(): array
    {
        return $this->findBy([], ['dateCreation' => 'DESC', 'id' => 'DESC']);
    }

    /** @return RemplacementProduit[] */
    public function findValides(): array
    {
        return $this->findBy(['statut' => RemplacementProduit::VALIDE], ['dateValidation' => 'DESC']);
    }
}
