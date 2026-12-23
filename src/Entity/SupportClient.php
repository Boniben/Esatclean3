<?php

namespace App\Entity;

use App\Repository\SupportClientRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SupportClientRepository::class)]
class SupportClient
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'supportsClient')]
    private ?ZonesClient $zonesClient = null;

    #[ORM\ManyToOne(inversedBy: 'supportClients')]
    #[ORM\JoinColumn(nullable: false)]
    private ?TypeSupport $typeSupport = null;

    /**
     * @var Collection<int, SuppInter>
     */
    #[ORM\OneToMany(targetEntity: SuppInter::class, mappedBy: 'supportClient')]
    private Collection $suppInters;

    /**
     * Un support « supprimé » de sa zone alors qu'il est utilisé dans des fiches
     * est archivé (actif = false) pour que ces fiches gardent la trace
     * et soient signalées comme incohérentes.
     */
    #[ORM\Column(options: ['default' => true])]
    private bool $actif = true;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTime $dateArchivage = null;

    #[ORM\Column(type: 'decimal', precision: 8, scale: 2, options: ['default' => '1.00'])]
    private string $valeur = '1.00';

    /**
     * Unité dans laquelle la valeur a été comptée, null si le support n'a jamais été compté.
     * Si l'administrateur change l'unité du type, la valeur n'a plus de sens : le support
     * redevient « à compter », sans perdre la valeur si l'unité est remise comme avant.
     */
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $uniteComptee = null;

    public function __construct()
    {
        $this->suppInters = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getZonesClient(): ?ZonesClient
    {
        return $this->zonesClient;
    }

    public function setZonesClient(?ZonesClient $zonesClient): static
    {
        $this->zonesClient = $zonesClient;

        return $this;
    }

    public function getTypeSupport(): ?TypeSupport
    {
        return $this->typeSupport;
    }

    public function setTypeSupport(?TypeSupport $typeSupport): static
    {
        $this->typeSupport = $typeSupport;

        return $this;
    }

    /**
     * @return Collection<int, SuppInter>
     */
    public function getSuppInters(): Collection
    {
        return $this->suppInters;
    }

    public function addSuppInter(SuppInter $suppInter): static
    {
        if (!$this->suppInters->contains($suppInter)) {
            $this->suppInters->add($suppInter);
            $suppInter->setSupportClient($this);
        }

        return $this;
    }

    public function removeSuppInter(SuppInter $suppInter): static
    {
        if ($this->suppInters->removeElement($suppInter)) {
            // set the owning side to null (unless already changed)
            if ($suppInter->getSupportClient() === $this) {
                $suppInter->setSupportClient(null);
            }
        }

        return $this;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }

    public function isCompte(): bool
    {
        return $this->uniteComptee !== null && $this->uniteComptee === $this->typeSupport?->getUnite();
    }

    /** Nombre ou surface du support : 1 tant qu'il n'a pas été compté. */
    public function getValeur(): float
    {
        return $this->isCompte() ? (float) $this->valeur : 1.0;
    }

    /** Enregistre une valeur comptée, dans l'unité actuelle du type de support. */
    public function compter(float $valeur): static
    {
        $this->valeur = number_format($valeur, 2, '.', '');
        $this->uniteComptee = $this->typeSupport?->getUnite();

        return $this;
    }

    public function getLibelleValeur(): string
    {
        $texte = str_replace('.', ',', (string) $this->getValeur());

        return $this->typeSupport?->getUnite() === TypeSupport::UNITE_SURFACE ? $texte.' m²' : $texte;
    }

    /**
     * Lit une valeur saisie : nombre entier, ou surface (« 20 », « 12,5 » ou « 5x4 »).
     * Retourne null si elle n'est pas valable. Mêmes règles que compter_supports_controller.js.
     */
    public static function lireValeur(string $saisie, string $unite): ?float
    {
        $surface = $unite === TypeSupport::UNITE_SURFACE;
        $morceaux = array_map('trim', preg_split('/[x×*]/iu', str_replace(',', '.', $saisie)) ?: []);
        if (!$morceaux || count($morceaux) > ($surface ? 2 : 1)) {
            return null;
        }
        $valeur = 1.0;
        foreach ($morceaux as $morceau) {
            if (!preg_match('/^\d+(\.\d+)?$/D', $morceau)) {
                return null;
            }
            $valeur *= (float) $morceau;
        }
        $valeur = round($valeur, 2);
        if ($valeur <= 0 || $valeur > 999999.99 || (!$surface && floor($valeur) !== $valeur)) {
            return null;
        }

        return $valeur;
    }

    public function getDateArchivage(): ?\DateTime
    {
        return $this->dateArchivage;
    }

    public function setDateArchivage(?\DateTime $dateArchivage): static
    {
        $this->dateArchivage = $dateArchivage;

        return $this;
    }
}
