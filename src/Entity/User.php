<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_IDENTIFIER_IDENTIFIANT', fields: ['identifiant'])]
#[UniqueEntity(fields: ['identifiant'], message: 'Cet identifiant est déjà utilisé.')]
#[UniqueEntity(fields: ['redacteur'], message: 'Ce rédacteur est déjà relié à un autre compte.', ignoreNull: true)]
class User implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public const ROLE_MONITEUR = 'ROLE_MONITEUR';
    public const ROLE_ADMIN = 'ROLE_ADMIN';

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank(message: "L'identifiant est obligatoire.")]
    #[Assert\Length(min: 2, max: 50)]
    #[Assert\Regex(pattern: '/^[a-zA-Z0-9._-]+$/', message: 'Lettres, chiffres, point, tiret ou underscore uniquement (pas d\'espace).')]
    private ?string $identifiant = null;

    /**
     * Un compte désactivé ne peut plus se connecter (voir App\Security\UserChecker),
     * mais reste en base pour conserver le lien avec son rédacteur.
     */
    #[ORM\Column(options: ['default' => true])]
    private bool $actif = true;

    /**
     * Rédacteur (initiales) associé au compte : utilisé pour signer les fiches.
     */
    #[ORM\OneToOne(inversedBy: 'user')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Redacteur $redacteur = null;

    /**
     * @var list<string> The user roles
     */
    #[ORM\Column]
    private array $roles = [];

    /**
     * @var string The hashed password
     */
    #[ORM\Column]
    private ?string $password = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIdentifiant(): ?string
    {
        return $this->identifiant;
    }

    public function setIdentifiant(string $identifiant): static
    {
        $this->identifiant = trim($identifiant);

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

    public function getRedacteur(): ?Redacteur
    {
        return $this->redacteur;
    }

    public function setRedacteur(?Redacteur $redacteur): static
    {
        $this->redacteur = $redacteur;

        return $this;
    }

    public function isAdmin(): bool
    {
        return in_array(self::ROLE_ADMIN, $this->roles, true);
    }

    /**
     * Libellé lisible du rôle principal, pour l'affichage.
     */
    public function getRoleLibelle(): string
    {
        if ($this->isAdmin()) {
            return 'Administrateur';
        }
        if (in_array(self::ROLE_MONITEUR, $this->roles, true)) {
            return 'Créateur de fiches';
        }

        return 'Aucun droit';
    }

    /**
     * A visual identifier that represents this user.
     *
     * @see UserInterface
     */
    public function getUserIdentifier(): string
    {
        return (string) $this->identifiant;
    }

    /**
     * @see UserInterface
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        // guarantee every user at least has ROLE_USER
        $roles[] = 'ROLE_USER';

        return array_unique($roles);
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    /**
     * Appelé à chaque requête avec l'utilisateur rechargé depuis la base :
     * si le compte a été désactivé, ou ses rôles / mot de passe modifiés,
     * la session est invalidée et la personne est déconnectée immédiatement.
     */
    public function isEqualTo(UserInterface $user): bool
    {
        if (!$user instanceof self) {
            return false;
        }

        return $user->isActif()
            && $this->identifiant === $user->getIdentifiant()
            && $this->password === $user->getPassword()
            && $this->getRoles() == $user->getRoles();
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
        // @deprecated, to be removed when upgrading to Symfony 8
    }
}
