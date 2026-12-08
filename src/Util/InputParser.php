<?php

declare(strict_types=1);

namespace App\Util;

/**
 * Pomocnicze funkcje do parsowania danych wejściowych z formularzy (walidacja po stronie serwera, WN-11).
 */
final class InputParser
{
    /** Maks. 11 cyfr przed separatorem i 4 po nim - zgodnie z kolumną DECIMAL(15, 4). */
    public const DECIMAL_PATTERN = '/^-?\d{1,11}(\.\d{1,4})?$/';

    private const MIN_YEAR = 1900;
    private const MAX_YEAR = 2100;

    private function __construct()
    {
    }

    /**
     * Usuwa spacje i zamienia przecinek dziesiętny na kropkę ("1 234,5" -> "1234.5").
     */
    public static function normalizeNumber(string $value): string
    {
        return str_replace([' ', "\u{00A0}", ','], ['', '', '.'], trim($value));
    }

    /**
     * Zwraca datę tylko wtedy, gdy napis dokładnie pasuje do jednego z formatów i jest poprawną datą kalendarzową
     * (np. 2026-02-31 jest odrzucane).
     *
     * @param list<string> $formats formaty w składni DateTimeImmutable::createFromFormat
     */
    public static function parseDate(string $value, array $formats): ?\DateTimeImmutable
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        foreach ($formats as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            $errors = \DateTimeImmutable::getLastErrors();

            if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
                continue;
            }

            $year = (int) $date->format('Y');
            if ($year < self::MIN_YEAR || $year > self::MAX_YEAR) {
                continue;
            }

            return $date;
        }

        return null;
    }
}
