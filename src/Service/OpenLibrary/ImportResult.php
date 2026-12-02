<?php

namespace App\Service\OpenLibrary;

use App\Entity\Edition;

final class ImportResult
{
    public const CREATED = 'créée';
    public const EXISTS = 'déjà au catalogue';
    public const NOT_FOUND = 'introuvable';
    public const INVALID = 'ISBN invalide';

    /**
     * @param list<string> $missing champs absents chez Open Library
     * @param array<string, array{catalogue: mixed, openlibrary: mixed}> $differences écarts avec une fiche existante
     */
    public function __construct(
        public readonly string $input,
        public readonly string $status,
        public readonly ?string $isbn = null,
        public readonly ?Edition $edition = null,
        public readonly array $missing = [],
        public readonly array $differences = [],
        public readonly ?string $message = null,
        public readonly bool $newWork = false,
        public readonly int $copiesCreated = 0,
    ) {
    }

    public function isSuccess(): bool
    {
        return $this->status === self::CREATED;
    }
}
