<?php

namespace App\Entity;

use App\Repository\ContratRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ContratRepository::class)]
class Contrat
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50)]
    private ?string $numero = null;

    #[ORM\ManyToOne(inversedBy: 'contrats')]
    #[ORM\JoinColumn(nullable: false)]
    private ?SitesClient $sitesClient = null;

    /**
     * @var Collection<int, Intervention>
     */
    #[ORM\OneToMany(targetEntity: Intervention::class, mappedBy: 'contrat', cascade: ['remove'])]
    private Collection $interventions;

    /**
     * Contrats signés (PDF) et non signés (Word) déposés, du plus récent au plus ancien.
     *
     * @var Collection<int, ContratDocument>
     */
    #[ORM\OneToMany(targetEntity: ContratDocument::class, mappedBy: 'contrat', cascade: ['remove'])]
    #[ORM\OrderBy(['dateDepot' => 'DESC', 'id' => 'DESC'])]
    private Collection $documents;

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    private ?bool $actif = true;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $dateDesactivation = null;

    /** Sommaire modifié depuis sa dernière impression (voyant rouge, liste « à réimprimer »). */
    #[ORM\Column(name: 'sommaire_a_reimprimer', options: ['default' => false])]
    private bool $sommaireAReimprimer = false;

    /** Dernières raisons de la mise à jour du sommaire (une par ligne, les plus récentes en bas). */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $sommaireModifications = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $sommaireModifieLe = null;

    public function __construct()
    {
        $this->interventions = new ArrayCollection();
        $this->documents = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumero(): ?string
    {
        return $this->numero;
    }

    public function setNumero(string $numero): static
    {
        $this->numero = $numero;

        return $this;
    }

    public function getSitesClient(): ?SitesClient
    {
        return $this->sitesClient;
    }

    public function setSitesClient(?SitesClient $sitesClient): static
    {
        $this->sitesClient = $sitesClient;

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
            $intervention->setContrat($this);
        }

        return $this;
    }

    public function removeIntervention(Intervention $intervention): static
    {
        if ($this->interventions->removeElement($intervention)) {
            // set the owning side to null (unless already changed)
            if ($intervention->getContrat() === $this) {
                $intervention->setContrat(null);
            }
        }

        return $this;
    }

    /** @return ContratDocument[] toutes les versions d'un type de document, de la plus récente à la plus ancienne */
    public function getHistoriqueDocuments(string $type): array
    {
        return array_values($this->documents->filter(fn (ContratDocument $d) => $d->getType() === $type)->toArray());
    }

    /** La version en cours d'un type de document (la dernière déposée), ou null. */
    public function getDocument(string $type): ?ContratDocument
    {
        return $this->getHistoriqueDocuments($type)[0] ?? null;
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

    /** Vrai si le site ou le client du contrat est désactivé : le contrat ne peut pas être réactivé seul. */
    public function isParentDesactive(): bool
    {
        if ($this->sitesClient === null) {
            return false;
        }

        return !$this->sitesClient->isActif() || $this->sitesClient->isClientDesactive();
    }

    /** Nombre de fiches rattachées (supprimées avec le contrat). */
    public function getNbUtilisations(): int
    {
        return $this->interventions->count();
    }

    public function getLibelleUtilisations(): string
    {
        return "fiche(s) d'intervention";
    }

    public function isSommaireAReimprimer(): bool
    {
        return $this->sommaireAReimprimer;
    }

    /** Passe le sommaire « à réimprimer » en notant pourquoi (sans doublon, 8 raisons max). */
    public function signalerSommaireModifie(string $raison): static
    {
        $raisons = $this->sommaireAReimprimer ? $this->getSommaireRaisons() : [];
        if (!in_array($raison, $raisons, true)) {
            $raisons[] = $raison;
        }
        $this->sommaireAReimprimer   = true;
        $this->sommaireModifications = implode("\n", array_slice($raisons, -8));
        $this->sommaireModifieLe     = new \DateTime();

        return $this;
    }

    public function marquerSommaireReimprime(): static
    {
        $this->sommaireAReimprimer   = false;
        $this->sommaireModifications = null;

        return $this;
    }

    /** @return string[] */
    public function getSommaireRaisons(): array
    {
        return $this->sommaireModifications ? explode("\n", $this->sommaireModifications) : [];
    }

    public function getSommaireModifieLe(): ?\DateTimeInterface
    {
        return $this->sommaireModifieLe;
    }
}
