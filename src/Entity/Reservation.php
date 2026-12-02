<?php

namespace App\Entity;

use App\Enum\ReservationStatus;
use App\Repository\ReservationRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Réservation d'une édition (n'importe quel exemplaire, quel que soit son site).
 * La file d'attente est ordonnée par createdAt (premier arrivé, premier servi).
 */
#[ORM\Entity(repositoryClass: ReservationRepository::class)]
#[ORM\Index(columns: ['status', 'created_at'])]
class Reservation
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Member $member = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Edition $edition = null;

    /** Site où l'adhérent viendra retirer le document. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Site $pickupSite = null;

    #[ORM\Column(length: 20, enumType: ReservationStatus::class)]
    private ReservationStatus $status = ReservationStatus::EN_ATTENTE;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** Exemplaire attribué (dès qu'il part en transit ou est mis de côté). */
    #[ORM\ManyToOne]
    private ?Copy $assignedCopy = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $readyAt = null;

    /** Fin de la mise de côté : passé ce délai, la réservation expire. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $holdUntil = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    public function __construct(Member $member, Edition $edition, Site $pickupSite, \DateTimeImmutable $createdAt)
    {
        $this->member = $member;
        $this->edition = $edition;
        $this->pickupSite = $pickupSite;
        $this->createdAt = $createdAt;
    }

    public function __toString(): string
    {
        return sprintf('%s — %s', $this->edition?->getDisplayTitle(), $this->member?->getFullName());
    }

    public function close(ReservationStatus $status, \DateTimeImmutable $at): void
    {
        $this->status = $status;
        $this->closedAt = $at;
    }

    public function getId(): ?int { return $this->id; }
    public function getMember(): ?Member { return $this->member; }
    public function getEdition(): ?Edition { return $this->edition; }
    public function getPickupSite(): ?Site { return $this->pickupSite; }
    public function setPickupSite(Site $site): static { $this->pickupSite = $site; return $this; }
    public function getStatus(): ReservationStatus { return $this->status; }
    public function setStatus(ReservationStatus $status): static { $this->status = $status; return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getAssignedCopy(): ?Copy { return $this->assignedCopy; }
    public function setAssignedCopy(?Copy $copy): static { $this->assignedCopy = $copy; return $this; }
    public function getReadyAt(): ?\DateTimeImmutable { return $this->readyAt; }
    public function setReadyAt(?\DateTimeImmutable $readyAt): static { $this->readyAt = $readyAt; return $this; }
    public function getHoldUntil(): ?\DateTimeImmutable { return $this->holdUntil; }
    public function setHoldUntil(?\DateTimeImmutable $holdUntil): static { $this->holdUntil = $holdUntil; return $this; }
    public function getClosedAt(): ?\DateTimeImmutable { return $this->closedAt; }
}
