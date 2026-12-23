<?php

namespace App\Entity\Traits;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Comment le fournisseur vend l'article : contenance d'un contenant (« 750 mL »),
 * emballage (« flacon ») et nombre de contenants par colis. Tout est facultatif.
 * Sert aux demandes de devis.
 */
trait ConditionnementTrait
{
    #[ORM\Column(type: 'decimal', precision: 8, scale: 2, nullable: true)]
    #[Assert\Positive(message: 'La contenance doit être un nombre supérieur à 0.')]
    #[Assert\LessThan(1000000, message: 'La contenance est trop grande.')]
    private ?string $contenance = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $contenanceUnite = null;

    /** « bidon », « flacon », « sac »… au singulier. */
    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Length(max: 30, maxMessage: 'L\'emballage fait au plus {{ limit }} caractères.')]
    private ?string $emballage = null;

    /** Nombre de contenants dans un colis. */
    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 1, max: 100000, notInRangeMessage: 'La quantité par colis doit être un nombre entre {{ min }} et {{ max }}.')]
    private ?int $quantiteColis = null;

    public function getContenance(): ?string
    {
        return $this->contenance;
    }

    public function setContenance(string|float|null $contenance): static
    {
        $contenance = $contenance === null || $contenance === '' ? null : number_format((float) $contenance, 2, '.', '');
        // Même valeur : on garde l'ancienne écriture pour ne pas créer de fausse modification.
        $this->contenance = $contenance !== null && $this->contenance !== null && (float) $contenance === (float) $this->contenance ? $this->contenance : $contenance;

        return $this;
    }

    public function getContenanceUnite(): ?string
    {
        return $this->contenanceUnite;
    }

    public function setContenanceUnite(?string $contenanceUnite): static
    {
        $this->contenanceUnite = $contenanceUnite ?: null;

        return $this;
    }

    public function getEmballage(): ?string
    {
        return $this->emballage;
    }

    public function setEmballage(?string $emballage): static
    {
        $this->emballage = trim((string) $emballage) ?: null;

        return $this;
    }

    public function getQuantiteColis(): ?int
    {
        return $this->quantiteColis;
    }

    public function setQuantiteColis(?int $quantiteColis): static
    {
        $this->quantiteColis = $quantiteColis;

        return $this;
    }

    /** « 750 mL », « 2,5 L », ou vide. */
    public function getContenanceAffichee(): string
    {
        if ($this->contenance === null) {
            return '';
        }
        $nombre = rtrim(rtrim(number_format((float) $this->contenance, 2, ',', ' '), '0'), ',');

        return trim($nombre.' '.$this->contenanceUnite);
    }

    /** « 6 flacons », « 1 bidon », ou vide. */
    public function getColisAffiche(): string
    {
        if ($this->quantiteColis === null) {
            return '';
        }
        $emballage = (string) $this->emballage;
        // Pluriel simple : « 6 flacons », mais « 6 tubes PVC » ou « 6 colis » restent tels quels.
        if ($this->quantiteColis > 1 && $emballage !== '' && !preg_match('/[sxz]$|\s/iu', $emballage)) {
            $emballage .= preg_match('/(eau|eu)$/iu', $emballage) ? 'x' : 's';
        }

        return trim($this->quantiteColis.' '.$emballage);
    }

    /** « 750 mL · 6 flacons par colis », ou vide. */
    public function getConditionnementAffiche(): string
    {
        $colis = $this->getColisAffiche();

        return implode(' · ', array_filter([
            trim($this->getContenanceAffichee().($colis === '' && $this->emballage ? ' ('.$this->emballage.')' : '')),
            $colis === '' ? '' : $colis.' par colis',
        ]));
    }

    /** Vide le conditionnement (il est alors porté par les sous-produits ou sous-consommables). */
    public function viderConditionnement(): void
    {
        $this->contenance = $this->contenanceUnite = $this->emballage = $this->quantiteColis = null;
    }
}
