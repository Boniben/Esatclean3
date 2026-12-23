<?php

namespace App\Entity;

use App\Entity\Traits\ConditionnementTrait;
use App\Entity\Traits\DeclinaisonsCascadeTrait;
use App\Repository\ProduitRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ProduitRepository::class)]
#[UniqueEntity(fields: ['code'], message: 'Ce code est déjà utilisé par un autre produit.')]
class Produit
{
    use ConditionnementTrait;
    use DeclinaisonsCascadeTrait;

    /** Dossier des photos, sous public/. */
    public const DOSSIER_PHOTO = 'PhotoProduit';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 200)]
    private ?string $nom = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $couleur = null;

    #[ORM\Column(length: 10)]
    private ?string $code = null;

    /**
     * @var Collection<int, MeoProduit>
     */
    #[ORM\OneToMany(targetEntity: MeoProduit::class, mappedBy: 'produit')]
    private Collection $meoProduits;

    #[ORM\Column]
    private ?bool $actif = true;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $dateDesactivation = null;

    /** Produit qui a remplacé celui-ci (assistant « Remplacer un produit »). */
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'remplace_par_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Produit $remplacePar = null;

    /** Photo du produit : fichier public/PhotoProduit/<code>.png (ou .jpg). */
    #[ORM\Column(length: 50, nullable: true)]
    private ?string $photo = null;

    #[ORM\Column(length: 25, nullable: true)]
    #[Assert\Length(max: 25, maxMessage: 'La référence client fait au plus {{ limit }} caractères.')]
    private ?string $referenceClient = null;

    #[ORM\Column(type: 'decimal', precision: 4, scale: 2, nullable: true)]
    #[Assert\Range(min: 0, max: 14, notInRangeMessage: 'Le pH doit être compris entre {{ min }} et {{ max }}.')]
    private ?string $ph = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 500, maxMessage: 'Les précisions d\'utilisation font au plus {{ limit }} caractères (environ 3 lignes).')]
    private ?string $precisionsUtilisation = null;

    /** @var Collection<int, Fournisseur> 0 à 3 fournisseurs */
    #[ORM\ManyToMany(targetEntity: Fournisseur::class, inversedBy: 'produits')]
    #[ORM\JoinTable(name: 'produit_fournisseur')]
    #[ORM\JoinColumn(name: 'produit_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'fournisseur_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[Assert\Count(max: 3, maxMessage: 'Un produit a au plus {{ limit }} fournisseurs.')]
    private Collection $fournisseurs;

    #[ORM\ManyToOne(targetEntity: SurfaceApplication::class, inversedBy: 'produits')]
    #[ORM\JoinColumn(name: 'surface_application_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?SurfaceApplication $surfaceApplication = null;

    /** Temps de contact du produit (facultatif). */
    #[ORM\ManyToOne(targetEntity: TempsContact::class)]
    #[ORM\JoinColumn(name: 'temps_contact_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?TempsContact $tempsContact = null;

    /** @var Collection<int, Necessaire> tâches cochées « action chimique » */
    #[ORM\ManyToMany(targetEntity: Necessaire::class)]
    #[ORM\JoinTable(name: 'produit_action_chimique')]
    #[ORM\JoinColumn(name: 'produit_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'necessaire_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Collection $actionsChimiques;

    /** @var Collection<int, Temperature> */
    #[ORM\ManyToMany(targetEntity: Temperature::class, inversedBy: 'produits')]
    #[ORM\JoinTable(name: 'produit_temperature')]
    #[ORM\JoinColumn(name: 'produit_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'temperature_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Collection $temperatures;

    /**
     * Déclinaisons du produit (contenances…). Dès qu'il y en a une active, la référence,
     * le fournisseur et le conditionnement sont portés par elles.
     *
     * @var Collection<int, SousProduit>
     */
    #[ORM\OneToMany(targetEntity: SousProduit::class, mappedBy: 'produit', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['numero' => 'ASC'])]
    #[Assert\Valid]
    private Collection $sousProduits;

    public function __construct()
    {
        $this->sousProduits = new ArrayCollection();
        $this->meoProduits = new ArrayCollection();
        $this->actionsChimiques = new ArrayCollection();
        $this->temperatures = new ArrayCollection();
        $this->fournisseurs = new ArrayCollection();
    }

    /** @return Collection<int, SousProduit> */
    public function getDeclinaisons(): Collection
    {
        return $this->sousProduits;
    }

    /** @return list<SousProduit> */
    public function getDeclinaisonsActives(): array
    {
        return $this->getSousProduitsActifs();
    }

    /** @return Collection<int, SousProduit> */
    public function getSousProduits(): Collection
    {
        return $this->sousProduits;
    }

    /** @return list<SousProduit> */
    public function getSousProduitsActifs(): array
    {
        return array_values(array_filter($this->sousProduits->toArray(), fn (SousProduit $s) => $s->isActif()));
    }

    public function addSousProduit(SousProduit $sous): static
    {
        if (!$this->sousProduits->contains($sous)) {
            $this->sousProduits->add($sous);
            $sous->setProduit($this);
        }

        return $this;
    }

    /** Le produit reste renseigné sur la ligne retirée : son code sert encore pendant la suppression. */
    public function removeSousProduit(SousProduit $sous): static
    {
        $this->sousProduits->removeElement($sous);

        return $this;
    }

    public function getPrecisionsUtilisation(): ?string
    {
        return $this->precisionsUtilisation;
    }

    public function setPrecisionsUtilisation(?string $precisionsUtilisation): static
    {
        $this->precisionsUtilisation = $precisionsUtilisation !== null && trim($precisionsUtilisation) !== '' ? trim($precisionsUtilisation) : null;

        return $this;
    }

    /** @return Collection<int, Fournisseur> */
    public function getFournisseurs(): Collection
    {
        return $this->fournisseurs;
    }

    public function addFournisseur(Fournisseur $fournisseur): static
    {
        if (!$this->fournisseurs->contains($fournisseur)) {
            $this->fournisseurs->add($fournisseur);
        }

        return $this;
    }

    public function removeFournisseur(Fournisseur $fournisseur): static
    {
        $this->fournisseurs->removeElement($fournisseur);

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

    public function getSurfaceApplication(): ?SurfaceApplication
    {
        return $this->surfaceApplication;
    }

    public function setSurfaceApplication(?SurfaceApplication $surfaceApplication): static
    {
        $this->surfaceApplication = $surfaceApplication;

        return $this;
    }

    public function getPhoto(): ?string
    {
        return $this->photo;
    }

    public function setPhoto(?string $photo): static
    {
        $this->photo = $photo;

        return $this;
    }

    /** Nom du fichier photo d'après le code (ex. « P.07.png »), sans caractère gênant. */
    public static function nomFichierPhoto(string $code, string $extension): string
    {
        $base = preg_replace('/[^A-Za-z0-9._-]/', '_', trim($code)) ?: 'produit';

        return $base.'.'.strtolower($extension);
    }

    public function getReferenceClient(): ?string
    {
        return $this->referenceClient;
    }

    public function setReferenceClient(?string $referenceClient): static
    {
        $this->referenceClient = $referenceClient !== null && trim($referenceClient) !== '' ? trim($referenceClient) : null;

        return $this;
    }

    public function getPh(): ?string
    {
        return $this->ph;
    }

    public function setPh(string|float|null $ph): static
    {
        $this->ph = $ph === null || $ph === '' ? null : (string) $ph;

        return $this;
    }

    /** pH affiché à la française, sans zéros inutiles (ex. « 7,5 »). */
    public function getPhAffiche(): ?string
    {
        if ($this->ph === null) {
            return null;
        }
        $txt = rtrim(rtrim(number_format((float) $this->ph, 2, ',', ''), '0'), ',');

        return $txt;
    }

    /** @return Collection<int, Necessaire> */
    public function getActionsChimiques(): Collection
    {
        return $this->actionsChimiques;
    }

    public function addActionChimique(Necessaire $actionChimique): static
    {
        if (!$this->actionsChimiques->contains($actionChimique)) {
            $this->actionsChimiques->add($actionChimique);
        }

        return $this;
    }

    public function removeActionChimique(Necessaire $actionChimique): static
    {
        $this->actionsChimiques->removeElement($actionChimique);

        return $this;
    }

    /** Utilisé par le formulaire (le nom « actionsChimiques » ne se met pas au singulier tout seul). */
    public function setActionsChimiques(iterable $actionsChimiques): static
    {
        foreach ($this->actionsChimiques->toArray() as $a) {
            if (!in_array($a, is_array($actionsChimiques) ? $actionsChimiques : iterator_to_array($actionsChimiques), true)) {
                $this->removeActionChimique($a);
            }
        }
        foreach ($actionsChimiques as $a) {
            $this->addActionChimique($a);
        }

        return $this;
    }

    /** @return Collection<int, Temperature> */
    public function getTemperatures(): Collection
    {
        return $this->temperatures;
    }

    public function addTemperature(Temperature $temperature): static
    {
        if (!$this->temperatures->contains($temperature)) {
            $this->temperatures->add($temperature);
        }

        return $this;
    }

    public function removeTemperature(Temperature $temperature): static
    {
        $this->temperatures->removeElement($temperature);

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

    public function getRemplacePar(): ?Produit
    {
        return $this->remplacePar;
    }

    public function setRemplacePar(?Produit $remplacePar): static
    {
        $this->remplacePar = $remplacePar;
        return $this;
    }

    /** « P.07 - Nom du produit » */
    public function getLibelle(): string
    {
        return trim(($this->code ?? '') . ' - ' . ($this->nom ?? ''), ' -');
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

    public function getCouleur(): ?string
    {
        return $this->couleur;
    }

    public function setCouleur(?string $couleur): static
    {
        $this->couleur = $couleur;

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
     * @return Collection<int, MeoProduit>
     */
    public function getMeoProduits(): Collection
    {
        return $this->meoProduits;
    }

    public function addMeoProduit(MeoProduit $meoProduit): static
    {
        if (!$this->meoProduits->contains($meoProduit)) {
            $this->meoProduits->add($meoProduit);
            $meoProduit->setProduit($this);
        }

        return $this;
    }

    public function removeMeoProduit(MeoProduit $meoProduit): static
    {
        if ($this->meoProduits->removeElement($meoProduit)) {
            // set the owning side to null (unless already changed)
            if ($meoProduit->getProduit() === $this) {
                $meoProduit->setProduit(null);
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

    /** Nombre de données qui utilisent encore cet élément (bloque la suppression définitive). */
    public function getNbUtilisations(): int
    {
        return $this->meoProduits->count();
    }

    public function getLibelleUtilisations(): string
    {
        return "MEO produit";
    }

    /** Sans MEO produit active, le produit ne peut servir ni dans une action ni dans une fiche. */
    public function isSansMeo(): bool
    {
        return $this->code !== 'P.00' && !$this->meoProduits->exists(fn ($i, MeoProduit $m) => $m->isActif() !== false);
    }
}
