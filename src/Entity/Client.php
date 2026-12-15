<?php

namespace App\Entity;

use App\Repository\ClientRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ClientRepository::class)]
class Client
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50)]
    private ?string $nom = null;

    /**
     * @var Collection<int, SitesClient>
     */
    #[ORM\OneToMany(targetEntity: SitesClient::class, mappedBy: 'client')]
    private Collection $sitesClients;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $picto = null;

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    private ?bool $actif = true;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $dateDesactivation = null;

    public function __construct()
    {
        $this->sitesClients = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    /**
     * @return Collection<int, SitesClient>
     */
    public function getSitesClients(): Collection
    {
        return $this->sitesClients;
    }

    public function addSitesClient(SitesClient $sitesClient): static
    {
        if (!$this->sitesClients->contains($sitesClient)) {
            $this->sitesClients->add($sitesClient);
            $sitesClient->setClient($this);
        }

        return $this;
    }

    public function removeSitesClient(SitesClient $sitesClient): static
    {
        if ($this->sitesClients->removeElement($sitesClient)) {
            // set the owning side to null (unless already changed)
            if ($sitesClient->getClient() === $this) {
                $sitesClient->setClient(null);
            }
        }

        return $this;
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

    /** @return Contrat[] tous les contrats du client, tous sites confondus */
    public function getContrats(): array
    {
        $contrats = [];
        foreach ($this->sitesClients as $site) {
            foreach ($site->getContrats() as $c) {
                $contrats[] = $c;
            }
        }

        return $contrats;
    }

    /** @return Intervention[] toutes les fiches du client (par contrat et par zone, sans doublon) */
    public function getInterventions(): array
    {
        $fiches = [];
        foreach ($this->sitesClients as $site) {
            foreach ($site->getContrats() as $c) {
                foreach ($c->getInterventions() as $f) {
                    $fiches[spl_object_id($f)] = $f;
                }
            }
            foreach ($site->getZonesClients() as $z) {
                foreach ($z->getInterventions() as $f) {
                    $fiches[spl_object_id($f)] = $f;
                }
            }
        }

        return array_values($fiches);
    }

    /** Nombre de sites (supprimés avec le client, ainsi que leurs zones, contrats et fiches). */
    public function getNbUtilisations(): int
    {
        return $this->sitesClients->count();
    }

    public function getLibelleUtilisations(): string
    {
        return 'site(s)';
    }
}
