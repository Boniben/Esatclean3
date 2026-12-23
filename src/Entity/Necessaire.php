<?php

namespace App\Entity;

use App\Entity\Traits\ConditionnementTrait;
use App\Entity\Traits\DeclinaisonsCascadeTrait;
use App\Repository\NecessaireRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: NecessaireRepository::class)]
// Le picto est rangé sous le nom du code : deux nécessaires ne peuvent pas partager un code.
#[UniqueEntity(fields: ['code'], message: 'Ce code est déjà utilisé par un autre nécessaire.')]
class Necessaire
{
    /** Conditionnement : ne concerne que le type Consommable. */
    use ConditionnementTrait;
    use DeclinaisonsCascadeTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 200)]
    private ?string $nom = null;

    #[ORM\Column(length: 50)]
    private ?string $code = null;

    /**
     * @var Collection<int, Actions>
     */
    #[ORM\ManyToMany(targetEntity: Actions::class, mappedBy: 'necessaire')]
    private Collection $actions;

    #[ORM\ManyToOne(inversedBy: 'necessaires')]
    #[ORM\JoinColumn(nullable: false)]
    private ?TypeNecessaire $type_necessaire = null;

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    private ?bool $actif = true;

    /** Tâche qui est une action chimique : proposée dans les produits (ne concerne que le type Tâche). */
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $actionChimique = false;

    /** Matériel mécanisé (machine) ou non (ne concerne que le type Matériel). */
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $mecanise = false;

    /** Référence client du consommable (ne concerne que le type Consommable). */
    #[ORM\Column(length: 25, nullable: true)]
    #[Assert\Length(max: 25, maxMessage: 'La référence client fait au plus {{ limit }} caractères.')]
    private ?string $referenceClient = null;

    /** Fournisseur du consommable (ne concerne que le type Consommable). */
    #[ORM\ManyToOne(inversedBy: 'consommables')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Fournisseur $fournisseur = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $dateDesactivation = null;

    /** Texte de la fiche du lexique : « Définition ESAT de l'objectif » (tâche) ou « Précisions si nécessaire ». */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $precisions = null;

    /**
     * Déclinaisons du consommable (tailles…), ne concerne que le type Consommable.
     * Dès qu'il y en a une active, la référence et le fournisseur sont portés par elles.
     *
     * @var Collection<int, SousConsommable>
     */
    #[ORM\OneToMany(targetEntity: SousConsommable::class, mappedBy: 'necessaire', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['numero' => 'ASC'])]
    #[Assert\Valid]
    private Collection $sousConsommables;

    public function __construct()
    {
        $this->sousConsommables = new ArrayCollection();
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

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = $code;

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
            $action->addNecessaire($this);
        }

        return $this;
    }

    public function removeAction(Actions $action): static
    {
        if ($this->actions->removeElement($action)) {
            $action->removeNecessaire($this);
        }

        return $this;
    }

    public function isActionChimique(): bool
    {
        return $this->actionChimique;
    }

    public function setActionChimique(bool $actionChimique): static
    {
        $this->actionChimique = $actionChimique;

        return $this;
    }

    public function isMecanise(): bool
    {
        return $this->mecanise;
    }

    public function setMecanise(bool $mecanise): static
    {
        $this->mecanise = $mecanise;

        return $this;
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

    /** @return Collection<int, SousConsommable> */
    public function getDeclinaisons(): Collection
    {
        return $this->sousConsommables;
    }

    /** @return list<SousConsommable> */
    public function getDeclinaisonsActives(): array
    {
        return $this->getSousConsommablesActifs();
    }

    /** @return Collection<int, SousConsommable> */
    public function getSousConsommables(): Collection
    {
        return $this->sousConsommables;
    }

    /** @return list<SousConsommable> */
    public function getSousConsommablesActifs(): array
    {
        return array_values(array_filter($this->sousConsommables->toArray(), fn (SousConsommable $s) => $s->isActif()));
    }

    public function addSousConsommable(SousConsommable $sous): static
    {
        if (!$this->sousConsommables->contains($sous)) {
            $this->sousConsommables->add($sous);
            $sous->setNecessaire($this);
        }

        return $this;
    }

    /** Le consommable reste renseigné sur la ligne retirée : son code sert encore pendant la suppression. */
    public function removeSousConsommable(SousConsommable $sous): static
    {
        $this->sousConsommables->removeElement($sous);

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

    /** Vrai pour un nécessaire de type « Consommable ». */
    public function isConsommable(): bool
    {
        $nom = mb_strtolower((string) $this->type_necessaire?->getNom());

        return in_array($nom, ['consommable', 'consommables'], true);
    }

    /** Vrai pour un nécessaire de type « Matériel ». */
    public function isMateriel(): bool
    {
        $nom = mb_strtolower((string) $this->type_necessaire?->getNom());

        return in_array($nom, ['matériel', 'materiel', 'matériels', 'materiels'], true);
    }

    /** Vrai pour un nécessaire de type « Tâche ». */
    public function isTache(): bool
    {
        $nom = mb_strtolower((string) $this->type_necessaire?->getNom());

        return in_array($nom, ['tâche', 'tache', 'tâches', 'taches'], true);
    }

    /** Les supports n'ont pas de picto. */
    public function isSupport(): bool
    {
        $nom = mb_strtolower((string) $this->type_necessaire?->getNom());

        return in_array($nom, ['support', 'supports'], true);
    }

    public function getTypeNecessaire(): ?TypeNecessaire
    {
        return $this->type_necessaire;
    }

    public function setTypeNecessaire(?TypeNecessaire $type_necessaire): static
    {
        $this->type_necessaire = $type_necessaire;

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
     * Nom du fichier picto dans public/PictoNecessairePNG :
     * « CODE.png », ou « _CODE.png » pour un consommable.
     */
    public function getPictoFichier(): ?string
    {
        if (!$this->code) {
            return null;
        }
        $consommable = $this->type_necessaire && mb_strtolower((string) $this->type_necessaire->getNom()) === 'consommable';
        return ($consommable ? '_' : '') . $this->code . '.png';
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

    public function getPrecisions(): ?string
    {
        return $this->precisions;
    }

    public function setPrecisions(?string $precisions): static
    {
        $this->precisions = $precisions !== null && trim($precisions) !== '' ? trim($precisions) : null;

        return $this;
    }
}
