<?php

namespace App\Entity;

use App\Enum\ContributorRole;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Lien Contributeur <-> (Œuvre XOR Édition) avec un rôle et un ordre d'affichage.
 * Auteurs/scénaristes/réalisateurs sont rattachés à l'œuvre ; traducteurs,
 * illustrateurs, préfaciers à l'édition (cf. docs/DECISIONS.md).
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_contribution_work', columns: ['work_id', 'contributor_id', 'role'])]
#[ORM\UniqueConstraint(name: 'uniq_contribution_edition', columns: ['edition_id', 'contributor_id', 'role'])]
class Contribution
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'contributions')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Work $work = null;

    #[ORM\ManyToOne(inversedBy: 'contributions')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Edition $edition = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Contributor $contributor = null;

    #[ORM\Column(length: 20, enumType: ContributorRole::class)]
    private ContributorRole $role = ContributorRole::AUTEUR;

    #[ORM\Column(options: ['default' => 0])]
    private int $position = 0;

    public function __construct(?Contributor $contributor = null, ContributorRole $role = ContributorRole::AUTEUR, int $position = 0)
    {
        $this->contributor = $contributor;
        $this->role = $role;
        $this->position = $position;
    }

    #[Assert\Callback]
    public function validateTarget(ExecutionContextInterface $context): void
    {
        if (($this->work === null) === ($this->edition === null)) {
            $context->buildViolation('Une contribution porte soit sur une œuvre, soit sur une édition.')->addViolation();
        }
    }

    public function __toString(): string
    {
        return sprintf('%s (%s)', $this->contributor?->getName() ?? '?', $this->role->label());
    }

    public function getId(): ?int { return $this->id; }
    public function getWork(): ?Work { return $this->work; }
    public function setWork(?Work $work): static { $this->work = $work; return $this; }
    public function getEdition(): ?Edition { return $this->edition; }
    public function setEdition(?Edition $edition): static { $this->edition = $edition; return $this; }
    public function getContributor(): ?Contributor { return $this->contributor; }
    public function setContributor(?Contributor $contributor): static { $this->contributor = $contributor; return $this; }
    public function getRole(): ContributorRole { return $this->role; }
    public function setRole(ContributorRole $role): static { $this->role = $role; return $this; }
    public function getPosition(): int { return $this->position; }
    public function setPosition(int $position): static { $this->position = $position; return $this; }
}
