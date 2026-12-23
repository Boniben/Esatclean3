<?php

namespace App\Entity;

use App\Repository\LexiqueAImprimerRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un document du lexique à (ré)imprimer : le sommaire ou l'historique des codes d'une
 * famille (element_id = 0), ou la fiche d'un élément actif. Une seule ligne par document ;
 * elle disparaît quand on le marque comme imprimé.
 * Remplie automatiquement par App\EventListener\LexiqueAImprimerListener.
 *
 * Famille : « produit », ou l'id du type de nécessaire (« 3 » = Tâche, par exemple).
 */
#[ORM\Entity(repositoryClass: LexiqueAImprimerRepository::class)]
#[ORM\Table(name: 'lexique_a_imprimer')]
#[ORM\UniqueConstraint(name: 'uniq_lexique_a_imprimer', columns: ['famille', 'document', 'element_id'])]
class LexiqueAImprimer
{
    public const SOMMAIRE = 'sommaire';
    public const HISTORIQUE = 'historique';
    public const FICHE = 'fiche';

    /** Fiche d'un sous-consommable ou sous-produit (element_id = son id, famille = celle de son article). */
    public const FICHE_SOUS = 'fiche_sous';

    public const AJOUT = 'ajout';
    public const MODIFICATION = 'modification';
    public const REACTIVATION = 'reactivation';
    public const DESACTIVATION = 'desactivation';
    public const SUPPRESSION = 'suppression';

    public const LIBELLES = [
        self::AJOUT => 'Ajout',
        self::MODIFICATION => 'Modification',
        self::REACTIVATION => 'Réactivation',
        self::DESACTIVATION => 'Désactivation',
        self::SUPPRESSION => 'Suppression',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20)]
    private string $famille;

    #[ORM\Column(length: 12)]
    private string $document;

    #[ORM\Column(name: 'element_id')]
    private int $elementId = 0;

    #[ORM\Column(length: 20)]
    private string $motif;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private \DateTimeInterface $dateSignalement;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFamille(): string
    {
        return $this->famille;
    }

    public function getDocument(): string
    {
        return $this->document;
    }

    public function getElementId(): int
    {
        return $this->elementId;
    }

    public function getMotif(): string
    {
        return $this->motif;
    }

    public function getLibelleMotif(): string
    {
        return self::LIBELLES[$this->motif] ?? $this->motif;
    }

    public function getDateSignalement(): \DateTimeInterface
    {
        return $this->dateSignalement;
    }
}
