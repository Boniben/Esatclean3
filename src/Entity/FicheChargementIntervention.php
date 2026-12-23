<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Une fiche d'intervention de la prestation, telle qu'elle était à l'enregistrement des quantités. */
#[ORM\Entity]
#[ORM\Table(name: 'fiche_chargement_intervention')]
class FicheChargementIntervention
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'interventions')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private FicheChargement $ficheChargement,
        /** Vide si la fiche d'intervention a été supprimée depuis. */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
        private ?Intervention $intervention,
        #[ORM\Column(length: 255)]
        private string $zone,
        #[ORM\Column]
        private bool $retenue,
        /** Résumé des horaires, travailleurs et actions : s'il change, les besoins ont pu changer. */
        #[ORM\Column(length: 40)]
        private string $empreinte,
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

    public function getIntervention(): ?Intervention
    {
        return $this->intervention;
    }

    public function getZone(): string
    {
        return $this->zone;
    }

    public function isRetenue(): bool
    {
        return $this->retenue;
    }

    public function getEmpreinte(): string
    {
        return $this->empreinte;
    }
}
