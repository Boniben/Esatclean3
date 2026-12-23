<?php

namespace App\Entity;

use App\Repository\MagnetAImprimerRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une donnée qui a des magnets et dont le magnet est à (ré)imprimer : ajoutée, modifiée,
 * réactivée ou issue d'un remplacement de produit. Une seule ligne par donnée ; elle
 * disparaît quand on la marque comme imprimée (ou qu'on la retire).
 * Remplie automatiquement par App\EventListener\MagnetAImprimerListener.
 */
#[ORM\Entity(repositoryClass: MagnetAImprimerRepository::class)]
#[ORM\Table(name: 'magnet_a_imprimer')]
#[ORM\UniqueConstraint(name: 'uniq_magnet_a_imprimer', columns: ['cible', 'element_id'])]
class MagnetAImprimer
{
    /** Cibles propres à cette liste : les déclinaisons utilisent les modèles de leur article. */
    public const CIBLE_SOUS_CONSOMMABLE = 'sous_consommable';
    public const CIBLE_SOUS_PRODUIT = 'sous_produit';

    public const AJOUT = 'ajout';
    public const MODIFICATION = 'modification';
    public const REMPLACEMENT = 'remplacement';
    public const REACTIVATION = 'reactivation';

    public const LIBELLES = [
        self::AJOUT => 'Ajout de donnée',
        self::REMPLACEMENT => 'Remplacement de produit',
        self::REACTIVATION => 'Réactivation',
        self::MODIFICATION => 'Modification',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Une des cibles de Magnet (produit, necessaire, client, meo_produit, temperature), ou sous_consommable, sous_produit. */
    #[ORM\Column(length: 20)]
    private string $cible;

    #[ORM\Column(name: 'element_id')]
    private int $elementId;

    #[ORM\Column(length: 20)]
    private string $motif;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private \DateTimeInterface $dateSignalement;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCible(): string
    {
        return $this->cible;
    }

    public function getElementId(): int
    {
        return $this->elementId;
    }

    /** « produit:12 » : clé utilisée dans les pages d'impression en lot. */
    public function getCle(): string
    {
        return $this->cible.':'.$this->elementId;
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
