<?php

namespace App\Entity;

use App\Repository\ModeleDevisRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** Modèle unique des demandes de devis : coordonnées de l'ESAT et fin du titre (une seule ligne en base). */
#[ORM\Entity(repositoryClass: ModeleDevisRepository::class)]
class ModeleDevis
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100, maxMessage: '{{ limit }} caractères maximum.')]
    private ?string $nom = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100, maxMessage: '{{ limit }} caractères maximum.')]
    private ?string $service = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 300, maxMessage: '{{ limit }} caractères maximum.')]
    private ?string $adresse = null;

    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Length(max: 30, maxMessage: '{{ limit }} caractères maximum.')]
    private ?string $telephone = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email(message: 'Cette adresse email n\'est pas valide.')]
    #[Assert\Length(max: 180, maxMessage: '{{ limit }} caractères maximum.')]
    private ?string $email = null;

    /** Fin du titre : « DEMANDE DE DEVIS « PRODUITS » ENTRETIEN DES LOCAUX ». */
    #[ORM\Column(length: 80, nullable: true)]
    #[Assert\Length(max: 80, maxMessage: '{{ limit }} caractères maximum.')]
    private ?string $objet = 'Entretien des locaux';

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(?string $nom): static
    {
        $this->nom = trim((string) $nom) ?: null;

        return $this;
    }

    public function getService(): ?string
    {
        return $this->service;
    }

    public function setService(?string $service): static
    {
        $this->service = trim((string) $service) ?: null;

        return $this;
    }

    public function getAdresse(): ?string
    {
        return $this->adresse;
    }

    public function setAdresse(?string $adresse): static
    {
        $this->adresse = trim((string) $adresse) ?: null;

        return $this;
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(?string $telephone): static
    {
        $this->telephone = trim((string) $telephone) ?: null;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = trim((string) $email) ?: null;

        return $this;
    }

    public function getObjet(): ?string
    {
        return $this->objet;
    }

    public function setObjet(?string $objet): static
    {
        $this->objet = trim((string) $objet) ?: null;

        return $this;
    }
}
