<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Compte de connexion. Un adhérent a un compte ROLE_MEMBER relié à sa fiche Member ;
 * les bibliothécaires (ROLE_LIBRARIAN) et administrateurs (ROLE_ADMIN) n'ont pas de fiche adhérent.
 */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
#[UniqueEntity('email')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    public const ROLE_MEMBER = 'ROLE_MEMBER';
    public const ROLE_LIBRARIAN = 'ROLE_LIBRARIAN';
    public const ROLE_ADMIN = 'ROLE_ADMIN';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank, Assert\Email]
    private string $email = '';

    /** @var list<string> */
    #[ORM\Column]
    private array $roles = [];

    #[ORM\Column]
    private string $password = '';

    #[ORM\Column(length: 120)]
    private string $displayName = '';

    /** Site de travail d'un bibliothécaire (pré-sélectionné au guichet). */
    #[ORM\ManyToOne]
    private ?Site $site = null;

    #[ORM\OneToOne(mappedBy: 'user')]
    private ?Member $member = null;

    public function __toString(): string
    {
        return $this->displayName ?: $this->email;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';

        return array_values(array_unique($roles));
    }

    /** @param list<string> $roles */
    public function setRoles(array $roles): static { $this->roles = $roles; return $this; }

    public function eraseCredentials(): void
    {
    }

    public function getId(): ?int { return $this->id; }
    public function getEmail(): string { return $this->email; }
    public function setEmail(string $email): static { $this->email = mb_strtolower(trim($email)); return $this; }
    public function getPassword(): string { return $this->password; }
    public function setPassword(string $password): static { $this->password = $password; return $this; }
    public function getDisplayName(): string { return $this->displayName; }
    public function setDisplayName(string $displayName): static { $this->displayName = $displayName; return $this; }
    public function getSite(): ?Site { return $this->site; }
    public function setSite(?Site $site): static { $this->site = $site; return $this; }
    public function getMember(): ?Member { return $this->member; }
    public function setMember(?Member $member): static { $this->member = $member; return $this; }
}
