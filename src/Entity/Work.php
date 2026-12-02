<?php

namespace App\Entity;

use App\Enum\DocumentType;
use App\Repository\WorkRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Œuvre : la création intellectuelle, indépendamment de ses publications
 * (« Les Misérables », quel que soit l'éditeur ou la traduction).
 */
#[ORM\Entity(repositoryClass: WorkRepository::class)]
#[ORM\Index(columns: ['title'])]
class Work
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $title = '';

    /** Titre original si l'œuvre est traduite (ex. « Nineteen Eighty-Four »). */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $originalTitle = null;

    #[ORM\Column(length: 10, enumType: DocumentType::class)]
    private DocumentType $type = DocumentType::LIVRE;

    #[ORM\Column(length: 5, nullable: true)]
    private ?string $originalLanguage = null;

    #[ORM\Column(nullable: true)]
    private ?int $firstPublicationYear = null;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $genre = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $summary = null;

    #[ORM\Column(length: 40, nullable: true, unique: true)]
    private ?string $openLibraryKey = null;

    /** @var Collection<int, Edition> */
    #[ORM\OneToMany(targetEntity: Edition::class, mappedBy: 'work')]
    private Collection $editions;

    /** @var Collection<int, Contribution> */
    #[ORM\OneToMany(targetEntity: Contribution::class, mappedBy: 'work', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $contributions;

    public function __construct()
    {
        $this->editions = new ArrayCollection();
        $this->contributions = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->title;
    }

    /** Ex. « Goscinny, Uderzo ». */
    public function getCreatorsLabel(): string
    {
        return implode(', ', array_map(fn (Contribution $c) => $c->getContributor()?->getName(), $this->contributions->toArray()));
    }

    public function addContributor(Contributor $contributor, \App\Enum\ContributorRole $role): static
    {
        $c = new Contribution($contributor, $role, $this->contributions->count());
        $c->setWork($this);
        $this->contributions->add($c);

        return $this;
    }

    public function getId(): ?int { return $this->id; }
    public function getTitle(): string { return $this->title; }
    public function setTitle(string $title): static { $this->title = trim($title); return $this; }
    public function getOriginalTitle(): ?string { return $this->originalTitle; }
    public function setOriginalTitle(?string $originalTitle): static { $this->originalTitle = $originalTitle; return $this; }
    public function getType(): DocumentType { return $this->type; }
    public function setType(DocumentType $type): static { $this->type = $type; return $this; }
    public function getOriginalLanguage(): ?string { return $this->originalLanguage; }
    public function setOriginalLanguage(?string $lang): static { $this->originalLanguage = $lang; return $this; }
    public function getFirstPublicationYear(): ?int { return $this->firstPublicationYear; }
    public function setFirstPublicationYear(?int $year): static { $this->firstPublicationYear = $year; return $this; }
    public function getGenre(): ?string { return $this->genre; }
    public function setGenre(?string $genre): static { $this->genre = $genre; return $this; }
    public function getSummary(): ?string { return $this->summary; }
    public function setSummary(?string $summary): static { $this->summary = $summary; return $this; }
    public function getOpenLibraryKey(): ?string { return $this->openLibraryKey; }
    public function setOpenLibraryKey(?string $key): static { $this->openLibraryKey = $key; return $this; }
    /** @return Collection<int, Edition> */
    public function getEditions(): Collection { return $this->editions; }
    /** @return Collection<int, Contribution> */
    public function getContributions(): Collection { return $this->contributions; }
    public function addContribution(Contribution $c): static { if (!$this->contributions->contains($c)) { $c->setWork($this); $this->contributions->add($c); } return $this; }
    public function removeContribution(Contribution $c): static { $this->contributions->removeElement($c); return $this; }
}
