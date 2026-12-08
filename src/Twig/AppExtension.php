<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

final class AppExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('decimal', $this->formatDecimal(...)),
        ];
    }

    /**
     * Usuwa zbędne zera z wartości DECIMAL zapisanej w bazie ("12.5000" -> "12.5", "10.0000" -> "10").
     */
    public function formatDecimal(string|int|float|null $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $value = (string) $value;
        if (str_contains($value, '.')) {
            $value = rtrim(rtrim($value, '0'), '.');
        }

        return $value === '-0' ? '0' : $value;
    }
}
