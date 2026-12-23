<?php

namespace App\Entity;

use App\Repository\MagnetRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Modèle de magnet (pense-bête imprimé pour les tableaux) : un nom, une hauteur en cm
 * et une suite de cases côte à côte (MagnetCase), chacune avec sa largeur en cm.
 * Il s'applique aux produits, aux clients ou aux nécessaires (d'un type précis, ou de tous les types).
 */
#[ORM\Entity(repositoryClass: MagnetRepository::class)]
class Magnet
{
    public const CIBLE_PRODUIT = 'produit';
    public const CIBLE_NECESSAIRE = 'necessaire';
    public const CIBLE_CLIENT = 'client';
    public const CIBLE_MEO = 'meo_produit';
    public const CIBLE_TEMPERATURE = 'temperature';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(max: 100)]
    private ?string $nom = null;

    /** Hauteur en cm (ex. 4.5). */
    #[ORM\Column(type: 'decimal', precision: 5, scale: 2)]
    #[Assert\NotBlank(message: 'La hauteur est obligatoire.')]
    #[Assert\Range(min: 0.5, max: 28, notInRangeMessage: 'La hauteur doit être comprise entre {{ min }} et {{ max }} cm.')]
    private ?string $hauteur = null;

    /** « produit », « necessaire », « client » ou « meo_produit ». */
    #[ORM\Column(length: 20)]
    #[Assert\Choice(choices: [self::CIBLE_PRODUIT, self::CIBLE_NECESSAIRE, self::CIBLE_CLIENT, self::CIBLE_MEO, self::CIBLE_TEMPERATURE])]
    private ?string $cible = self::CIBLE_NECESSAIRE;

    /** Pour un magnet de nécessaire : son type (vide = tous les types). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?TypeNecessaire $typeNecessaire = null;

    /** @var Collection<int, MagnetCase> */
    #[ORM\OneToMany(targetEntity: MagnetCase::class, mappedBy: 'magnet', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    #[Assert\Valid]
    #[Assert\Count(min: 1, minMessage: 'Ajoute au moins une case.')]
    private Collection $cases;

    public function __construct()
    {
        $this->cases = new ArrayCollection();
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

    public function getHauteur(): ?string
    {
        return $this->hauteur;
    }

    public function setHauteur(string|float|null $hauteur): static
    {
        $this->hauteur = $hauteur === null || $hauteur === '' ? null : (string) $hauteur;

        return $this;
    }

    public function getCible(): ?string
    {
        return $this->cible;
    }

    public function setCible(?string $cible): static
    {
        $this->cible = $cible;

        return $this;
    }

    public function isPourProduit(): bool
    {
        return $this->cible === self::CIBLE_PRODUIT;
    }

    public function getTypeNecessaire(): ?TypeNecessaire
    {
        return $this->typeNecessaire;
    }

    public function setTypeNecessaire(?TypeNecessaire $typeNecessaire): static
    {
        $this->typeNecessaire = $typeNecessaire;

        return $this;
    }

    /** @return Collection<int, MagnetCase> */
    public function getCases(): Collection
    {
        return $this->cases;
    }

    public function addCase(MagnetCase $case): static
    {
        if (!$this->cases->contains($case)) {
            $this->cases->add($case);
            $case->setMagnet($this);
        }

        return $this;
    }

    public function removeCase(MagnetCase $case): static
    {
        if ($this->cases->removeElement($case) && $case->getMagnet() === $this) {
            $case->setMagnet(null);
        }

        return $this;
    }

    /** Largeur totale en cm (somme des cases). */
    public function getLargeurTotale(): float
    {
        $total = 0.0;
        foreach ($this->cases as $case) {
            $total += (float) $case->getLargeur();
        }

        return $total;
    }

    /** « Produits », « Nécessaires : Matériel » ou « Nécessaires (tous types) ». */
    public function getLibelleCible(): string
    {
        if ($this->isPourProduit()) {
            return 'Produits';
        }
        if ($this->cible === self::CIBLE_CLIENT) {
            return 'Clients';
        }
        if ($this->cible === self::CIBLE_MEO) {
            return 'MEO produit';
        }
        if ($this->cible === self::CIBLE_TEMPERATURE) {
            return 'Températures';
        }

        return $this->typeNecessaire ? 'Nécessaires : '.$this->typeNecessaire->getNom() : 'Nécessaires (tous types)';
    }

    /** Ce modèle peut-il servir pour cet élément (produit, nécessaire, client, MEO produit) ? */
    public function convientPour(Produit|Necessaire|SousConsommable|Client|MeoProduit|Temperature $element): bool
    {
        // Un sous-consommable a les mêmes modèles que son consommable.
        if ($element instanceof SousConsommable) {
            return $element->getNecessaire() !== null && $this->convientPour($element->getNecessaire());
        }
        if ($element instanceof Temperature) {
            return $this->cible === self::CIBLE_TEMPERATURE;
        }
        if ($element instanceof MeoProduit) {
            return $this->cible === self::CIBLE_MEO;
        }
        if ($element instanceof Produit) {
            return $this->isPourProduit();
        }
        if ($element instanceof Client) {
            return $this->cible === self::CIBLE_CLIENT;
        }
        if ($this->cible !== self::CIBLE_NECESSAIRE) {
            return false;
        }

        return $this->typeNecessaire === null || $this->typeNecessaire === $element->getTypeNecessaire();
    }

    public function __toString(): string
    {
        return (string) $this->nom;
    }
}
