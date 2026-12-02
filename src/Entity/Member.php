<?php

namespace App\Entity;

use App\Repository\MemberRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Adhérent du réseau (inscrit sur un site, valable sur les deux).
 */
#[ORM\Entity(repositoryClass: MemberRepository::class)]
#[ORM\Index(columns: ['last_name'])]
#[UniqueEntity('cardNumber')]
class Member
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** Numéro de carte (scanné au guichet). */
    #[ORM\Column(length: 20, unique: true)]
    #[Assert\NotBlank]
    private string $cardNumber = '';

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank]
    private string $firstName = '';

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank]
    private string $lastName = '';

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email]
    private ?string $email = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $phone = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $birthDate = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?SubscriptionPlan $plan = null;

    /** Site d'inscription, et site de retrait proposé par défaut pour les réservations. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Site $homeSite = null;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $subscriptionStart;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $subscriptionEnd;

    /** Blocage manuel par un bibliothécaire (ex. comportement), en plus des blocages automatiques. */
    #[ORM\Column(options: ['default' => false])]
    private bool $suspended = false;

    #[ORM\OneToOne(inversedBy: 'member', cascade: ['persist'])]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $user = null;

    /** @var Collection<int, Loan> */
    #[ORM\OneToMany(targetEntity: Loan::class, mappedBy: 'member')]
    #[ORM\OrderBy(['loanedAt' => 'DESC'])]
    private Collection $loans;

    /** @var Collection<int, Penalty> */
    #[ORM\OneToMany(targetEntity: Penalty::class, mappedBy: 'member')]
    private Collection $penalties;

    public function __construct()
    {
        $this->loans = new ArrayCollection();
        $this->penalties = new ArrayCollection();
        $this->subscriptionStart = new \DateTimeImmutable('today');
        $this->subscriptionEnd = new \DateTimeImmutable('today +1 year');
    }

    public function __toString(): string
    {
        return sprintf('%s %s (%s)', $this->firstName, $this->lastName, $this->cardNumber);
    }

    public function getFullName(): string
    {
        return $this->firstName . ' ' . $this->lastName;
    }

    public function isSubscriptionValid(\DateTimeInterface $at): bool
    {
        $day = \DateTimeImmutable::createFromInterface($at)->setTime(0, 0);

        return $day >= $this->subscriptionStart && $day <= $this->subscriptionEnd;
    }

    /** Total des pénalités non réglées, en centimes. */
    public function getUnpaidPenaltiesTotal(): int
    {
        $total = 0;
        foreach ($this->penalties as $p) {
            if (!$p->isPaid()) {
                $total += $p->getAmount();
            }
        }

        return $total;
    }

    public function getId(): ?int { return $this->id; }
    public function getCardNumber(): string { return $this->cardNumber; }
    public function setCardNumber(string $cardNumber): static { $this->cardNumber = $cardNumber; return $this; }
    public function getFirstName(): string { return $this->firstName; }
    public function setFirstName(string $firstName): static { $this->firstName = $firstName; return $this; }
    public function getLastName(): string { return $this->lastName; }
    public function setLastName(string $lastName): static { $this->lastName = $lastName; return $this; }
    public function getEmail(): ?string { return $this->email; }
    public function setEmail(?string $email): static { $this->email = $email; return $this; }
    public function getPhone(): ?string { return $this->phone; }
    public function setPhone(?string $phone): static { $this->phone = $phone; return $this; }
    public function getBirthDate(): ?\DateTimeImmutable { return $this->birthDate; }
    public function setBirthDate(?\DateTimeImmutable $birthDate): static { $this->birthDate = $birthDate; return $this; }
    public function getPlan(): ?SubscriptionPlan { return $this->plan; }
    public function setPlan(?SubscriptionPlan $plan): static { $this->plan = $plan; return $this; }
    public function getHomeSite(): ?Site { return $this->homeSite; }
    public function setHomeSite(?Site $homeSite): static { $this->homeSite = $homeSite; return $this; }
    public function getSubscriptionStart(): \DateTimeImmutable { return $this->subscriptionStart; }
    public function setSubscriptionStart(\DateTimeImmutable $d): static { $this->subscriptionStart = $d; return $this; }
    public function getSubscriptionEnd(): \DateTimeImmutable { return $this->subscriptionEnd; }
    public function setSubscriptionEnd(\DateTimeImmutable $d): static { $this->subscriptionEnd = $d; return $this; }
    public function isSuspended(): bool { return $this->suspended; }
    public function setSuspended(bool $suspended): static { $this->suspended = $suspended; return $this; }
    public function getUser(): ?User { return $this->user; }
    public function setUser(?User $user): static { $this->user = $user; $user?->setMember($this); return $this; }
    /** @return Collection<int, Loan> */
    public function getLoans(): Collection { return $this->loans; }
    /** @return Collection<int, Penalty> */
    public function getPenalties(): Collection { return $this->penalties; }
}
