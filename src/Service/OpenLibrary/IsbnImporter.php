<?php

namespace App\Service\OpenLibrary;

use App\Entity\Contributor;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Site;
use App\Entity\Work;
use App\Enum\ContributorRole;
use App\Enum\DocumentType;
use App\Repository\ContributorRepository;
use App\Repository\CopyRepository;
use App\Repository\EditionRepository;
use App\Repository\WorkRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Création de fiches à partir d'ISBN via Open Library, à l'unité ou par lot.
 *
 * Règles (cf. docs/DECISIONS.md) :
 * - ISBN invalide : rejeté sans appel réseau ;
 * - ISBN déjà au catalogue : rien n'est écrasé, les écarts sont listés pour arbitrage ;
 * - notice incomplète : fiche créée quand même si le titre est connu, champs manquants signalés ;
 * - l'œuvre est retrouvée par clé Open Library, sinon par titre + auteur, sinon créée.
 */
class IsbnImporter
{
    public function __construct(
        private readonly OpenLibraryClient $client,
        private readonly EntityManagerInterface $em,
        private readonly EditionRepository $editions,
        private readonly WorkRepository $works,
        private readonly ContributorRepository $contributors,
        private readonly CopyRepository $copies,
    ) {
    }

    /**
     * @param list<string> $inputs saisies brutes
     * @return list<ImportResult>
     */
    public function import(array $inputs, ?Site $site = null, int $copiesPerTitle = 0): array
    {
        $results = [];
        $toFetch = [];
        foreach ($inputs as $input) {
            $isbn = Isbn::normalize($input);
            if (!$isbn) {
                $results[$input] = new ImportResult($input, ImportResult::INVALID, message: 'Clé de contrôle ou longueur incorrecte.');
                continue;
            }
            if ($existing = $this->editions->findOneBy(['isbn' => $isbn])) {
                $results[$input] = ['existing' => $existing, 'isbn' => $isbn];
            } else {
                $results[$input] = ['isbn' => $isbn];
            }
            $toFetch[] = $isbn;
        }

        $data = $toFetch ? $this->client->fetchByIsbns(array_values(array_unique($toFetch))) : [];

        foreach ($results as $input => $pending) {
            if ($pending instanceof ImportResult) {
                continue;
            }
            $isbn = $pending['isbn'];
            $book = $data[$isbn] ?? null;
            if (isset($pending['existing'])) {
                $results[$input] = new ImportResult($input, ImportResult::EXISTS, $isbn, $pending['existing'],
                    differences: $book ? $this->diff($pending['existing'], $book) : [],
                    message: $book ? null : 'Absent d\'Open Library : fiche locale conservée.');
                continue;
            }
            if (!$book || !$book->title) {
                $results[$input] = new ImportResult($input, ImportResult::NOT_FOUND, $isbn, message: 'Aucune notice exploitable : saisie manuelle nécessaire.');
                continue;
            }
            $results[$input] = $this->create($input, $book, $site, $copiesPerTitle);
        }
        $this->em->flush();

        return array_values($results);
    }

    /**
     * Applique à une fiche existante les valeurs Open Library choisies par le bibliothécaire.
     *
     * @param list<string> $fields parmi publisher, year, pages, cover
     */
    public function applyDifferences(Edition $edition, array $fields): int
    {
        $book = $this->client->fetchByIsbns([$edition->getIsbn()])[$edition->getIsbn()] ?? null;
        if (!$book) {
            return 0;
        }
        $applied = 0;
        foreach ($fields as $f) {
            match ($f) {
                'publisher' => $book->publisher && $edition->setPublisher($book->publisher),
                'year' => $book->year && $edition->setPublicationYear($book->year),
                'pages' => $book->pages && $edition->setPageCount($book->pages),
                'cover' => $book->coverUrl && $edition->setCoverUrl($book->coverUrl),
                default => null,
            };
            ++$applied;
        }
        $edition->setMissingFields(array_values(array_diff($edition->getMissingFields(), $this->labels($fields))));
        $this->em->flush();

        return $applied;
    }

    private function create(string $input, BookData $book, ?Site $site, int $copiesPerTitle): ImportResult
    {
        [$work, $isNew] = $this->findOrCreateWork($book);
        $edition = (new Edition())
            ->setWork($work)
            ->setIsbn($book->isbn)
            ->setTitle($this->normalizeTitle($book->title) !== $this->normalizeTitle($work->getTitle()) ? $book->title : null)
            ->setPublisher($book->publisher)
            ->setPublicationYear($book->year)
            ->setPageCount($book->pages)
            ->setCoverUrl($book->coverUrl)
            ->setOpenLibraryKey($book->editionKey)
            ->setMissingFields($book->missingFields());
        $this->em->persist($edition);

        $created = 0;
        if ($site && $copiesPerTitle > 0) {
            for ($i = 0; $i < $copiesPerTitle; ++$i) {
                $copy = (new Copy())->setEdition($edition)->setHomeSite($site)
                    ->setBarcode($this->nextBarcode($site))
                    ->setAcquiredAt(new \DateTimeImmutable('today'));
                $edition->getCopies()->add($copy);
                $this->em->persist($copy);
                $this->em->flush(); // le code-barres suivant dépend de celui-ci
                ++$created;
            }
        }

        return new ImportResult($input, ImportResult::CREATED, $book->isbn, $edition, missing: $book->missingFields(), newWork: $isNew, copiesCreated: $created);
    }

