<?php

namespace App\Entity;

use App\Repository\SommaireRubriqueRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Rubrique fixe du sommaire des contrats (A, B, C… : la lettre suit la position).
 * Une seule rubrique « liste des zones » : c'est sous elle que s'affichent les fiches.
 */
#[ORM\Entity(repositoryClass: SommaireRubriqueRepository::class)]
class SommaireRubrique
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 150)]
    private ?string $titre = null;

    #[ORM\Column]
    private int $position = 0;

    #[ORM\Column]
    private bool $listeZones = false;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitre(): ?string
    {
        return $this->titre;
    }

    public function setTitre(string $titre): static
    {
        $this->titre = trim($titre);

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function isListeZones(): bool
    {
        return $this->listeZones;
    }

    public function setListeZones(bool $listeZones): static
    {
        $this->listeZones = $listeZones;

        return $this;
    }
}
