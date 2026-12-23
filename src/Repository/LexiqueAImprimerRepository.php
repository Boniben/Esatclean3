<?php

namespace App\Repository;

use App\Entity\LexiqueAImprimer;
use App\Entity\Declinaison;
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

    /** @return array<int|string, LexiqueAImprimer> id (« s12 » pour une déclinaison) => ligne, pour les fiches d'une famille */
    public function fichesDeLaFamille(string $famille): array
    {
        $par = [];
        foreach ($this->findBy(['famille' => $famille, 'document' => LexiqueAImprimer::FICHE]) as $l) {
            $par[$l->getElementId()] = $l;
        }
        foreach ($this->findBy(['famille' => $famille, 'document' => LexiqueAImprimer::FICHE_SOUS]) as $l) {
            $par['s'.$l->getElementId()] = $l;
        }

        return $par;
    }

    /** Document « sommaire » ou « historique » d'une famille, s'il est à imprimer. */
    public function documentDeLaFamille(string $famille, string $document): ?LexiqueAImprimer
    {
        return $this->findOneBy(['famille' => $famille, 'document' => $document, 'elementId' => 0]);
    }

    /** Marque comme imprimés des documents (fiches : liste d'ids d'éléments, « s12 » pour une déclinaison). */
    public function marquerImprime(string $famille, string $document, array $elementIds = [0]): void
    {
        if ($document === LexiqueAImprimer::FICHE) {
            $sous = array_filter($elementIds, fn ($id) => str_starts_with((string) $id, 's'));
            $elementIds = array_diff($elementIds, $sous);
            $this->marquerImprime($famille, LexiqueAImprimer::FICHE_SOUS, array_map(fn ($id) => substr((string) $id, 1), $sous));
        }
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

    /**
     * Nouvelle image (picto d'un nécessaire, photo d'un produit) : le fichier change sans que
     * l'entité change, le listener ne le voit pas. Allume la fiche et le sommaire de la famille.
     */
    public function signalerNouvelleImage(object $element): void
    {
        $famille = \App\Service\Lexique::familleDe($element);
        if (!$famille || !$element->getId() || $element->isActif() === false) {
            return;
        }
        $cnx = $this->getEntityManager()->getConnection();
        $maintenant = (new \DateTime())->format('Y-m-d H:i:s');
        $documents = [[LexiqueAImprimer::FICHE, (int) $element->getId()], [LexiqueAImprimer::SOMMAIRE, 0]];
        if (!$element instanceof Declinaison) {
            // Les sous-consommables et sous-produits sans picto montrent l'image de l'article.
            foreach ($element->getDeclinaisonsActives() as $sous) {
                if (!$sous->getPicto()) {
                    $documents[] = [LexiqueAImprimer::FICHE_SOUS, (int) $sous->getId()];
                }
            }
        }
        foreach ($documents as [$document, $id]) {
            $existe = $cnx->fetchOne('SELECT 1 FROM lexique_a_imprimer WHERE famille = ? AND document = ? AND element_id = ?', [$famille, $document, $id]);
            if ($existe === false) {
                $cnx->insert('lexique_a_imprimer', ['famille' => $famille, 'document' => $document, 'element_id' => $id, 'motif' => LexiqueAImprimer::MODIFICATION, 'date_signalement' => $maintenant]);
            }
        }
    }
}
