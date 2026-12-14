<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Classroom\Domain\ShiftTimes;

final class ShiftTimesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function shiftProvider(): iterable
    {
        yield 'manhã' => ['M', 'morning_initial', 'morning_final'];
        yield 'tarde (a coluna chama afternoom)' => ['T', 'afternoom_initial', 'afternoom_final'];
        yield 'noite' => ['N', 'night_initial', 'night_final'];
        yield 'integral' => ['I', 'allday_initial', 'allday_final'];
    }

    #[DataProvider('shiftProvider')]
    public function testEachShiftHasItsOwnPairOfColumns(string $turn, string $initial, string $final): void
    {
        self::assertSame(['initial' => $initial, 'final' => $final], ShiftTimes::columnsFor($turn));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function unknownProvider(): iterable
    {
        yield 'ausente' => [null];
        yield 'vazio' => [''];
        yield 'desconhecido' => ['X'];
        yield 'minúsculo' => ['m'];
        yield 'com espaço' => ['M '];
        yield 'dois turnos' => ['MT'];
        yield 'inteiro' => [0];
        yield 'lista' => [['M']];
    }

    #[DataProvider('unknownProvider')]
    public function testAnythingThatIsNotOneOfTheFourShiftsHasNoColumns(mixed $turn): void
    {
        self::assertNull(ShiftTimes::columnsFor($turn));
    }

    public function testTheDefaultTimeIsTheColonTheScreenShows(): void
    {
        self::assertSame(':', ShiftTimes::NO_TIME);
    }
}
