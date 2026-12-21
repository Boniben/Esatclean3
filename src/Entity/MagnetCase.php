<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Une case d'un magnet : une largeur en cm, un fond facultatif (picto, photo, couleur)
 * et jusqu'à 3 textes facultatifs placés en haut, au milieu et en bas.
 * Les valeurs de fond / texte sont des codes (voir App\Service\MagnetDonnees).
 */
#[ORM\Entity]
class MagnetCase
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'cases')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Magnet $magnet = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $position = 0;

    /** Largeur en cm (ex. 4.25). */
    #[ORM\Column(type: 'decimal', precision: 5, scale: 2)]
    #[Assert\NotBlank(message: 'La largeur est obligatoire.')]
    #[Assert\Range(min: 0.2, max: 28, notInRangeMessage: 'La largeur doit être comprise entre {{ min }} et {{ max }} cm.')]
    private ?string $largeur = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $fond = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $texteHaut = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $texteMilieu = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $texteBas = null;

    /** Texte saisi quand l'emplacement affiche « Texte libre ». */
    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $libreHaut = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $libreMilieu = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    private ?string $libreBas = null;

    /** Taille du texte en points ; vide = s'adapte à la case. */
    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\Range(min: 4, max: 200)]
    private ?int $tailleHaut = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\Range(min: 4, max: 200)]
    private ?int $tailleMilieu = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\Range(min: 4, max: 200)]
    private ?int $tailleBas = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMagnet(): ?Magnet
    {
        return $this->magnet;
    }

    public function setMagnet(?Magnet $magnet): static
    {
        $this->magnet = $magnet;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int|string|null $position): static
    {
        $this->position = (int) $position;

        return $this;
    }

    public function getLargeur(): ?string
    {
        return $this->largeur;
    }

    public function setLargeur(string|float|null $largeur): static
    {
        $this->largeur = $largeur === null || $largeur === '' ? null : (string) $largeur;

        return $this;
    }

    public function getFond(): ?string
    {
        return $this->fond;
    }

    public function setFond(?string $fond): static
    {
        $this->fond = $fond ?: null;

        return $this;
    }

    public function getTexteHaut(): ?string
    {
        return $this->texteHaut;
    }

    public function setTexteHaut(?string $texte): static
    {
        $this->texteHaut = $texte ?: null;

        return $this;
    }

    public function getTexteMilieu(): ?string
    {
        return $this->texteMilieu;
    }

    public function setTexteMilieu(?string $texte): static
    {
        $this->texteMilieu = $texte ?: null;

        return $this;
    }

    public function getTexteBas(): ?string
    {
        return $this->texteBas;
    }

    public function setTexteBas(?string $texte): static
    {
        $this->texteBas = $texte ?: null;

        return $this;
    }

    public function getTailleHaut(): ?int
    {
        return $this->tailleHaut;
    }

    public function setTailleHaut(?int $taille): static
    {
        $this->tailleHaut = $taille;

        return $this;
    }

    public function getTailleMilieu(): ?int
    {
        return $this->tailleMilieu;
    }

    public function setTailleMilieu(?int $taille): static
    {
        $this->tailleMilieu = $taille;

        return $this;
    }

    public function getTailleBas(): ?int
    {
        return $this->tailleBas;
    }

    public function setTailleBas(?int $taille): static
    {
        $this->tailleBas = $taille;

        return $this;
    }

    public function getLibreHaut(): ?string
    {
        return $this->libreHaut;
    }

    public function setLibreHaut(?string $libre): static
    {
        $this->libreHaut = $libre === '' ? null : $libre;

        return $this;
    }

    public function getLibreMilieu(): ?string
    {
        return $this->libreMilieu;
    }

    public function setLibreMilieu(?string $libre): static
    {
        $this->libreMilieu = $libre === '' ? null : $libre;

        return $this;
    }

    public function getLibreBas(): ?string
    {
        return $this->libreBas;
    }

    public function setLibreBas(?string $libre): static
    {
        $this->libreBas = $libre === '' ? null : $libre;

        return $this;
    }

    /**
     * Les 3 emplacements de texte, dans l'ordre haut / milieu / bas.
     *
     * @return array<string, array{donnee: ?string, taille: ?int, libre: ?string}>
     */
    public function getTextes(): array
    {
        return [
            'haut' => ['donnee' => $this->texteHaut, 'taille' => $this->tailleHaut, 'libre' => $this->libreHaut],
            'milieu' => ['donnee' => $this->texteMilieu, 'taille' => $this->tailleMilieu, 'libre' => $this->libreMilieu],
            'bas' => ['donnee' => $this->texteBas, 'taille' => $this->tailleBas, 'libre' => $this->libreBas],
        ];
    }
}
