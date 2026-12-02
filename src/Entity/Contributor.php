<?php

namespace App\Entity;

use App\Repository\ContributorRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Personne physique ou morale ayant contribué à une œuvre ou une édition
 * (auteur, traducteur, illustrateur, réalisateur...). Le rôle est porté par Contribution.
 */
#[ORM\Entity(repositoryClass: ContributorRepository::class)]
#[ORM\Index(columns: ['name'])]
class Contributor
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** Nom d'affichage, ex. « Victor Hugo ». */
    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    private string $name = '';

    #[ORM\Column(nullable: true)]
    private ?int $birthYear = null;

    /** Identifiant Open Library (ex. /authors/OL19677A) pour dédoublonner à l'import. */
    #[ORM\Column(length: 40, nullable: true, unique: true)]
    private ?string $openLibraryKey = null;

    public function __toString(): string
    {
        return $this->name;
    }

    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function setName(string $name): static { $this->name = trim($name); return $this; }
    public function getBirthYear(): ?int { return $this->birthYear; }
    public function setBirthYear(?int $birthYear): static { $this->birthYear = $birthYear; return $this; }
    public function getOpenLibraryKey(): ?string { return $this->openLibraryKey; }
    public function setOpenLibraryKey(?string $key): static { $this->openLibraryKey = $key; return $this; }
}
