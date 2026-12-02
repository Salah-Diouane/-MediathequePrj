<?php

namespace App\Entity;

use App\Repository\LoanRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Prêt d'un exemplaire à un adhérent. Un prêt est « en cours » tant que returnedAt est null.
 */
#[ORM\Entity(repositoryClass: LoanRepository::class)]
#[ORM\Index(columns: ['returned_at'])]
#[ORM\Index(columns: ['due_at'])]
class Loan
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Copy $copy = null;

    #[ORM\ManyToOne(inversedBy: 'loans')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Member $member = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Site $loanSite = null;

    #[ORM\ManyToOne]
    private ?Site $returnSite = null;

    #[ORM\Column]
    private \DateTimeImmutable $loanedAt;

    #[ORM\Column]
    private \DateTimeImmutable $dueAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $returnedAt = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $renewalCount = 0;

    /** Prêt clos par une déclaration de perte (returnedAt est alors renseigné). */
    #[ORM\Column(options: ['default' => false])]
    private bool $lost = false;

    public function __construct(Copy $copy, Member $member, Site $site, \DateTimeImmutable $loanedAt, \DateTimeImmutable $dueAt)
    {
        $this->copy = $copy;
        $this->member = $member;
        $this->loanSite = $site;
        $this->loanedAt = $loanedAt;
        $this->dueAt = $dueAt;
    }

    public function __toString(): string
    {
        return sprintf('%s → %s', $this->copy?->getBarcode(), $this->member?->getFullName());
    }

    public function isActive(): bool
    {
        return $this->returnedAt === null;
    }

    public function isOverdue(\DateTimeInterface $now): bool
    {
        return $this->isActive() && $now > $this->dueAt;
    }

    /** Jours de retard entamés à la date donnée (0 si à l'heure). */
    public function getDaysLate(\DateTimeInterface $at): int
    {
        if ($at <= $this->dueAt) {
            return 0;
        }
        $due = $this->dueAt->setTime(0, 0);
        $day = \DateTimeImmutable::createFromInterface($at)->setTime(0, 0);

        return max(0, (int) $due->diff($day)->days);
    }

    public function getId(): ?int { return $this->id; }
    public function getCopy(): ?Copy { return $this->copy; }
    public function getMember(): ?Member { return $this->member; }
    public function getLoanSite(): ?Site { return $this->loanSite; }
    public function getReturnSite(): ?Site { return $this->returnSite; }
    public function setReturnSite(?Site $site): static { $this->returnSite = $site; return $this; }
    public function getLoanedAt(): \DateTimeImmutable { return $this->loanedAt; }
    public function getDueAt(): \DateTimeImmutable { return $this->dueAt; }
    public function setDueAt(\DateTimeImmutable $dueAt): static { $this->dueAt = $dueAt; return $this; }
    public function getReturnedAt(): ?\DateTimeImmutable { return $this->returnedAt; }
    public function setReturnedAt(?\DateTimeImmutable $returnedAt): static { $this->returnedAt = $returnedAt; return $this; }
    public function getRenewalCount(): int { return $this->renewalCount; }
    public function setRenewalCount(int $n): static { $this->renewalCount = $n; return $this; }
    public function isLost(): bool { return $this->lost; }
    public function setLost(bool $lost): static { $this->lost = $lost; return $this; }
}
