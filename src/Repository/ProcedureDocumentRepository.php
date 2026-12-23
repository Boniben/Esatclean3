<?php

namespace App\Repository;

use App\Entity\ProcedureDocument;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ProcedureDocument>
 */
class ProcedureDocumentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProcedureDocument::class);
    }

    /** La version en cours d'une procédure dans un format (la dernière déposée), ou null. */
    public function enCours(string $niveau, string $format): ?ProcedureDocument
    {
        return $this->findOneBy(['niveau' => $niveau, 'format' => $format], ['dateDepot' => 'DESC', 'id' => 'DESC']);
    }

    /** @return ProcedureDocument[] tous les fichiers d'une procédure, du plus récent au plus ancien */
    public function historique(string $niveau): array
    {
        return $this->findBy(['niveau' => $niveau], ['dateDepot' => 'DESC', 'id' => 'DESC']);
    }
}
