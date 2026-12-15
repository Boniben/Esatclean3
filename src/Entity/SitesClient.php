<?php

namespace App\Entity;

use App\Repository\SitesClientRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SitesClientRepository::class)]
class SitesClient
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50)]
    private ?string $nom = null;

    #[ORM\ManyToOne(inversedBy: 'sitesClients')]
    private ?Client $client = null;

    /**
     * @var Collection<int, Contrat>
     */
    #[ORM\OneToMany(targetEntity: Contrat::class, mappedBy: 'sitesClient', orphanRemoval: true)]
    private Collection $contrats;

    /**
     * @var Collection<int, ZonesClient>
     */
    #[ORM\OneToMany(targetEntity: ZonesClient::class, mappedBy: 'sitesClient')]
    private Collection $zonesClients;

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    private ?bool $actif = true;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $dateDesactivation = null;

    public function __construct()
    {
        $this->contrats = new ArrayCollection();
        $this->zonesClients = new ArrayCollection();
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

    public function getClient(): ?Client
    {
        return $this->client;
    }

    public function setClient(?Client $client): static
    {
        $this->client = $client;

        return $this;
    }

    /**
     * @return Collection<int, Contrat>
     */
    public function getContrats(): Collection
    {
        return $this->contrats;
    }

    public function addContrat(Contrat $contrat): static
    {
        if (!$this->contrats->contains($contrat)) {
            $this->contrats->add($contrat);
            $contrat->setSitesClient($this);
        }

        return $this;
    }

    public function removeContrat(Contrat $contrat): static
    {
        if ($this->contrats->removeElement($contrat)) {
            // set the owning side to null (unless already changed)
            if ($contrat->getSitesClient() === $this) {
                $contrat->setSitesClient(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, ZonesClient>
     */
    public function getZonesClients(): Collection
    {
        return $this->zonesClients;
    }

    public function addZonesClient(ZonesClient $zonesClient): static
    {
        if (!$this->zonesClients->contains($zonesClient)) {
            $this->zonesClients->add($zonesClient);
            $zonesClient->setSitesClient($this);
        }

        return $this;
    }

    public function removeZonesClient(ZonesClient $zonesClient): static
    {
        if ($this->zonesClients->removeElement($zonesClient)) {
            // set the owning side to null (unless already changed)
            if ($zonesClient->getSitesClient() === $this) {
                $zonesClient->setSitesClient(null);
            }
        }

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

    /** Vrai si le client du site est désactivé : le site ne peut pas être réactivé seul. */
    public function isClientDesactive(): bool
    {
        return $this->client !== null && !$this->client->isActif();
    }

    /** @return Intervention[] toutes les fiches du site (par contrat et par zone, sans doublon) */
    public function getInterventions(): array
    {
        $fiches = [];
        foreach ($this->contrats as $c) {
            foreach ($c->getInterventions() as $f) {
                $fiches[spl_object_id($f)] = $f;
            }
        }
        foreach ($this->zonesClients as $z) {
            foreach ($z->getInterventions() as $f) {
                $fiches[spl_object_id($f)] = $f;
            }
        }

        return array_values($fiches);
    }

    /** Zones + contrats (supprimés avec le site, ainsi que les fiches). */
    public function getNbUtilisations(): int
    {
        return $this->zonesClients->count() + $this->contrats->count();
    }

    public function getLibelleUtilisations(): string
    {
        return 'zone(s) / contrat(s)';
    }

    /**
     * Désactive le site et ses contrats actifs, à la date donnée.
     * Retourne le nombre de contrats désactivés.
     */
    public function desactiver(\DateTimeInterface $date): int
    {
        $this->actif = false;
        $this->dateDesactivation = $date;
        $nb = 0;
        foreach ($this->contrats as $c) {
            if ($c->isActif()) {
                $c->setActif(false);
                $c->setDateDesactivation($date);
                $nb++;
            }
        }

        return $nb;
    }

    /**
     * Réactive le site et les contrats désactivés en même temps que lui (même date).
     * Retourne le nombre de contrats réactivés.
     */
    public function reactiver(): int
    {
        $date = $this->dateDesactivation?->format('Y-m-d H:i:s');
        $nb = 0;
        foreach ($this->contrats as $c) {
            if (!$c->isActif() && $date !== null && $c->getDateDesactivation()?->format('Y-m-d H:i:s') === $date) {
                $c->setActif(true);
                $c->setDateDesactivation(null);
                $nb++;
            }
        }
        $this->actif = true;
        $this->dateDesactivation = null;

        return $nb;
    }
}
