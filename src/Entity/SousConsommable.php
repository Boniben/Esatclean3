<?php

namespace App\Entity;

use App\Entity\Traits\ConditionnementTrait;
use App\Repository\SousConsommableRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Déclinaison d'un consommable telle que le fournisseur la vend (gant taille S, taille M…) :
 * sa référence, son fournisseur et, s'il est différent, son picto.
 * Les actions et les fiches d'intervention ne connaissent que le consommable ; les
 * sous-consommables servent au lexique, aux magnets et aux demandes de devis.
 */
#[ORM\Entity(repositoryClass: SousConsommableRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_sous_consommable_numero', columns: ['necessaire_id', 'numero'])]
class SousConsommable implements Declinaison
{
    use ConditionnementTrait;

    public const DOSSIER_PICTO = 'PictoSousConsommablePNG';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Le consommable décliné. */
    #[ORM\ManyToOne(inversedBy: 'sousConsommables')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Necessaire $necessaire = null;

    /** Numéro ajouté au code du consommable (CON.01 → CON.01.1), attribué automatiquement. */
    #[ORM\Column]
    private ?int $numero = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Le nom du sous-consommable est obligatoire.')]
    #[Assert\Length(max: 100, maxMessage: 'Le nom fait au plus {{ limit }} caractères.')]
    private ?string $nom = null;

    #[ORM\Column(length: 25, nullable: true)]
    #[Assert\Length(max: 25, maxMessage: 'La référence fait au plus {{ limit }} caractères.')]
    private ?string $referenceClient = null;

    #[ORM\ManyToOne(inversedBy: 'sousConsommables')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Fournisseur $fournisseur = null;

    /** Fichier de public/PictoSousConsommablePNG ; vide = picto du consommable. */
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $picto = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $actif = true;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $dateDesactivation = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    /** Clé de sa fiche dans le lexique, distincte des ids des nécessaires. */
    public function getCleFiche(): string
    {
        return 's'.$this->id;
    }

    public function getParent(): ?Necessaire
    {
        return $this->necessaire;
    }

    public static function dossierPicto(): string
    {
        return self::DOSSIER_PICTO;
    }

    public static function libelleType(): string
    {
        return 'Sous-consommable';
    }

    public function getNecessaire(): ?Necessaire
    {
        return $this->necessaire;
    }

    public function setNecessaire(?Necessaire $necessaire): static
    {
        $this->necessaire = $necessaire;

        return $this;
    }

    public function getTypeNecessaire(): ?TypeNecessaire
    {
        return $this->necessaire?->getTypeNecessaire();
    }

    public function getNumero(): ?int
    {
        return $this->numero;
    }

    public function setNumero(?int $numero): static
    {
        $this->numero = $numero;

        return $this;
    }

    /** « CON.01.1 » : suit toujours le code du consommable. */
    public function getCode(): string
    {
        return $this->necessaire?->getCode().'.'.$this->numero;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(?string $nom): static
    {
        $this->nom = $nom !== null ? trim($nom) : null;

        return $this;
    }

    /** « gant jetable – Taille S ». */
    public function getNomComplet(): string
    {
        return trim($this->necessaire?->getNom().' – '.$this->nom, ' –');
    }

    public function getReferenceClient(): ?string
    {
        return $this->referenceClient;
    }

    public function setReferenceClient(?string $referenceClient): static
    {
        $referenceClient = $referenceClient !== null ? trim($referenceClient) : null;
        $this->referenceClient = $referenceClient === '' ? null : $referenceClient;

        return $this;
    }

    public function getFournisseur(): ?Fournisseur
    {
        return $this->fournisseur;
    }

    public function setFournisseur(?Fournisseur $fournisseur): static
    {
        $this->fournisseur = $fournisseur;

        return $this;
    }

    /** Texte de la fiche du lexique : celui du consommable. */
    public function getPrecisions(): ?string
    {
        return $this->necessaire?->getPrecisions();
    }

    public function getPicto(): ?string
    {
        return $this->picto;
    }

    public function setPicto(?string $picto): static
    {
        $this->picto = $picto;

        return $this;
    }

    /** Chemin du picto dans public/ : le sien, sinon celui du consommable. */
    public function getPictoChemin(): ?string
    {
        if ($this->picto) {
            return self::DOSSIER_PICTO.'/'.$this->picto;
        }
        $fichier = $this->necessaire?->getPictoFichier();

        return $fichier ? 'PictoNecessairePNG/'.$fichier : null;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif, ?\DateTimeInterface $date = null): static
    {
        if ($actif !== $this->actif) {
            $this->dateDesactivation = $actif ? null : ($date ?? new \DateTime());
        }
        $this->actif = $actif;

        return $this;
    }

    public function getDateDesactivation(): ?\DateTimeInterface
    {
        return $this->dateDesactivation;
    }
}
