<?php

namespace App\Entity;

use App\Service\FicheBesoin;
use Doctrine\ORM\Mapping as ORM;

/**
 * Quantité à emporter d'un élément : un nécessaire ou un produit avec son contenant (MEO),
 * et sa déclinaison (taille, contenance) s'il en a.
 * Une ligne existe même sans quantité, pour reconnaître les éléments ajoutés ensuite.
 */
#[ORM\Entity]
#[ORM\Table(name: 'fiche_chargement_ligne')]
class FicheChargementLigne
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?SousConsommable $sousConsommable = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?SousProduit $sousProduit = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'lignes')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private FicheChargement $ficheChargement,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
        private ?Necessaire $necessaire,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
        private ?MeoProduit $meoProduit,
        ?Declinaison $sous,
        #[ORM\Column(nullable: true)]
        private ?int $quantite,
    ) {
        $this->sousConsommable = $sous instanceof SousConsommable ? $sous : null;
        $this->sousProduit = $sous instanceof SousProduit ? $sous : null;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFicheChargement(): FicheChargement
    {
        return $this->ficheChargement;
    }

    public function getNecessaire(): ?Necessaire
    {
        return $this->necessaire;
    }

    public function getMeoProduit(): ?MeoProduit
    {
        return $this->meoProduit;
    }

    public function getSous(): ?Declinaison
    {
        return $this->sousConsommable ?? $this->sousProduit;
    }

    /** Clé de l'élément, voir FicheBesoin::cle(). */
    public function getCle(): string
    {
        return FicheBesoin::cle($this->necessaire, $this->meoProduit, $this->getSous());
    }

    public function getQuantite(): ?int
    {
        return $this->quantite;
    }
}
