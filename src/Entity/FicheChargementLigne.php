<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Quantité à emporter d'un élément : un nécessaire ou un produit avec son contenant (MEO).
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
        #[ORM\Column(nullable: true)]
        private ?int $quantite,
    ) {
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

    public function getQuantite(): ?int
    {
        return $this->quantite;
    }
}
