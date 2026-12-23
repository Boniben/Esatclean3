<?php

namespace App\Entity;

use App\Entity\Traits\ConditionnementTrait;
use App\Repository\SousProduitRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Déclinaison d'un produit telle que le fournisseur la vend (flacon de 750 mL, bidon de 5 L…) :
 * sa référence, son fournisseur, son conditionnement et, s'il est différent, son picto.
 * Les actions et les fiches d'intervention ne connaissent que le produit ; les
 * sous-produits servent au lexique, aux magnets et aux demandes de devis.
 */
#[ORM\Entity(repositoryClass: SousProduitRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_sous_produit_numero', columns: ['produit_id', 'numero'])]
class SousProduit implements Declinaison
{
    use ConditionnementTrait;

    public const DOSSIER_PICTO = 'PictoSousProduitPNG';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Le produit décliné. */
    #[ORM\ManyToOne(inversedBy: 'sousProduits')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Produit $produit = null;

    /** Numéro ajouté au code du produit (P.18 → P.18.1), attribué automatiquement. */
    #[ORM\Column]
    private ?int $numero = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Le nom du sous-produit est obligatoire.')]
    #[Assert\Length(max: 100, maxMessage: 'Le nom fait au plus {{ limit }} caractères.')]
    private ?string $nom = null;

    #[ORM\Column(length: 25, nullable: true)]
    #[Assert\Length(max: 25, maxMessage: 'La référence fait au plus {{ limit }} caractères.')]
    private ?string $referenceClient = null;

    #[ORM\ManyToOne(inversedBy: 'sousProduits')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Fournisseur $fournisseur = null;

    /** Fichier de public/PictoSousProduitPNG ; vide = photo du produit. */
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

    /** Clé de sa fiche dans le lexique, distincte des ids des produits. */
    public function getCleFiche(): string
    {
        return 's'.$this->id;
    }

    public function getParent(): ?Produit
    {
        return $this->produit;
    }

    public static function dossierPicto(): string
    {
        return self::DOSSIER_PICTO;
    }

    public static function libelleType(): string
    {
        return 'Sous-produit';
    }

    public function getProduit(): ?Produit
    {
        return $this->produit;
    }

    public function setProduit(?Produit $produit): static
    {
        $this->produit = $produit;

        return $this;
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

    /** « P.18.1 » : suit toujours le code du produit. */
    public function getCode(): string
    {
        return $this->produit?->getCode().'.'.$this->numero;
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

    /** « Bactopin plus – Bidon 5 L ». */
    public function getNomComplet(): string
    {
        return trim($this->produit?->getNom().' – '.$this->nom, ' –');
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

    /** Texte de la fiche du lexique : celui du produit. */
    public function getPrecisions(): ?string
    {
        return $this->produit?->getPrecisionsUtilisation();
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

    /** Chemin du picto dans public/ : le sien, sinon la photo du produit. */
    public function getPictoChemin(): ?string
    {
        if ($this->picto) {
            return self::DOSSIER_PICTO.'/'.$this->picto;
        }
        $photo = $this->produit?->getPhoto();

        return $photo ? Produit::DOSSIER_PHOTO.'/'.$photo : null;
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
