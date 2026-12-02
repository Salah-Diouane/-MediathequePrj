<?php

namespace App\Entity;

use App\Repository\SubscriptionPlanRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Formule d'abonnement : fixe les droits de l'adhérent (nombre de prêts,
 * durée, prolongations, réservations) et le tarif des pénalités.
 */
#[ORM\Entity(repositoryClass: SubscriptionPlanRepository::class)]
class SubscriptionPlan
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 60, unique: true)]
    #[Assert\NotBlank]
    private string $name = '';

    #[ORM\Column]
    #[Assert\Positive]
    private int $maxLoans = 5;

    #[ORM\Column]
    #[Assert\Positive]
    private int $loanDurationDays = 21;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $maxRenewals = 1;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $maxReservations = 3;

    /** Cotisation annuelle en centimes. */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $annualFee = 0;

    /** Pénalité par jour de retard et par document, en centimes. */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $dailyLateFee = 20;

    /** Plafond de la pénalité de retard par prêt, en centimes. */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $lateFeeCap = 1000;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    public function __toString(): string
    {
        return $this->name;
    }

    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function setName(string $name): static { $this->name = $name; return $this; }
    public function getMaxLoans(): int { return $this->maxLoans; }
    public function setMaxLoans(int $v): static { $this->maxLoans = $v; return $this; }
    public function getLoanDurationDays(): int { return $this->loanDurationDays; }
    public function setLoanDurationDays(int $v): static { $this->loanDurationDays = $v; return $this; }
    public function getMaxRenewals(): int { return $this->maxRenewals; }
    public function setMaxRenewals(int $v): static { $this->maxRenewals = $v; return $this; }
    public function getMaxReservations(): int { return $this->maxReservations; }
    public function setMaxReservations(int $v): static { $this->maxReservations = $v; return $this; }
    public function getAnnualFee(): int { return $this->annualFee; }
    public function setAnnualFee(int $v): static { $this->annualFee = $v; return $this; }
    public function getDailyLateFee(): int { return $this->dailyLateFee; }
    public function setDailyLateFee(int $v): static { $this->dailyLateFee = $v; return $this; }
    public function getLateFeeCap(): int { return $this->lateFeeCap; }
    public function setLateFeeCap(int $v): static { $this->lateFeeCap = $v; return $this; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): static { $this->active = $active; return $this; }
}
