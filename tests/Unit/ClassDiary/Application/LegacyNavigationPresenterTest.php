<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\ClassDiary\Application;

use PHPUnit\Framework\TestCase;
use Tag\ClassDiary\Application\LegacyNavigationPresenter;
use Tag\ClassDiary\Application\ListCalendarMonthsService;
use Tag\ClassDiary\Domain\MonthOption;

use function array_keys;
use function dirname;
use function file_get_contents;
use function json_decode;

use const JSON_THROW_ON_ERROR;

final class LegacyNavigationPresenterTest extends TestCase
{
    private LegacyNavigationPresenter $presenter;

    /** @var array<string, array{outcome: string, payload: array<string, mixed>}> */
    private array $snapshot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->presenter = new LegacyNavigationPresenter();

        $raw = file_get_contents(
            dirname(__DIR__, 3) . '/_data/classdiary-characterization/calendar-navigation.json',
        );
        self::assertIsString($raw);
        /** @var array<string, array{outcome: string, payload: array<string, mixed>}> $decoded */
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $this->snapshot = $decoded;
    }

    public function testToMonthsArrayMatchesCharacterizationSnapshot(): void
    {
        $validActual = $this->presenter->toMonthsArray([
            'valid' => true,
            'months' => [
                new MonthOption('2020-11', 'Novembro/2020'),
                new MonthOption('2020-12', 'Dezembro/2020'),
                new MonthOption('2021-1', 'Janeiro/2021'),
                new MonthOption('2021-2', 'Fevereiro/2021'),
            ],
            'error' => null,
        ]);

        $expectedValid = $this->snapshot['default_get_months_mid_month_cross_year']['payload'];
        self::assertSame($expectedValid, $validActual);
        self::assertSame(array_keys($expectedValid), array_keys($validActual));

        $errorActual = $this->presenter->toMonthsArray([
            'valid' => false,
            'months' => [],
            'error' => ListCalendarMonthsService::ERROR_NO_CALENDAR,
        ]);

        $expectedError = $this->snapshot['default_get_months_without_calendar']['payload'];
        self::assertSame($expectedError, $errorActual);
        self::assertSame(array_keys($expectedError), array_keys($errorActual));
    }

    public function testToMonthsAndDisciplinesArrayMatchesCharacterizationSnapshot(): void
    {
        $validActual = $this->presenter->toMonthsAndDisciplinesArray([
            'valid' => true,
            'months' => [
                new MonthOption('2020-11', 'Novembro/2020'),
                new MonthOption('2020-12', 'Dezembro/2020'),
                new MonthOption('2021-1', 'Janeiro/2021'),
                new MonthOption('2021-2', 'Fevereiro/2021'),
            ],
            'disciplines' => [],
            'isMinor' => false,
            'error' => null,
        ]);

        $expectedValid = $this->snapshot['classes_get_months_disciplines_mid_month_cross_year']['payload'];
        self::assertSame($expectedValid, $validActual);
        self::assertSame(array_keys($expectedValid), array_keys($validActual));

        $errorActual = $this->presenter->toMonthsAndDisciplinesArray([
            'valid' => false,
            'months' => [],
            'disciplines' => [],
            'isMinor' => false,
            'error' => ListCalendarMonthsService::ERROR_NO_CALENDAR,
        ]);

        $expectedError = $this->snapshot['classes_get_months_disciplines_without_calendar']['payload'];
        self::assertSame($expectedError, $errorActual);
        self::assertSame(array_keys($expectedError), array_keys($errorActual));
    }

    public function testToClassDaysArrayMatchesCharacterizationSnapshot(): void
    {
        $validActual = $this->presenter->toClassDaysArray([
            'valid' => true,
            'scheduleDays' => [
                [
                    'day' => 10,
                    'date' => '10/03/2020',
                    'week_day' => 'Terça-feira',
                ],
            ],
            'classroomFk' => '<minorClassroom>',
            'stageFk' => '14',
            'disciplineFk' => '',
            'disciplineName' => null,
            'classroomName' => 'TURMA 1 ANO MENOR GM',
            'error' => null,
        ]);

        $expectedValid = $this->snapshot['default_get_dates_minor_empty_discipline']['payload'];
        self::assertSame($expectedValid, $validActual);
        self::assertSame(array_keys($expectedValid), array_keys($validActual));

        $errorActual = $this->presenter->toClassDaysArray([
            'valid' => false,
            'scheduleDays' => [],
            'classroomFk' => '',
            'stageFk' => '',
            'disciplineFk' => '',
            'disciplineName' => null,
            'classroomName' => '',
            'error' => 'Mês/Ano e Disciplina sem aula no Quadro de Horário.',
        ]);

        $expectedError = $this->snapshot['default_get_dates_major_no_schedules']['payload'];
        self::assertSame($expectedError, $errorActual);
        self::assertSame(array_keys($expectedError), array_keys($errorActual));
    }
}
