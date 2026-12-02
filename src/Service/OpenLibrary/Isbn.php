<?php

namespace App\Service\OpenLibrary;

/**
 * Normalisation et validation d'ISBN (10 ou 13 chiffres, clé de contrôle).
 */
final class Isbn
{
    /** Retourne l'ISBN-13 normalisé, ou null si la saisie n'est pas un ISBN valide. */
    public static function normalize(string $raw): ?string
    {
        $isbn = strtoupper(preg_replace('/[^0-9Xx]/', '', $raw));
        if (strlen($isbn) === 10 && self::isValid10($isbn)) {
            $base = '978' . substr($isbn, 0, 9);

            return $base . self::check13($base);
        }
        if (strlen($isbn) === 13 && ctype_digit($isbn) && self::check13(substr($isbn, 0, 12)) === (int) $isbn[12]) {
            return $isbn;
        }

        return null;
    }

    /** @return list<string> saisies découpées (retours ligne, virgules, points-virgules, espaces) */
    public static function splitList(string $text): array
    {
        $parts = preg_split('/[\s,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique($parts));
    }

    private static function isValid10(string $isbn): bool
    {
        $sum = 0;
        for ($i = 0; $i < 10; ++$i) {
            $c = $isbn[$i];
            if ($c === 'X' && $i !== 9) {
                return false;
            }
            $sum += ($c === 'X' ? 10 : (int) $c) * (10 - $i);
        }

        return $sum % 11 === 0;
    }

    private static function check13(string $twelve): int
    {
        $sum = 0;
        foreach (str_split($twelve) as $i => $d) {
            $sum += (int) $d * ($i % 2 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10;
    }
}
