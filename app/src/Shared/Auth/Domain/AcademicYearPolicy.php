<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\Domain;

use DateTimeImmutable;

/**
 * Faixa de ano letivo aceita no login e na troca de contexto (mesma regra de `SiteController::actionLogin`).
 *
 * Aceita anos de 2014 até o ano corrente, liberando o ano seguinte a partir de novembro.
 */
final class AcademicYearPolicy
{
    public const int MIN_YEAR = 2014;

    public static function maxYear(DateTimeImmutable $now): int
    {
        $currentYear = (int) $now->format('Y');
        $month = (int) $now->format('n');

        return $month >= 11 ? $currentYear + 1 : $currentYear;
    }

    public static function isValid(int $year, DateTimeImmutable $now): bool
    {
        return $year >= self::MIN_YEAR && $year <= self::maxYear($now);
    }
}
