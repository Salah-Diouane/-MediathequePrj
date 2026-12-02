<?php

namespace App\Tests\Service;

use App\Entity\Contributor;
use App\Entity\Edition;
use App\Entity\Work;
use App\Enum\ContributorRole;
use App\Repository\ContributorRepository;
use App\Repository\CopyRepository;
use App\Repository\EditionRepository;
use App\Repository\WorkRepository;
use App\Service\OpenLibrary\ImportResult;
use App\Service\OpenLibrary\IsbnImporter;
use App\Service\OpenLibrary\OpenLibraryClient;
use App\Service\OpenLibrary\OpenLibraryException;
use App\Tests\CirculationTestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Import Open Library avec des réponses HTTP simulées (aucun appel réseau).
 */
class IsbnImporterTest extends CirculationTestCase
{
    private const ETRANGER = '9782070360024';
    private const INCOMPLET = '9782070368228';

    /** Réponses Open Library : /api/books (notices) et /books/{olid}.json (clé d'œuvre). */
    private function importer(?callable $books = null): IsbnImporter
    {
        $books ??= fn () => [
            'ISBN:' . self::ETRANGER => [
                'key' => '/books/OL1M', 'title' => 'L’étranger',
                'authors' => [['name' => 'Albert Camus', 'url' => 'https://openlibrary.org/authors/OL124171A/Albert_Camus']],
                'publishers' => [['name' => 'Gallimard']], 'publish_date' => '07-01-1972', 'number_of_pages' => 194,
                'cover' => ['large' => 'https://covers.openlibrary.org/b/id/1-L.jpg'],
            ],
            'ISBN:' . self::INCOMPLET => ['key' => '/books/OL2M', 'title' => 'Mille neuf cent quatre-vingt-quatre'],
        ];
        $client = new MockHttpClient(function (string $method, string $url) use ($books) {
            if (str_contains($url, '/api/books')) {
                return new MockResponse(json_encode($books()));
            }
            if (str_contains($url, '/books/OL1M.json')) {
                return new MockResponse(json_encode(['works' => [['key' => '/works/OL1W']]]));
            }

            return new MockResponse('{}');
        });
        $c = static::getContainer();

        return new IsbnImporter(
            new OpenLibraryClient($client, new NullLogger()),
            $this->em,
            $c->get(EditionRepository::class),
            $c->get(WorkRepository::class),
            $c->get(ContributorRepository::class),
            $c->get(CopyRepository::class),
        );
    }

    public function testCreatesEditionWorkAndAuthorFromIsbn(): void
    {
        [$r] = $this->importer()->import(['978-2-07-036002-4'], $this->nord, 2);

        self::assertSame(ImportResult::CREATED, $r->status);
        self::assertTrue($r->newWork);
        self::assertSame('Gallimard', $r->edition->getPublisher());
        self::assertSame(1972, $r->edition->getPublicationYear());
        self::assertSame('Albert Camus', $r->edition->getWork()->getCreatorsLabel());
        self::assertSame('/works/OL1W', $r->edition->getWork()->getOpenLibraryKey());
        self::assertSame(2, $r->copiesCreated);
        self::assertSame([], $r->missing);
    }

    public function testAttachesToExistingWorkDespiteTypographicDifferences(): void
    {
        $camus = (new Contributor())->setName('Albert Camus');
        $work = (new Work())->setTitle("L'Étranger")->addContributor($camus, ContributorRole::AUTEUR);
        $this->em->persist($camus);
        $this->em->persist($work);
        $this->em->flush();

        [$r] = $this->importer()->import([self::ETRANGER]);
        self::assertFalse($r->newWork, 'L’étranger (Open Library) = L\'Étranger (catalogue)');
        self::assertSame($work, $r->edition->getWork());
    }

    public function testIncompleteRecordIsCreatedAndFlagged(): void
    {
        [$r] = $this->importer()->import([self::INCOMPLET]);

        self::assertSame(ImportResult::CREATED, $r->status);
        self::assertEqualsCanonicalizing(['auteurs', 'éditeur', 'année', 'pages', 'couverture'], $r->missing);
        self::assertTrue($r->edition->needsReview());
    }

    public function testExistingIsbnIsNotOverwrittenButDifferencesAreListed(): void
    {
        $edition = (new Edition())->setWork($this->edition('L\'Étranger')->getWork())->setIsbn(self::ETRANGER)->setPublisher('Folio')->setPublicationYear(1972);
        $this->em->persist($edition);
        $this->em->flush();

        [$r] = $this->importer()->import([self::ETRANGER]);
        self::assertSame(ImportResult::EXISTS, $r->status);
        self::assertSame('Folio', $edition->getPublisher(), 'rien n\'est écrasé automatiquement');
        self::assertArrayHasKey('publisher', $r->differences);
        self::assertSame('Gallimard', $r->differences['publisher']['openlibrary']);
        self::assertArrayNotHasKey('year', $r->differences);

        $this->importer()->applyDifferences($edition, ['publisher']);
        self::assertSame('Gallimard', $edition->getPublisher());
    }

    public function testInvalidAndUnknownIsbnInBatch(): void
    {
        $results = $this->importer()->import(['abc', '9780306406157', self::ETRANGER]);

        self::assertSame([ImportResult::INVALID, ImportResult::NOT_FOUND, ImportResult::CREATED], array_map(fn ($r) => $r->status, $results));
    }

    public function testApiOutageRaisesReadableError(): void
    {
        $client = new MockHttpClient(new MockResponse('', ['http_code' => 503]));
        $c = static::getContainer();
        $importer = new IsbnImporter(new OpenLibraryClient($client, new NullLogger()), $this->em, $c->get(EditionRepository::class), $c->get(WorkRepository::class), $c->get(ContributorRepository::class), $c->get(CopyRepository::class));

        $this->expectException(OpenLibraryException::class);
        $importer->import([self::ETRANGER]);
    }
}