    /** @return array{Work, bool} */
    private function findOrCreateWork(BookData $book): array
    {
        if ($book->workKey && $work = $this->works->findOneBy(['openLibraryKey' => $book->workKey])) {
            return [$work, false];
        }
        // Rapprochement titre + premier auteur, titres normalisés (casse, accents, apostrophes ’/')
        $firstAuthor = $book->authors[0]['name'] ?? null;
        $candidates = $firstAuthor
            ? $this->works->createQueryBuilder('w')->join('w.contributions', 'c')->join('c.contributor', 'p')
                ->where('p.name = :n')->setParameter('n', $firstAuthor)->getQuery()->getResult()
            : $this->works->findBy(['title' => $book->title]);
        $wanted = $this->normalizeTitle($book->title);
        foreach ($candidates as $candidate) {
            $titles = array_filter([$candidate->getTitle(), $candidate->getOriginalTitle()]);
            if (in_array($wanted, array_map(fn ($t) => $this->normalizeTitle($t), $titles), true)) {
                if ($book->workKey && !$candidate->getOpenLibraryKey()) {
                    $candidate->setOpenLibraryKey($book->workKey);
                }

                return [$candidate, false];
            }
        }

        $work = (new Work())->setTitle($book->title)->setType($this->guessType($book))
            ->setFirstPublicationYear($book->year)->setOpenLibraryKey($book->workKey);
        foreach ($book->authors as $a) {
            $work->addContributor($this->findOrCreateContributor($a['name'], $a['key']), ContributorRole::AUTEUR);
        }
        $this->em->persist($work);

        return [$work, true];
    }

    private function findOrCreateContributor(string $name, ?string $key): Contributor
    {
        $c = ($key ? $this->contributors->findOneBy(['openLibraryKey' => $key]) : null)
            ?? $this->contributors->findOneBy(['name' => $name]);
        if (!$c) {
            $c = (new Contributor())->setName($name);
            $this->em->persist($c);
        }
        if ($key && !$c->getOpenLibraryKey()) {
            $c->setOpenLibraryKey($key);
        }

        return $c;
    }

    /** @return array<string, array{catalogue: mixed, openlibrary: mixed}> */
    private function diff(Edition $e, BookData $b): array
    {
        $pairs = [
            'title' => [$e->getDisplayTitle(), $b->title],
            'publisher' => [$e->getPublisher(), $b->publisher],
            'year' => [$e->getPublicationYear(), $b->year],
            'pages' => [$e->getPageCount(), $b->pages],
            'cover' => [$e->getCoverUrl(), $b->coverUrl],
            'authors' => [$e->getWork()->getCreatorsLabel(), implode(', ', array_column($b->authors, 'name'))],
        ];
        $out = [];
        foreach ($pairs as $field => [$local, $remote]) {
            if ($remote === null || $remote === '') {
                continue; // Open Library ne sait pas : on ne signale rien
            }
            if (is_string($local) && is_string($remote) ? $this->normalizeTitle($local) !== $this->normalizeTitle($remote) : $local != $remote) {
                $out[$field] = ['catalogue' => $local, 'openlibrary' => $remote];
            }
        }

        return $out;
    }

    private function guessType(BookData $book): DocumentType
    {
        $s = mb_strtolower(implode(' ', $book->subjects));

        return preg_match('/comic|bande dessin|graphic novel|manga/', $s) ? DocumentType::BD : DocumentType::LIVRE;
    }

    private function normalizeTitle(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['’' => "'"]);
        $t = \Transliterator::create('NFD; [:Nonspacing Mark:] Remove; NFC');

        return preg_replace('/\s+/', ' ', $t ? $t->transliterate($s) : $s);
    }

    private function labels(array $fields): array
    {
        return array_map(fn ($f) => ['publisher' => 'éditeur', 'year' => 'année', 'pages' => 'pages', 'cover' => 'couverture'][$f] ?? $f, $fields);
    }

    private function nextBarcode(Site $site): string
    {
        $last = $this->copies->createQueryBuilder('c')->select('c.barcode')
            ->where('c.barcode LIKE :p')->setParameter('p', $site->getCode() . '%')
            ->orderBy('c.barcode', 'DESC')->setMaxResults(1)->getQuery()->getOneOrNullResult();
        $n = $last ? (int) substr($last['barcode'], strlen($site->getCode())) : ($site->getCode() === 'CTR' ? 100000 : 500000);

        return $site->getCode() . ($n + 1);
    }
}
