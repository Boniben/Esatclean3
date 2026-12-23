<?php

namespace App\Entity;

use App\Repository\FournisseurRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** Fournisseur des produits. */
#[ORM\Entity(repositoryClass: FournisseurRepository::class)]
class Fournisseur
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 100)]
    private ?string $nom = null;

    #[ORM\Column(options: ['default' => true])]
    private ?bool $actif = true;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $dateDesactivation = null;

    /** @var Collection<int, Produit> */
    #[ORM\ManyToMany(targetEntity: Produit::class, mappedBy: 'fournisseurs')]
    private Collection $produits;

    /** @var Collection<int, Necessaire> consommables fournis */
    #[ORM\OneToMany(targetEntity: Necessaire::class, mappedBy: 'fournisseur')]
    private Collection $consommables;

    /** @var Collection<int, SousConsommable> sous-consommables fournis */
    #[ORM\OneToMany(targetEntity: SousConsommable::class, mappedBy: 'fournisseur')]
    private Collection $sousConsommables;

    public function __construct()
    {
        $this->sousConsommables = new ArrayCollection();
        $this->produits = new ArrayCollection();
        $this->consommables = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(?string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function isActif(): ?bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }

    public function getDateDesactivation(): ?\DateTimeInterface
    {
        return $this->dateDesactivation;
    }

    public function setDateDesactivation(?\DateTimeInterface $dateDesactivation): static
    {
        $this->dateDesactivation = $dateDesactivation;

        return $this;
    }

    /** @return Collection<int, Produit> */
    public function getProduits(): Collection
    {
        return $this->produits;
    }

    /** @return Collection<int, Necessaire> */
    public function getConsommables(): Collection
    {
        return $this->consommables;
    }

    /** @return Collection<int, SousConsommable> */
    public function getSousConsommables(): Collection
    {
        return $this->sousConsommables;
    }

    /** Nombre de produits et consommables qui l'utilisent (la suppression définitive les en retire). */
    public function getNbUtilisations(): int
    {
        return $this->produits->count() + $this->consommables->count() + $this->sousConsommables->count();
    }

    public function getLibelleUtilisations(): string
    {
        return 'produit(s) / consommable(s)';
    }

    public function __toString(): string
    {
        return (string) $this->nom;
    }
}
