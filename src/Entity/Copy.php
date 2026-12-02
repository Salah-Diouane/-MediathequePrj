<?php

namespace App\Entity;

use App\Enum\CopyStatus;
use App\Repository\CopyRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Exemplaire physique d'une édition, identifié par son code-barres.
 * homeSite = site propriétaire ; currentSite = où il se trouve (ou vers où il voyage).
 */
#[ORM\Entity(repositoryClass: CopyRepository::class)]
#[ORM\Table(name: 'copy')]
#[ORM\Index(columns: ['status'])]
#[UniqueEntity('barcode')]
class Copy
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'copies')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Edition $edition = null;

    #[ORM\Column(length: 20, unique: true)]
    #[Assert\NotBlank]
    private string $barcode = '';

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Site $homeSite = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Site $currentSite = null;

    #[ORM\Column(length: 20, enumType: CopyStatus::class)]
    private CopyStatus $status = CopyStatus::DISPONIBLE;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $shelfMark = null;

    /** Prix de remplacement en centimes (facturé en cas de perte). */
    #[ORM\Column(options: ['default' => 0])]
    #[Assert\PositiveOrZero]
    private int $replacementCost = 0;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $acquiredAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $note = null;

    /** Verrou optimiste : deux guichets ne peuvent pas modifier le même exemplaire en même temps. */
    #[ORM\Version]
    #[ORM\Column(type: 'integer')]
    private int $version = 1;

    public function __toString(): string
    {
        return sprintf('%s — %s', $this->barcode, $this->edition?->getDisplayTitle());
    }

    public function isAvailableAt(Site $site): bool
    {
        return $this->status === CopyStatus::DISPONIBLE && $this->currentSite?->getId() === $site->getId();
    }

    public function getId(): ?int { return $this->id; }
    public function getEdition(): ?Edition { return $this->edition; }
    public function setEdition(?Edition $edition): static { $this->edition = $edition; return $this; }
    public function getBarcode(): string { return $this->barcode; }
    public function setBarcode(string $barcode): static { $this->barcode = $barcode; return $this; }
    public function getHomeSite(): ?Site { return $this->homeSite; }
    public function setHomeSite(?Site $site): static { $this->homeSite = $site; $this->currentSite ??= $site; return $this; }
    public function getCurrentSite(): ?Site { return $this->currentSite; }
    public function setCurrentSite(?Site $site): static { $this->currentSite = $site; return $this; }
    public function getStatus(): CopyStatus { return $this->status; }
    public function setStatus(CopyStatus $status): static { $this->status = $status; return $this; }
    public function getShelfMark(): ?string { return $this->shelfMark; }
    public function setShelfMark(?string $shelfMark): static { $this->shelfMark = $shelfMark; return $this; }
    public function getReplacementCost(): int { return $this->replacementCost; }
    public function setReplacementCost(int $cents): static { $this->replacementCost = $cents; return $this; }
    public function getAcquiredAt(): ?\DateTimeImmutable { return $this->acquiredAt; }
    public function setAcquiredAt(?\DateTimeImmutable $acquiredAt): static { $this->acquiredAt = $acquiredAt; return $this; }
    public function getNote(): ?string { return $this->note; }
    public function setNote(?string $note): static { $this->note = $note; return $this; }
    public function getVersion(): int { return $this->version; }
}
