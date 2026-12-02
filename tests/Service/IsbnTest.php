<?php

namespace App\Tests\Service;

use App\Service\OpenLibrary\Isbn;
use PHPUnit\Framework\TestCase;

class IsbnTest extends TestCase
{
    public function testNormalizesIsbn10And13(): void
    {
        self::assertSame('9782070368228', Isbn::normalize('2-07-036822-X'));
        self::assertSame('9782070360024', Isbn::normalize('978-2-07-036002-4'));
        self::assertSame('9780306406157', Isbn::normalize('0-306-40615-2'));
    }

    public function testRejectsInvalidIsbn(): void
    {
        self::assertNull(Isbn::normalize('9782070360025')); // mauvaise clé
        self::assertNull(Isbn::normalize('12345'));
        self::assertNull(Isbn::normalize('abc'));
    }

    public function testSplitsBatchInput(): void
    {
        self::assertSame(['111', '222', '333'], Isbn::splitList("111\n222, 333;111"));
    }
}
