<?php

namespace App\Entity;

use App\Repository\FournisseurRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** Fournisseur des produits et des consommables, avec ses coordonnées pour les demandes de devis. */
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

    /** Personne à contacter. */
    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100, maxMessage: '{{ limit }} caractères maximum.')]
    private ?string $contactNom = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100, maxMessage: '{{ limit }} caractères maximum.')]
    private ?string $contactFonction = null;

    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Length(max: 30, maxMessage: '{{ limit }} caractères maximum.')]
    private ?string $contactTelephone = null;

    /** Téléphone d'accueil. */
    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Length(max: 30, maxMessage: '{{ limit }} caractères maximum.')]
    private ?string $telephone = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email(message: 'Cette adresse email n\'est pas valide.')]
    #[Assert\Length(max: 180, maxMessage: '{{ limit }} caractères maximum.')]
    private ?string $email1 = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email(message: 'Cette adresse email n\'est pas valide.')]
    #[Assert\Length(max: 180, maxMessage: '{{ limit }} caractères maximum.')]
    private ?string $email2 = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email(message: 'Cette adresse email n\'est pas valide.')]
    #[Assert\Length(max: 180, maxMessage: '{{ limit }} caractères maximum.')]
    private ?string $email3 = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 300, maxMessage: '{{ limit }} caractères maximum.')]
    private ?string $adresse = null;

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

    /** @var Collection<int, SousProduit> sous-produits fournis */
    #[ORM\OneToMany(targetEntity: SousProduit::class, mappedBy: 'fournisseur')]
    private Collection $sousProduits;

    public function __construct()
    {
        $this->sousProduits = new ArrayCollection();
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

    public function getContactNom(): ?string
    {
        return $this->contactNom;
    }

    public function setContactNom(?string $contactNom): static
    {
        $this->contactNom = trim((string) $contactNom) ?: null;

        return $this;
    }

    public function getContactFonction(): ?string
    {
        return $this->contactFonction;
    }

    public function setContactFonction(?string $contactFonction): static
    {
        $this->contactFonction = trim((string) $contactFonction) ?: null;

        return $this;
    }

    public function getContactTelephone(): ?string
    {
        return $this->contactTelephone;
    }

    public function setContactTelephone(?string $contactTelephone): static
    {
        $this->contactTelephone = trim((string) $contactTelephone) ?: null;

        return $this;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(?string $telephone): static
    {
        $this->telephone = trim((string) $telephone) ?: null;

        return $this;
    }

    public function getEmail1(): ?string
    {
        return $this->email1;
    }

    public function setEmail1(?string $email1): static
    {
        $this->email1 = trim((string) $email1) ?: null;

        return $this;
    }

    public function getEmail2(): ?string
    {
        return $this->email2;
    }

    public function setEmail2(?string $email2): static
    {
        $this->email2 = trim((string) $email2) ?: null;

        return $this;
    }

    public function getEmail3(): ?string
    {
        return $this->email3;
    }

    public function setEmail3(?string $email3): static
    {
        $this->email3 = trim((string) $email3) ?: null;

        return $this;
    }

    public function getAdresse(): ?string
    {
        return $this->adresse;
    }

    public function setAdresse(?string $adresse): static
    {
        $this->adresse = trim((string) $adresse) ?: null;

        return $this;
    }

    /** @return list<string> */
    public function getEmails(): array
    {
        return array_values(array_filter([$this->email1, $this->email2, $this->email3]));
    }

    /** @return Collection<int, SousProduit> */
    public function getSousProduits(): Collection
    {
        return $this->sousProduits;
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
        return $this->produits->count() + $this->consommables->count() + $this->sousConsommables->count() + $this->sousProduits->count();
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
