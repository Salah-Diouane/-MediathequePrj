<?php

namespace App\Service\OpenLibrary;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client de l'API publique Open Library (sans clé).
 * - /api/books?bibkeys=ISBN:...&jscmd=data : notices, jusqu'à 50 ISBN par requête
 * - /books/{OLID}.json : pour récupérer la clé de l'œuvre (/works/...)
 */
class OpenLibraryClient
{
    private const BATCH = 40;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(default:openlibrary_default:OPENLIBRARY_BASE_URL)%')] private readonly string $baseUrl = 'https://openlibrary.org',
    ) {
    }

    /**
     * @param list<string> $isbns ISBN-13 normalisés
     * @return array<string, BookData> notices trouvées, indexées par ISBN
     * @throws OpenLibraryException si l'API est injoignable
     */
    public function fetchByIsbns(array $isbns): array
    {
        $found = [];
        foreach (array_chunk($isbns, self::BATCH) as $chunk) {
            $keys = implode(',', array_map(fn ($i) => 'ISBN:' . $i, $chunk));
            try {
                $data = $this->httpClient->request('GET', rtrim($this->baseUrl, '/') . '/api/books', [
                    'query' => ['bibkeys' => $keys, 'format' => 'json', 'jscmd' => 'data'],
                    'timeout' => 15,
                    'headers' => ['User-Agent' => 'MediathequeCatalogue/1.0 (projet de démonstration)'],
                ])->toArray();
            } catch (ExceptionInterface $e) {
                $this->logger->error('Open Library injoignable', ['exception' => $e]);
                throw new OpenLibraryException('Open Library est injoignable pour le moment : ' . $e->getMessage(), 0, $e);
            }
            foreach ($chunk as $isbn) {
                if (isset($data['ISBN:' . $isbn]) && is_array($data['ISBN:' . $isbn])) {
                    $found[$isbn] = $this->map($isbn, $data['ISBN:' . $isbn]);
                }
            }
        }

        return $found;
    }

    private function map(string $isbn, array $d): BookData
    {
        $editionKey = $d['key'] ?? null; // ex. /books/OL58676659M
        $year = null;
        if (!empty($d['publish_date']) && preg_match('/\b(1[4-9]\d{2}|20\d{2})\b/', $d['publish_date'], $m)) {
            $year = (int) $m[1];
        }
        $authors = array_values(array_filter(array_map(fn ($a) => isset($a['name']) ? [
            'name' => trim($a['name']),
            'key' => isset($a['url']) && preg_match('#/authors/(OL\w+A)#', $a['url'], $m) ? '/authors/' . $m[1] : null,
        ] : null, $d['authors'] ?? [])));

        return new BookData(
            isbn: $isbn,
            title: isset($d['title']) ? trim($d['title']) : null,
            subtitle: $d['subtitle'] ?? null,
            authors: $authors,
            publisher: isset($d['publishers'][0]['name']) ? trim($d['publishers'][0]['name']) : null,
            year: $year,
            pages: isset($d['number_of_pages']) ? (int) $d['number_of_pages'] : null,
            coverUrl: $d['cover']['large'] ?? $d['cover']['medium'] ?? null,
            editionKey: $editionKey,
            workKey: $editionKey ? $this->fetchWorkKey($editionKey) : null,
            subjects: array_slice(array_map(fn ($s) => $s['name'] ?? '', $d['subjects'] ?? []), 0, 10),
        );
    }

    /** Clé de l'œuvre : permet de regrouper deux éditions sous la même Work. Facultatif. */
    private function fetchWorkKey(string $editionKey): ?string
    {
        try {
            $book = $this->httpClient->request('GET', rtrim($this->baseUrl, '/') . $editionKey . '.json', ['timeout' => 10])->toArray();

            return $book['works'][0]['key'] ?? null;
        } catch (ExceptionInterface) {
            return null; // l'import continue sans regroupement par clé
        }
    }
}
