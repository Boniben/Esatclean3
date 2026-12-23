<?php

namespace App\Entity;

use App\Repository\FicheChargementRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Fiche des besoins au chargement enregistrée pour une prestation (un contrat, un jour, une
 * demi-journée) : fiches d'intervention retenues et quantité à emporter de chaque élément.
 * Passe « à revoir » (orange) quand les besoins changent, voir App\Service\SuiviChargement.
 */
#[ORM\Entity(repositoryClass: FicheChargementRepository::class)]
#[ORM\Table(name: 'fiche_chargement')]
class FicheChargement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** « matin » ou « apres-midi » (constantes de App\Service\FicheBesoin). */
    #[ORM\Column(length: 10)]
    private string $periode;

    #[ORM\Column(type: Types::TIME_MUTABLE)]
    private \DateTimeInterface $heureDebut;

    #[ORM\Column(type: Types::TIME_MUTABLE)]
    private \DateTimeInterface $heureFin;

    #[ORM\Column(options: ['default' => false])]
    private bool $aRevoir = false;

    /** Ce qui a changé depuis l'enregistrement des quantités (une raison par ligne). */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $raisons = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $modifieeLe = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private \DateTimeInterface $valideeLe;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'validee_par_id', nullable: true, onDelete: 'SET NULL')]
    private ?User $valideePar = null;

    /** @var Collection<int, FicheChargementIntervention> */
    #[ORM\OneToMany(targetEntity: FicheChargementIntervention::class, mappedBy: 'ficheChargement', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $interventions;

    /** @var Collection<int, FicheChargementLigne> */
    #[ORM\OneToMany(targetEntity: FicheChargementLigne::class, mappedBy: 'ficheChargement', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $lignes;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Contrat $contrat,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        private JourDeLaSemaine $jourDeLaSemaine,
        string $periode,
    ) {
        $this->periode = $periode;
        $this->interventions = new ArrayCollection();
        $this->lignes = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getContrat(): Contrat
    {
        return $this->contrat;
    }

    public function getJourDeLaSemaine(): JourDeLaSemaine
    {
        return $this->jourDeLaSemaine;
    }

    public function getPeriode(): string
    {
        return $this->periode;
    }

    public function getHeureDebut(): \DateTimeInterface
    {
        return $this->heureDebut;
    }

    public function getHeureFin(): \DateTimeInterface
    {
        return $this->heureFin;
    }

    public function isARevoir(): bool
    {
        return $this->aRevoir;
    }

    /** @return list<string> */
    public function getRaisons(): array
    {
        return $this->raisons ? explode("\n", $this->raisons) : [];
    }

    public function getModifieeLe(): ?\DateTimeInterface
    {
        return $this->modifieeLe;
    }

    public function getValideeLe(): \DateTimeInterface
    {
        return $this->valideeLe;
    }

    public function getValideePar(): ?User
    {
        return $this->valideePar;
    }

    /** @return Collection<int, FicheChargementIntervention> */
    public function getInterventions(): Collection
    {
        return $this->interventions;
    }

    /** @return Collection<int, FicheChargementLigne> */
    public function getLignes(): Collection
    {
        return $this->lignes;
    }

    /**
     * Passe la fiche en orange en gardant toutes les raisons depuis le dernier enregistrement.
     *
     * @param list<string> $raisons
     */
    public function signalerARevoir(array $raisons): void
    {
        $toutes = array_values(array_unique([...$this->getRaisons(), ...$raisons]));
        if ($this->aRevoir && $toutes === $this->getRaisons()) {
            return;
        }
        $this->aRevoir = true;
        $this->raisons = implode("\n", $toutes);
        $this->modifieeLe = new \DateTime();
    }

    /** Les quantités viennent d'être enregistrées : la fiche n'est plus à revoir. */
    public function valider(string $debut, string $fin, ?User $par): void
    {
        $this->heureDebut = new \DateTime($debut);
        $this->heureFin = new \DateTime($fin);
        $this->aRevoir = false;
        $this->raisons = null;
        $this->modifieeLe = null;
        $this->valideeLe = new \DateTime();
        $this->valideePar = $par;
    }
}
