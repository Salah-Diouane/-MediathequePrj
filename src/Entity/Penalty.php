<?php

namespace App\Entity;

use App\Enum\PenaltyType;
use App\Repository\PenaltyRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Somme due par un adhérent (retard, perte, dégradation), en centimes.
 */
#[ORM\Entity(repositoryClass: PenaltyRepository::class)]
class Penalty
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'penalties')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Member $member = null;

    #[ORM\ManyToOne]
    private ?Loan $loan = null;

    #[ORM\Column(length: 20, enumType: PenaltyType::class)]
    private PenaltyType $type;

    #[ORM\Column]
    private int $amount;

    #[ORM\Column(length: 255)]
    private string $label;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    public function __construct(Member $member, PenaltyType $type, int $amount, string $label, \DateTimeImmutable $createdAt, ?Loan $loan = null)
    {
        $this->member = $member;
        $this->type = $type;
        $this->amount = $amount;
        $this->label = $label;
        $this->createdAt = $createdAt;
        $this->loan = $loan;
        $member->getPenalties()->add($this);
    }

    public function __toString(): string
    {
        return sprintf('%s — %.2f €', $this->label, $this->amount / 100);
    }

    public function isPaid(): bool
    {
        return $this->paidAt !== null;
    }

    public function getId(): ?int { return $this->id; }
    public function getMember(): ?Member { return $this->member; }
    public function getLoan(): ?Loan { return $this->loan; }
    public function getType(): PenaltyType { return $this->type; }
    public function getAmount(): int { return $this->amount; }
    public function getLabel(): string { return $this->label; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getPaidAt(): ?\DateTimeImmutable { return $this->paidAt; }
    public function setPaidAt(?\DateTimeImmutable $paidAt): static { $this->paidAt = $paidAt; return $this; }
}
