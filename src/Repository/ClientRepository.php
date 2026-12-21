<?php

namespace App\Repository;

use App\Entity\Client;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class ClientRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Client::class);
    }

    /** @return Client[] */
    public function findAllActif(): array
    {
        return $this->findBy(['actif' => true], ['nom' => 'ASC']);
    }

    /** @return Client[] clients désactivés, les plus anciens d'abord */
    public function findAllInactif(): array
    {
        return $this->findBy(['actif' => false], ['dateDesactivation' => 'ASC', 'nom' => 'ASC']);
    }
}
