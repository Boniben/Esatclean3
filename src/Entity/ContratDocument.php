<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un fichier déposé sur un contrat : le contrat signé (PDF) ou le contrat non signé (Word).
 * Pour chaque type, le plus récent est la version en cours ; les autres restent en historique.
 * Le fichier est rangé hors de public/ par App\Service\ContratStockage.
 */
#[ORM\Entity]
#[ORM\Table(name: 'contrat_document')]
class ContratDocument
{
    public const SIGNE = 'signe';
    public const WORD = 'word';

    /** Type => [titre, icône, extensions acceptées, qui peut l'ouvrir]. */
    public const TYPES = [
        self::SIGNE => ['titre' => 'Contrat signé', 'format' => 'PDF', 'icone' => '📕', 'extensions' => ['pdf'], 'pour' => 'Visible par tous'],
        self::WORD => ['titre' => 'Contrat non signé', 'format' => 'Word', 'icone' => '📝', 'extensions' => ['docx', 'doc'], 'pour' => 'Visible par l\'administrateur seulement'],
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private \DateTimeInterface $dateDepot;

    /** Date à laquelle une version plus récente a pris sa place ; null pour la version en cours. */
    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $dateRemplacement = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'documents')]
        #[ORM\JoinColumn(nullable: false)]
        private Contrat $contrat,
        #[ORM\Column(length: 10)]
        private string $type,
        /** Nom du fichier sur le disque. */
        #[ORM\Column(length: 120)]
        private string $fichier,
        /** Nom d'origine, sur l'ordinateur de la personne qui l'a déposé. */
        #[ORM\Column(length: 255)]
        private string $nomOrigine,
        #[ORM\Column(length: 50, nullable: true)]
        private ?string $deposePar,
        \DateTimeInterface $dateDepot,
    ) {
        $this->dateDepot = $dateDepot;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getContrat(): Contrat
    {
        return $this->contrat;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getFichier(): string
    {
        return $this->fichier;
    }

    public function getExtension(): string
    {
        return pathinfo($this->fichier, PATHINFO_EXTENSION);
    }

    public function getNomOrigine(): string
    {
        return $this->nomOrigine;
    }

    public function getDeposePar(): ?string
    {
        return $this->deposePar;
    }

    public function getDateDepot(): \DateTimeInterface
    {
        return $this->dateDepot;
    }

    public function getDateRemplacement(): ?\DateTimeInterface
    {
        return $this->dateRemplacement;
    }

    public function setDateRemplacement(?\DateTimeInterface $dateRemplacement): static
    {
        $this->dateRemplacement = $dateRemplacement;

        return $this;
    }

    /** Vrai si la version est remplacée depuis plus d'un an : on peut faire le ménage (bouton rouge). */
    public function isRemplaceDepuisUnAn(): bool
    {
        return $this->dateRemplacement !== null && $this->dateRemplacement < new \DateTime('-1 year');
    }
}
