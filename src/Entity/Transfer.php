<?php

namespace App\Entity;

use App\Enum\TransferReason;
use App\Enum\TransferStatus;
use App\Repository\TransferRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Navette d'un exemplaire d'un site à l'autre.
 */
#[ORM\Entity(repositoryClass: TransferRepository::class)]
class Transfer
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Copy $copy = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Site $fromSite = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Site $toSite = null;

    #[ORM\Column(length: 20, enumType: TransferReason::class)]
    private TransferReason $reason;

    #[ORM\Column(length: 20, enumType: TransferStatus::class)]
    private TransferStatus $status = TransferStatus::EN_COURS;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Reservation $reservation = null;

    #[ORM\Column]
    private \DateTimeImmutable $sentAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $receivedAt = null;

    public function __construct(Copy $copy, Site $from, Site $to, TransferReason $reason, \DateTimeImmutable $sentAt, ?Reservation $reservation = null)
    {
        $this->copy = $copy;
        $this->fromSite = $from;
        $this->toSite = $to;
        $this->reason = $reason;
        $this->sentAt = $sentAt;
        $this->reservation = $reservation;
    }

    public function __toString(): string
    {
        return sprintf('%s : %s → %s', $this->copy?->getBarcode(), $this->fromSite?->getCode(), $this->toSite?->getCode());
    }

    public function getId(): ?int { return $this->id; }
    public function getCopy(): ?Copy { return $this->copy; }
    public function getFromSite(): ?Site { return $this->fromSite; }
    public function getToSite(): ?Site { return $this->toSite; }
    public function getReason(): TransferReason { return $this->reason; }
    public function getStatus(): TransferStatus { return $this->status; }
    public function setStatus(TransferStatus $status): static { $this->status = $status; return $this; }
    public function getReservation(): ?Reservation { return $this->reservation; }
    public function setReservation(?Reservation $r): static { $this->reservation = $r; return $this; }
    public function getSentAt(): \DateTimeImmutable { return $this->sentAt; }
    public function getReceivedAt(): ?\DateTimeImmutable { return $this->receivedAt; }
    public function setReceivedAt(?\DateTimeImmutable $at): static { $this->receivedAt = $at; return $this; }
}
