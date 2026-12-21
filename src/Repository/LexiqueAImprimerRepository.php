<?php

namespace App\Repository;

use App\Entity\LexiqueAImprimer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<LexiqueAImprimer>
 */
class LexiqueAImprimerRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LexiqueAImprimer::class);
    }

    /** @return array<string, int> famille => nombre de documents à imprimer */
    public function compterParFamille(): array
    {
        $lignes = $this->createQueryBuilder('l')
            ->select('l.famille AS famille, COUNT(l.id) AS nb')
            ->groupBy('l.famille')
            ->getQuery()->getArrayResult();

        return array_column(array_map(fn ($l) => [$l['famille'], (int) $l['nb']], $lignes), 1, 0);
    }

    /** @return array<int, LexiqueAImprimer> element_id => ligne, pour les fiches d'une famille */
    public function fichesDeLaFamille(string $famille): array
    {
        $par = [];
        foreach ($this->findBy(['famille' => $famille, 'document' => LexiqueAImprimer::FICHE]) as $l) {
            $par[$l->getElementId()] = $l;
        }

        return $par;
    }

    /** Document « sommaire » ou « historique » d'une famille, s'il est à imprimer. */
    public function documentDeLaFamille(string $famille, string $document): ?LexiqueAImprimer
    {
        return $this->findOneBy(['famille' => $famille, 'document' => $document, 'elementId' => 0]);
    }

    /** Marque comme imprimés des documents (fiches : liste d'ids d'éléments). */
    public function marquerImprime(string $famille, string $document, array $elementIds = [0]): void
    {
        $ids = array_values(array_unique(array_map('intval', $elementIds)));
        if (!$ids) {
            return;
        }
        $this->getEntityManager()->getConnection()->executeStatement(
            'DELETE FROM lexique_a_imprimer WHERE famille = ? AND document = ? AND element_id IN (?)',
            [$famille, $document, $ids],
            [\Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ArrayParameterType::INTEGER],
        );
    }
}
