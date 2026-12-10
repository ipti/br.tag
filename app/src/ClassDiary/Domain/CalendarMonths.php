<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Domain;

use DateInterval;
use DatePeriod;
use DateTimeImmutable;

/**
 * Calcula a sequencia de meses cobertos por um calendario escolar.
 *
 * Reproduz a regra do diario: inclui do primeiro dia do mes de inicio ate o mes de fim
 * (iterando com passo mensal ate o primeiro dia do mes seguinte ao termino).
 */
final class CalendarMonths
{
    /** @var array<int, string> */
    private const array MONTH_NAMES = [
        1 => 'Janeiro',
        2 => 'Fevereiro',
        3 => 'Março',
        4 => 'Abril',
        5 => 'Maio',
        6 => 'Junho',
        7 => 'Julho',
        8 => 'Agosto',
        9 => 'Setembro',
        10 => 'Outubro',
        11 => 'Novembro',
        12 => 'Dezembro',
    ];

    /**
     * @return list<MonthOption>
     */
    public static function between(DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $begin = $start->modify('first day of this month')->setTime(0, 0);
        $until = $end->modify('first day of next month')->setTime(0, 0);
        $period = new DatePeriod($begin, new DateInterval('P1M'), $until);

        $months = [];
        foreach ($period as $date) {
            $monthNumber = (int) $date->format('n');
            $year = $date->format('Y');
            $months[] = new MonthOption(
                id: $year . '-' . $monthNumber,
                name: self::MONTH_NAMES[$monthNumber] . '/' . $year,
            );
        }

        return $months;
    }
}
