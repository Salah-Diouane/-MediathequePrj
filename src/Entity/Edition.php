<?php

namespace App\Entity;

use App\Repository\EditionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Édition (manifestation) d'une œuvre : un éditeur, une année, un ISBN, une langue.
 * C'est le « document » que l'on cherche au catalogue et que l'on réserve.
 */
#[ORM\Entity(repositoryClass: EditionRepository::class)]
#[UniqueEntity('isbn', message: 'Cet ISBN existe déjà au catalogue.')]
class Edition
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'editions')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Work $work = null;

    /** Titre de cette édition s'il diffère de l'œuvre (traduction, sous-titre). */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $title = null;

    /** ISBN-13 normalisé (sans tirets). Null pour les DVD sans ISBN. */
    #[ORM\Column(length: 13, nullable: true, unique: true)]
    private ?string $isbn = null;

    /** EAN/code-barres commercial pour les DVD. */
    #[ORM\Column(length: 13, nullable: true)]
    private ?string $ean = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $publisher = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 1450, max: 2100)]
    private ?int $publicationYear = null;

    #[ORM\Column(length: 5, options: ['default' => 'fre'])]
    private string $language = 'fre';

    #[ORM\Column(nullable: true)]
    private ?int $pageCount = null;

    /** Durée en minutes (DVD). */
    #[ORM\Column(nullable: true)]
    private ?int $duration = null;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $collectionName = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $coverUrl = null;

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $openLibraryKey = null;

    /** Champs manquants signalés lors d'un import Open Library, à compléter par un bibliothécaire. */
    #[ORM\Column(type: 'json')]
    private array $missingFields = [];

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, Contribution> */
    #[ORM\OneToMany(targetEntity: Contribution::class, mappedBy: 'edition', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $contributions;

    /** @var Collection<int, Copy> */
    #[ORM\OneToMany(targetEntity: Copy::class, mappedBy: 'edition')]
    private Collection $copies;

    public function __construct()
    {
        $this->contributions = new ArrayCollection();
        $this->copies = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function __toString(): string
    {
        $s = $this->getDisplayTitle();
        if ($this->publisher) {
            $s .= ' — ' . $this->publisher;
        }
        if ($this->publicationYear) {
            $s .= ' (' . $this->publicationYear . ')';
        }

        return $s;
    }

    public function getDisplayTitle(): string
    {
        return $this->title ?: (string) $this->work?->getTitle();
    }

    public function addContributor(Contributor $contributor, \App\Enum\ContributorRole $role): static
    {
        $c = new Contribution($contributor, $role, $this->contributions->count());
        $c->setEdition($this);
        $this->contributions->add($c);

        return $this;
    }

    public function needsReview(): bool
    {
        return $this->missingFields !== [];
    }

    public function getId(): ?int { return $this->id; }
    public function getWork(): ?Work { return $this->work; }
    public function setWork(?Work $work): static { $this->work = $work; return $this; }
    public function getTitle(): ?string { return $this->title; }
    public function setTitle(?string $title): static { $this->title = $title; return $this; }
    public function getIsbn(): ?string { return $this->isbn; }
    public function setIsbn(?string $isbn): static { $this->isbn = $isbn ? preg_replace('/[^0-9X]/i', '', $isbn) : null; return $this; }
    public function getEan(): ?string { return $this->ean; }
    public function setEan(?string $ean): static { $this->ean = $ean; return $this; }
    public function getPublisher(): ?string { return $this->publisher; }
    public function setPublisher(?string $publisher): static { $this->publisher = $publisher; return $this; }
    public function getPublicationYear(): ?int { return $this->publicationYear; }
    public function setPublicationYear(?int $year): static { $this->publicationYear = $year; return $this; }
    public function getLanguage(): string { return $this->language; }
    public function setLanguage(string $language): static { $this->language = $language; return $this; }
    public function getPageCount(): ?int { return $this->pageCount; }
    public function setPageCount(?int $pageCount): static { $this->pageCount = $pageCount; return $this; }
    public function getDuration(): ?int { return $this->duration; }
    public function setDuration(?int $duration): static { $this->duration = $duration; return $this; }
    public function getCollectionName(): ?string { return $this->collectionName; }
    public function setCollectionName(?string $collectionName): static { $this->collectionName = $collectionName; return $this; }
    public function getCoverUrl(): ?string { return $this->coverUrl; }
    public function setCoverUrl(?string $coverUrl): static { $this->coverUrl = $coverUrl; return $this; }
    public function getOpenLibraryKey(): ?string { return $this->openLibraryKey; }
    public function setOpenLibraryKey(?string $key): static { $this->openLibraryKey = $key; return $this; }
    public function getMissingFields(): array { return $this->missingFields; }
    public function setMissingFields(array $fields): static { $this->missingFields = array_values($fields); return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function setCreatedAt(\DateTimeImmutable $createdAt): static { $this->createdAt = $createdAt; return $this; }
    /** @return Collection<int, Contribution> */
    public function getContributions(): Collection { return $this->contributions; }
    public function addContribution(Contribution $c): static { if (!$this->contributions->contains($c)) { $c->setEdition($this); $this->contributions->add($c); } return $this; }
    public function removeContribution(Contribution $c): static { $this->contributions->removeElement($c); return $this; }
    /** @return Collection<int, Copy> */
    public function getCopies(): Collection { return $this->copies; }
}
