<?php

namespace App\Entity;

use App\Repository\InterventionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: InterventionRepository::class)]
class Intervention
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * @var Collection<int, ElementSecurite>
     */
    #[ORM\ManyToMany(targetEntity: ElementSecurite::class, mappedBy: 'intervention')]
    private Collection $elementSecurites;

    /**
     * @var Collection<int, VigilanceIntervention>
     */
    #[ORM\OneToMany(targetEntity: VigilanceIntervention::class, mappedBy: 'intervention', cascade: ['remove'])]
    private Collection $vigilanceInterventions;

    #[ORM\ManyToOne(inversedBy: 'interventions')]
    private ?Redacteur $redacteur = null;

    #[ORM\ManyToOne(inversedBy: 'interventions')]
    #[ORM\JoinColumn(nullable: false)]
    private ?ZonesClient $zonesClient = null;

    #[ORM\Column(nullable: true)]
    private ?int $numVersion = null;

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    private ?\DateTime $dateCreation = null;

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    private ?\DateTime $dateModificaion = null;

    #[ORM\Column]
    private ?int $nbTravailleur = null;

    #[ORM\Column]
    private ?int $dureeHeure = null;

    #[ORM\Column]
    private ?int $dureeMinute = null;

    /**
     * Éléments supprimés définitivement par l'admin alors qu'ils figuraient sur la fiche
     * (ex. une vigilance). Affichés derrière le voyant rouge jusqu'à la prochaine mise à jour.
     *
     * @var string[]|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $elementsSupprimes = null;

    /**
     * Alertes laissées par un remplacement de produit, effacées à la mise à jour de la fiche.
     * Chaque entrée : ['niveau' => 'orange'|'rouge', 'remplacement' => id, 'message' => texte,
     * 'action' => id de l'ancienne action concernée (rouge) ou null].
     *
     * @var array<int, array{niveau: string, remplacement: int, message: string, action: ?int}>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $alertesRemplacement = null;

    #[ORM\ManyToOne(inversedBy: 'interventions')]
    private ?Contrat $contrat = null;

    /**
     * Sommaire du contrat : complément ajouté au nom de la zone (ex. « Monobrosse »),
     * utile pour distinguer plusieurs fiches d'une même zone.
     */
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $sommaireComplement = null;

    /** Sommaire du contrat : détail affiché sous le point, une ligne par ligne de texte. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $sommaireDetail = null;

    /** Sommaire du contrat : position choisie à la main (null = ordre de création). */
    #[ORM\Column(nullable: true)]
    private ?int $sommaireOrdre = null;

    /**
     * @var Collection<int, Plage>
     */
    #[ORM\OneToMany(targetEntity: Plage::class, mappedBy: 'intervention', cascade: ['remove'])]
    private Collection $plages;

    /**
     * @var Collection<int, SuppInter>
     */
    #[ORM\OneToMany(targetEntity: SuppInter::class, mappedBy: 'intervention', cascade: ['remove'])]
    private Collection $suppInters;

    public function __construct()
    {
        $this->elementSecurites = new ArrayCollection();
        $this->vigilanceInterventions = new ArrayCollection();
        $this->plages = new ArrayCollection();
        $this->numVersion = 1;
        $this->dureeHeure = 0;
        $this->dureeMinute = 0;
        $this->suppInters = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @return Collection<int, ElementSecurite>
     */
    public function getElementSecurites(): Collection
    {
        return $this->elementSecurites;
    }

    public function addElementSecurite(ElementSecurite $elementSecurite): static
    {
        if (!$this->elementSecurites->contains($elementSecurite)) {
            $this->elementSecurites->add($elementSecurite);
            $elementSecurite->addIntervention($this);
        }

        return $this;
    }

    public function removeElementSecurite(ElementSecurite $elementSecurite): static
    {
        if ($this->elementSecurites->removeElement($elementSecurite)) {
            $elementSecurite->removeIntervention($this);
        }

        return $this;
    }

    /**
     * @return Collection<int, VigilanceIntervention>
     */
    public function getVigilanceInterventions(): Collection
    {
        return $this->vigilanceInterventions;
    }

    public function addVigilanceIntervention(VigilanceIntervention $vigilanceIntervention): static
    {
        if (!$this->vigilanceInterventions->contains($vigilanceIntervention)) {
            $this->vigilanceInterventions->add($vigilanceIntervention);
            $vigilanceIntervention->setIntervention($this);
        }

        return $this;
    }

    public function removeVigilanceIntervention(VigilanceIntervention $vigilanceIntervention): static
    {
        if ($this->vigilanceInterventions->removeElement($vigilanceIntervention)) {
            // set the owning side to null (unless already changed)
            if ($vigilanceIntervention->getIntervention() === $this) {
                $vigilanceIntervention->setIntervention(null);
            }
        }

        return $this;
    }

    public function getRedacteur(): ?Redacteur
    {
        return $this->redacteur;
    }

    public function setRedacteur(?Redacteur $redacteur): static
    {
        $this->redacteur = $redacteur;

        return $this;
    }

    public function getZonesClient(): ?ZonesClient
    {
        return $this->zonesClient;
    }

    public function setZonesClient(?ZonesClient $zonesClient): static
    {
        $this->zonesClient = $zonesClient;

        return $this;
    }

    public function getNumVersion(): ?int
    {
        return $this->numVersion;
    }

    public function setNumVersion(?int $numVersion): static
    {
        $this->numVersion = $numVersion;

        return $this;
    }

    public function getDateCreation(): ?\DateTime
    {
        return $this->dateCreation;
    }

    public function setDateCreation(?\DateTime $dateCreation): static
    {
        $this->dateCreation = $dateCreation;

        return $this;
    }

    public function getDateModificaion(): ?\DateTime
    {
        return $this->dateModificaion;
    }

    public function setDateModificaion(?\DateTime $dateModificaion): static
    {
        $this->dateModificaion = $dateModificaion;

        return $this;
    }

    public function getNbTravailleur(): ?int
    {
        return $this->nbTravailleur;
    }

    public function setNbTravailleur(int $nbTravailleur): static
    {
        $this->nbTravailleur = $nbTravailleur;

        return $this;
    }

    public function getDureeHeure(): ?int
    {
        return $this->dureeHeure;
    }

    public function setDureeHeure(int $dureeHeure): static
    {
        $this->dureeHeure = $dureeHeure;

        return $this;
    }

    public function getDureeMinute(): ?int
    {
        return $this->dureeMinute;
    }

    public function setDureeMinute(int $dureeMinute): static
    {
        $this->dureeMinute = $dureeMinute;

        return $this;
    }

    public function getContrat(): ?Contrat
    {
        return $this->contrat;
    }

    public function setContrat(?Contrat $contrat): static
    {
        $this->contrat = $contrat;

        return $this;
    }

    /**
     * @return Collection<int, Plage>
     */
    public function getPlages(): Collection
    {
        return $this->plages;
    }

    public function addPlage(Plage $plage): static
    {
        if (!$this->plages->contains($plage)) {
            $this->plages->add($plage);
            $plage->setIntervention($this);
        }

        return $this;
    }

    public function removePlage(Plage $plage): static
    {
        if ($this->plages->removeElement($plage)) {
            // set the owning side to null (unless already changed)
            if ($plage->getIntervention() === $this) {
                $plage->setIntervention(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, SuppInter>
     */
    public function getSuppInters(): Collection
    {
        return $this->suppInters;
    }

    public function addSuppInter(SuppInter $suppInter): static
    {
        if (!$this->suppInters->contains($suppInter)) {
            $this->suppInters->add($suppInter);
            $suppInter->setIntervention($this);
        }

        return $this;
    }

    public function removeSuppInter(SuppInter $suppInter): static
    {
        if ($this->suppInters->removeElement($suppInter)) {
            // set the owning side to null (unless already changed)
            if ($suppInter->getIntervention() === $this) {
                $suppInter->setIntervention(null);
            }
        }

        return $this;
    }

    /**
     * Retourne la liste dédupliquée des actions désactivées rattachées à cette
     * intervention (via les SuppInter -> Actions).
     *
     * @return Actions[]
     */
    public function getActionsDesactivees(): array
    {
        $seen = [];
        $out  = [];
        foreach ($this->suppInters as $si) {
            foreach ($si->getActions() as $action) {
                if ($action->isActif() === false) {
                    $aid = $action->getId();
                    if (!isset($seen[$aid])) {
                        $seen[$aid] = true;
                        $out[] = $action;
                    }
                }
            }
        }
        return $out;
    }

    /**
     * Vrai si au moins une action liée à cette intervention est désactivée.
     */
    public function hasActionDesactivee(): bool
    {
        return count($this->getActionsDesactivees()) > 0;
    }


    /** Vrai si la fiche appartient à un contrat désactivé (fiche archivée avec lui). */
    public function isContratDesactive(): bool
    {
        return $this->contrat !== null && !$this->contrat->isActif();
    }

    /** @return string[] */
    public function getElementsSupprimes(): array
    {
        return $this->elementsSupprimes ?? [];
    }

    public function ajouterElementSupprime(string $message): static
    {
        $liste = $this->getElementsSupprimes();
        $liste[] = $message;
        $this->elementsSupprimes = $liste;

        return $this;
    }

    public function viderElementsSupprimes(): static
    {
        $this->elementsSupprimes = null;

        return $this;
    }

    /** @return array<int, array{niveau: string, remplacement: int, message: string, action: ?int}> */
    public function getAlertesRemplacement(): array
    {
        return $this->alertesRemplacement ?? [];
    }

    public function ajouterAlerteRemplacement(string $niveau, int $remplacementId, string $message, ?int $actionId = null): static
    {
        $liste   = $this->getAlertesRemplacement();
        $liste[] = ['niveau' => $niveau, 'remplacement' => $remplacementId, 'message' => $message, 'action' => $actionId];
        $this->alertesRemplacement = $liste;

        return $this;
    }

    /** Retire les alertes laissées par un remplacement donné (ex. quand il est annulé). */
    public function retirerAlertesRemplacement(int $remplacementId): static
    {
        $liste = array_values(array_filter($this->getAlertesRemplacement(), fn (array $a) => (int) $a['remplacement'] !== $remplacementId));
        $this->alertesRemplacement = $liste ?: null;

        return $this;
    }

    public function viderAlertesRemplacement(): static
    {
        $this->alertesRemplacement = null;

        return $this;
    }

    /** Ids des remplacements de produit qui ont laissé une alerte sur la fiche. */
    public function getRemplacementsConcernes(): array
    {
        return array_values(array_unique(array_map(fn (array $a) => (int) $a['remplacement'], $this->getAlertesRemplacement())));
    }

    /**
     * Points à vérifier (voyant orange) : travail fait automatiquement, à contrôler par le moniteur.
     *
     * @return array<int, array{type: string, message: string}>
     */
    public function getVerifications(): array
    {
        $out = [];
        foreach ($this->getAlertesRemplacement() as $a) {
            if (($a['niveau'] ?? '') === 'orange') {
                $out[] = ['type' => 'remplacement_auto', 'message' => $a['message']];
            }
        }

        return $out;
    }

    /** État du voyant : 'archive' (gris), 'rouge', 'orange' ou 'vert'. Le rouge l'emporte sur l'orange. */
    public function getEtatVoyant(): string
    {
        if ($this->isContratDesactive()) {
            return 'archive';
        }
        if ($this->getIncoherences() !== []) {
            return 'rouge';
        }

        return $this->getVerifications() !== [] ? 'orange' : 'vert';
    }

    /** @return ElementSecurite[] éléments de sécurité de la fiche qui ont été désactivés */
    public function getElementsSecuriteDesactives(): array
    {
        return array_values(array_filter($this->elementSecurites->toArray(), fn (ElementSecurite $e) => !$e->isActif()));
    }

    /** @return Vigilance[] vigilances de la fiche qui ont été désactivées */
    public function getVigilancesDesactivees(): array
    {
        $out = [];
        foreach ($this->vigilanceInterventions as $vi) {
            $v = $vi->getVigilance();
            if ($v && !$v->isActif()) {
                $out[] = $v;
            }
        }

        return $out;
    }

    /**
     * Liste des incohérences de la fiche, affichées derrière le voyant rouge.
     * Chaque entrée : ['type' => code, 'message' => texte lisible].
     *
     * @return array<int, array{type: string, message: string}>
     */
    public function getIncoherences(): array
    {
        $out  = [];
        $zone = $this->zonesClient;

        if ($this->suppInters->isEmpty()) {
            $out[] = ['type' => 'sans_support', 'message' => 'La fiche ne contient aucun support.'];
        }

        foreach ($this->suppInters as $si) {
            $support = $si->getSupportClient();
            if (!$support) {
                continue;
            }
            $nom = $support->getTypeSupport()?->getNom() ?? ('support #' . $support->getId());
            if (!$support->isActif()) {
                $out[] = ['type' => 'support_archive', 'message' => sprintf(
                    'Le support « %s » a été retiré de la zone%s mais figure encore sur la fiche.',
                    $nom,
                    $support->getDateArchivage() ? ' le ' . $support->getDateArchivage()->format('d/m/Y') : ''
                )];
            } elseif ($zone && $support->getZonesClient() && $support->getZonesClient()->getId() !== $zone->getId()) {
                $out[] = ['type' => 'support_autre_zone', 'message' => sprintf(
                    'Le support « %s » appartient à la zone « %s », pas à celle de la fiche.',
                    $nom,
                    $support->getZonesClient()->getNom()
                )];
            }
        }

        // Alertes rouges d'un remplacement de produit (elles remplacent le message générique
        // « action désactivée » pour les actions qu'elles expliquent).
        $expliquees = [];
        foreach ($this->getAlertesRemplacement() as $a) {
            if (($a['niveau'] ?? '') === 'rouge') {
                $out[] = ['type' => 'remplacement_produit', 'message' => $a['message']];
                if (!empty($a['action'])) {
                    $expliquees[(int) $a['action']] = true;
                }
            }
        }

        foreach ($this->getActionsDesactivees() as $action) {
            if (isset($expliquees[$action->getId()])) {
                continue;
            }
            $out[] = ['type' => 'action_desactivee', 'message' => sprintf('L\'action « %s » a été désactivée.', $action->getLabel())];
        }

        foreach ($this->getVigilancesDesactivees() as $v) {
            $out[] = ['type' => 'vigilance_desactivee', 'message' => sprintf(
                'La vigilance « %s » a été désactivée%s.',
                $v->getDefinition(),
                $v->getDateDesactivation() ? ' le ' . $v->getDateDesactivation()->format('d/m/Y') : ''
            )];
        }

        foreach ($this->getElementsSecuriteDesactives() as $e) {
            $out[] = ['type' => 'element_securite_desactive', 'message' => sprintf(
                'L\'élément de sécurité « %s » a été désactivé%s.',
                $e->getNom(),
                $e->getDateDesactivation() ? ' le ' . $e->getDateDesactivation()->format('d/m/Y') : ''
            )];
        }

        foreach ($this->getElementsSupprimes() as $message) {
            $out[] = ['type' => 'element_supprime', 'message' => $message];
        }

        if ($zone && $this->contrat && $zone->getSitesClient() && $this->contrat->getSitesClient()
            && $zone->getSitesClient()->getId() !== $this->contrat->getSitesClient()->getId()) {
            $out[] = ['type' => 'contrat_autre_site', 'message' => sprintf(
                'Le contrat « %s » concerne un autre site que la zone « %s ».',
                $this->contrat->getNumero(),
                $zone->getNom()
            )];
        }

        return $out;
    }

    public function getSommaireComplement(): ?string
    {
        return $this->sommaireComplement;
    }

    public function setSommaireComplement(?string $complement): static
    {
        $complement = $complement !== null ? trim($complement) : null;
        $this->sommaireComplement = $complement === '' ? null : $complement;

        return $this;
    }

    public function getSommaireDetail(): ?string
    {
        return $this->sommaireDetail;
    }

    public function setSommaireDetail(?string $detail): static
    {
        $detail = $detail !== null ? trim(str_replace("\r\n", "\n", $detail)) : null;
        $this->sommaireDetail = $detail === '' ? null : $detail;

        return $this;
    }

    /** @return string[] lignes non vides du détail */
    public function getSommaireLignes(): array
    {
        if (!$this->sommaireDetail) {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode("\n", $this->sommaireDetail)), fn ($l) => $l !== ''));
    }

    public function getSommaireOrdre(): ?int
    {
        return $this->sommaireOrdre;
    }

    public function setSommaireOrdre(?int $ordre): static
    {
        $this->sommaireOrdre = $ordre;

        return $this;
    }
}
