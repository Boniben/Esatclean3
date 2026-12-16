<?php

namespace App\Entity;

use App\Repository\RemplacementProduitRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Journal d'un remplacement de produit (changement de fournisseur).
 *
 * - statut « brouillon » : l'assistant est en cours, rien n'a changé dans l'application ;
 *   les choix de chaque étape sont gardés dans $choix.
 * - statut « valide » : le remplacement a été appliqué ; $correspondances garde
 *   ancienne MEO → nouvelle, ancienne action → nouvelle, lignes de fiche rebranchées,
 *   éléments désactivés… (sert à l'historique et à l'annulation).
 * - statut « annule » : remplacement annulé.
 */
#[ORM\Entity(repositoryClass: RemplacementProduitRepository::class)]
#[ORM\Index(name: 'IDX_REMPL_ANCIEN', columns: ['ancien_produit_id'])]
#[ORM\Index(name: 'IDX_REMPL_NOUVEAU', columns: ['nouveau_produit_id'])]
class RemplacementProduit
{
    public const BROUILLON = 'brouillon';
    public const VALIDE    = 'valide';
    public const ANNULE    = 'annule';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Produit::class)]
    #[ORM\JoinColumn(name: 'ancien_produit_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Produit $ancienProduit = null;

    #[ORM\ManyToOne(targetEntity: Produit::class)]
    #[ORM\JoinColumn(name: 'nouveau_produit_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Produit $nouveauProduit = null;

    /** Libellés figés au moment du remplacement (restent lisibles si un produit est supprimé). */
    #[ORM\Column(length: 255)]
    private string $ancienLibelle = '';

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $nouveauLibelle = null;

    #[ORM\Column(length: 20)]
    private string $statut = self::BROUILLON;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $auteur = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private \DateTimeInterface $dateCreation;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $dateValidation = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $choix = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $correspondances = null;

    public function __construct(Produit $ancien, ?string $auteur = null)
    {
        $this->ancienProduit = $ancien;
        $this->ancienLibelle = $ancien->getLibelle();
        $this->auteur        = $auteur;
        $this->dateCreation  = new \DateTime();
    }

    public function getId(): ?int { return $this->id; }

    public function getAncienProduit(): ?Produit { return $this->ancienProduit; }

    public function getNouveauProduit(): ?Produit { return $this->nouveauProduit; }

    public function setNouveauProduit(?Produit $p): static
    {
        $this->nouveauProduit = $p;
        $this->nouveauLibelle = $p?->getLibelle();
        return $this;
    }

    public function getAncienLibelle(): string { return $this->ancienLibelle; }

    public function getNouveauLibelle(): ?string { return $this->nouveauLibelle; }

    public function getStatut(): string { return $this->statut; }

    public function setStatut(string $statut): static { $this->statut = $statut; return $this; }

    public function isBrouillon(): bool { return $this->statut === self::BROUILLON; }

    public function isValide(): bool { return $this->statut === self::VALIDE; }

    public function getAuteur(): ?string { return $this->auteur; }

    public function getDateCreation(): \DateTimeInterface { return $this->dateCreation; }

    public function getDateValidation(): ?\DateTimeInterface { return $this->dateValidation; }

    public function setDateValidation(?\DateTimeInterface $d): static { $this->dateValidation = $d; return $this; }

    public function getChoix(): array { return $this->choix ?? []; }

    public function setChoix(array $choix): static { $this->choix = $choix; return $this; }

    public function getCorrespondances(): array { return $this->correspondances ?? []; }

    public function setCorrespondances(?array $c): static { $this->correspondances = $c; return $this; }

    /** Étape atteinte dans l'assistant (1 à 4). */
    public function getEtape(): int { return (int) ($this->getChoix()['etape'] ?? 1); }

    /** Libellé court « P.07 → P.21 » pour les filtres et les messages. */
    public function getLibelleCourt(): string
    {
        $code = fn (?string $lib) => $lib ? explode(' - ', $lib)[0] : '?';
        return $code($this->ancienLibelle) . ' → ' . $code($this->nouveauLibelle ?? ($this->getChoix()['code'] ?? null));
    }
}
