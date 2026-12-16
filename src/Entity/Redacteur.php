<?php

namespace App\Entity;

use App\Repository\RedacteurRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use App\Entity\Traits\DesactivableTrait;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RedacteurRepository::class)]
class Redacteur
{
    use DesactivableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $initial = null;

    /**
     * @var Collection<int, Intervention>
     */
    #[ORM\OneToMany(targetEntity: Intervention::class, mappedBy: 'redacteur')]
    private Collection $interventions;

    #[ORM\OneToOne(mappedBy: 'redacteur')]
    private ?User $user = null;

    public function __construct()
    {
        $this->interventions = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getInitial(): ?string
    {
        return $this->initial;
    }

    public function setInitial(?string $initial): static
    {
        $this->initial = $initial;

        return $this;
    }

    /**
     * @return Collection<int, Intervention>
     */
    public function getInterventions(): Collection
    {
        return $this->interventions;
    }

    public function addIntervention(Intervention $intervention): static
    {
        if (!$this->interventions->contains($intervention)) {
            $this->interventions->add($intervention);
            $intervention->setRedacteur($this);
        }

        return $this;
    }

    public function removeIntervention(Intervention $intervention): static
    {
        if ($this->interventions->removeElement($intervention)) {
            // set the owning side to null (unless already changed)
            if ($intervention->getRedacteur() === $this) {
                $intervention->setRedacteur(null);
            }
        }

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    /** Fiches signées : elles bloquent la suppression définitive (pas de cascade). */
    public function getNbUtilisations(): int
    {
        return $this->interventions->count();
    }

    public function getLibelleUtilisations(): string
    {
        return "fiche(s) d'intervention signée(s)";
    }
}
