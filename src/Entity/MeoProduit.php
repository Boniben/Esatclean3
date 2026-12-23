<?php

namespace App\Entity;

use App\Repository\MeoProduitRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: MeoProduitRepository::class)]
class MeoProduit
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(nullable: true)]
    private ?float $volumeProduit = null;

    #[ORM\ManyToOne(inversedBy: 'meoProduits')]
    private ?Produit $produit = null;

    #[ORM\ManyToOne(inversedBy: 'meoProduits')]
    private ?Contenant $contenant = null;

    #[ORM\ManyToOne(inversedBy: 'meoProduits')]
    private ?UniteVolume $uniteVolume = null;

    #[ORM\ManyToOne(inversedBy: 'meoProduits')]
    private ?MoyenDosage $moyenDosage = null;

    #[ORM\ManyToOne(inversedBy: 'meoProduits')]
    private ?TempsContact $tempsContact = null;

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    private ?bool $actif = true;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $dateDesactivation = null;

    /**
     * @var Collection<int, Actions>
     */
    #[ORM\OneToMany(targetEntity: Actions::class, mappedBy: 'meo_produit')]
    private Collection $actions;

    public function __construct()
    {
        $this->actions = new ArrayCollection();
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

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getVolumeProduit(): ?float
    {
        return $this->volumeProduit;
    }

    public function setVolumeProduit(?float $volumeProduit): static
    {
        $this->volumeProduit = $volumeProduit;

        return $this;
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

    public function getContenant(): ?Contenant
    {
        return $this->contenant;
    }

    public function setContenant(?Contenant $contenant): static
    {
        $this->contenant = $contenant;

        return $this;
    }

    public function getUniteVolume(): ?UniteVolume
    {
        return $this->uniteVolume;
    }

    public function setUniteVolume(?UniteVolume $uniteVolume): static
    {
        $this->uniteVolume = $uniteVolume;

        return $this;
    }

    public function getMoyenDosage(): ?MoyenDosage
    {
        return $this->moyenDosage;
    }

    public function setMoyenDosage(?MoyenDosage $moyenDosage): static
    {
        $this->moyenDosage = $moyenDosage;

        return $this;
    }

    public function getTempsContact(): ?TempsContact
    {
        return $this->tempsContact;
    }

    public function setTempsContact(?TempsContact $tempsContact): static
    {
        $this->tempsContact = $tempsContact;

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

    /**
     * @return Collection<int, Actions>
     */
    public function getActions(): Collection
    {
        return $this->actions;
    }

    public function addAction(Actions $action): static
    {
        if (!$this->actions->contains($action)) {
            $this->actions->add($action);
            $action->setMeoProduit($this);
        }

        return $this;
    }

    public function removeAction(Actions $action): static
    {
        if ($this->actions->removeElement($action)) {
            // set the owning side to null (unless already changed)
            if ($action->getMeoProduit() === $this) {
                $action->setMeoProduit(null);
            }
        }

        return $this;
    }

    /** Nombre de données qui utilisent encore cet élément (bloque la suppression définitive). */
    public function getNbUtilisations(): int
    {
        return $this->actions->count();
    }

    public function getLibelleUtilisations(): string
    {
        return "action(s)";
    }

    /**
     * Informations qui manquent pour remplir la case produit d'une fiche d'intervention.
     * Un produit prêt à l'emploi (PE) n'a pas de volume à doser ; P.00 veut dire « pas de produit ».
     *
     * @return list<string>
     */
    public function getManques(): array
    {
        if ($this->produit?->getCode() === 'P.00') {
            return [];
        }
        $manques = [];
        if (!$this->contenant) {
            $manques[] = 'le contenant';
        }
        if (!$this->moyenDosage) {
            $manques[] = 'le moyen de dosage';
        }
        if (!$this->tempsContact) {
            $manques[] = 'le temps de contact';
        }
        if ($this->moyenDosage && $this->moyenDosage->getCode() !== 'PE') {
            if ($this->volumeProduit === null) {
                $manques[] = 'le volume de produit';
            }
            if (!$this->uniteVolume) {
                $manques[] = 'l\'unité du volume';
            }
        }

        return $manques;
    }
}
