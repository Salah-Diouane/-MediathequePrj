<?php

namespace App\Service\OpenLibrary;

/**
 * Notice telle que renvoyée par Open Library, avant tout rapprochement avec le catalogue.
 */
final class BookData
{
    /**
     * @param list<array{name: string, key: ?string}> $authors
     * @param list<string> $subjects
     */
    public function __construct(
        public readonly string $isbn,
        public readonly ?string $title,
        public readonly ?string $subtitle,
        public readonly array $authors,
        public readonly ?string $publisher,
        public readonly ?int $year,
        public readonly ?int $pages,
        public readonly ?string $coverUrl,
        public readonly ?string $editionKey,
        public readonly ?string $workKey,
        public readonly array $subjects = [],
    ) {
    }

    /** Champs utiles absents de la notice Open Library. */
    public function missingFields(): array
    {
        return array_keys(array_filter([
            'titre' => !$this->title,
            'auteurs' => !$this->authors,
            'éditeur' => !$this->publisher,
            'année' => !$this->year,
            'pages' => !$this->pages,
            'couverture' => !$this->coverUrl,
        ]));
    }
}
