<?php

namespace App\Entity;

use App\Repository\ProcedureDocumentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un fichier Word déposé pour une des 3 procédures d'utilisation de l'application.
 * Le plus récent est la version en cours ; les autres restent en historique.
 * Le fichier est rangé hors de public/ par App\Service\ProcedureStockage.
 */
#[ORM\Entity(repositoryClass: ProcedureDocumentRepository::class)]
#[ORM\Table(name: 'procedure_document')]
class ProcedureDocument
{
    /** Niveau => [titre, icône, rôle requis pour lire (null = tout le monde), à qui elle s'adresse]. */
    public const NIVEAUX = [
        'utilisateur' => ['titre' => 'Procédure utilisateur', 'icone' => '👁️', 'role' => null, 'pour' => 'Consulter et imprimer les fiches'],
        'moniteur' => ['titre' => 'Procédure moniteur', 'icone' => '📝', 'role' => 'ROLE_MONITEUR', 'pour' => 'Créer et modifier les fiches'],
        'administrateur' => ['titre' => 'Procédure administrateur', 'icone' => '🔒', 'role' => 'ROLE_ADMIN', 'pour' => 'Gérer les clients, les données et les accès'],
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    private \DateTimeInterface $dateDepot;

    public function __construct(
        #[ORM\Column(length: 20)]
        private string $niveau,
        /** Nom du fichier sur le disque. */
        #[ORM\Column(length: 120)]
        private string $fichier,
        /** Nom d'origine, sur l'ordinateur de la personne qui l'a déposé. */
        #[ORM\Column(length: 255)]
        private string $nomOrigine,
        #[ORM\Column(length: 50, nullable: true)]
        private ?string $deposePar,
        \DateTimeInterface $dateDepot,
    ) {
        $this->dateDepot = $dateDepot;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNiveau(): string
    {
        return $this->niveau;
    }

    public function getFichier(): string
    {
        return $this->fichier;
    }

    public function getNomOrigine(): string
    {
        return $this->nomOrigine;
    }

    public function getDeposePar(): ?string
    {
        return $this->deposePar;
    }

    public function getDateDepot(): \DateTimeInterface
    {
        return $this->dateDepot;
    }
}
