<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\ClassDiary\Domain;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\ClassDiary\Domain\CalendarMonths;
use Tag\ClassDiary\Domain\MonthOption;

use function array_map;

final class CalendarMonthsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, list<array{id: string, name: string}>}>
     */
    public static function calendarRangeProvider(): iterable
    {
        yield 'inicio no meio do mes' => [
            '2020-02-15',
            '2020-04-10',
            [
                ['id' => '2020-2', 'name' => 'Fevereiro/2020'],
                ['id' => '2020-3', 'name' => 'Março/2020'],
                ['id' => '2020-4', 'name' => 'Abril/2020'],
            ],
        ];

        yield 'fim no dia 1' => [
            '2020-01-31',
            '2020-02-01',
            [
                ['id' => '2020-1', 'name' => 'Janeiro/2020'],
                ['id' => '2020-2', 'name' => 'Fevereiro/2020'],
            ],
        ];

        yield 'atravessando o ano' => [
            '2020-11-15',
            '2021-02-10',
            [
                ['id' => '2020-11', 'name' => 'Novembro/2020'],
                ['id' => '2020-12', 'name' => 'Dezembro/2020'],
                ['id' => '2021-1', 'name' => 'Janeiro/2021'],
                ['id' => '2021-2', 'name' => 'Fevereiro/2021'],
            ],
        ];

        yield 'calendario de um mes' => [
            '2020-05-01',
            '2020-05-31',
            [
                ['id' => '2020-5', 'name' => 'Maio/2020'],
            ],
        ];

        yield 'calendario de um unico dia no dia 1' => [
            '2020-06-01',
            '2020-06-01',
            [
                ['id' => '2020-6', 'name' => 'Junho/2020'],
            ],
        ];

        yield 'ano inteiro cobre os 12 meses em portugues' => [
            '2020-01-10',
            '2020-12-20',
            [
                ['id' => '2020-1', 'name' => 'Janeiro/2020'],
                ['id' => '2020-2', 'name' => 'Fevereiro/2020'],
                ['id' => '2020-3', 'name' => 'Março/2020'],
                ['id' => '2020-4', 'name' => 'Abril/2020'],
                ['id' => '2020-5', 'name' => 'Maio/2020'],
                ['id' => '2020-6', 'name' => 'Junho/2020'],
                ['id' => '2020-7', 'name' => 'Julho/2020'],
                ['id' => '2020-8', 'name' => 'Agosto/2020'],
                ['id' => '2020-9', 'name' => 'Setembro/2020'],
                ['id' => '2020-10', 'name' => 'Outubro/2020'],
                ['id' => '2020-11', 'name' => 'Novembro/2020'],
                ['id' => '2020-12', 'name' => 'Dezembro/2020'],
            ],
        ];
    }

    /**
     * @param list<array{id: string, name: string}> $expected
     */
    #[DataProvider('calendarRangeProvider')]
    public function testBetweenComputesExpectedMonths(string $start, string $end, array $expected): void
    {
        $options = CalendarMonths::between(new DateTimeImmutable($start), new DateTimeImmutable($end));
        $actual = array_map(
            static fn (MonthOption $option): array => ['id' => $option->id, 'name' => $option->name],
            $options,
        );

        self::assertSame($expected, $actual);
    }
}
