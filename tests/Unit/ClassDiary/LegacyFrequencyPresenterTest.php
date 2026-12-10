<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\ClassDiary;

use PHPUnit\Framework\TestCase;
use Tag\ClassDiary\Application\GetFrequencyResult;
use Tag\ClassDiary\Application\LegacyFrequencyPresenter;
use Tag\ClassDiary\Domain\FrequencyCell;
use Tag\ClassDiary\Domain\FrequencyStudentRow;
use Tag\ClassDiary\Domain\FrequencyTable;

use function array_keys;

/**
 * Testes unitarios do `LegacyFrequencyPresenter`: valida ambos os formatos legados
 * e a ordem exata das chaves esperada pelos snapshots do golden master.
 */
final class LegacyFrequencyPresenterTest extends TestCase
{
    private LegacyFrequencyPresenter $presenter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->presenter = new LegacyFrequencyPresenter();
    }

    public function testToMonthArrayMatchesLegacyShapeAndKeyOrder(): void
    {
        $table = new FrequencyTable(
            classroomId: 2,
            isMinor: false,
            students: [
                new FrequencyStudentRow(
                    studentId: 101,
                    studentName: 'ALUNO 01 MATRICULADO ANTES',
                    status: 1,
                    statusLabel: 'MATRICULADO',
                    cells: [
                        new FrequencyCell(
                            scheduleId: 21,
                            day: 10,
                            month: 3,
                            year: 2020,
                            weekDay: 2,
                            schedule: 3,
                            fault: false,
                            justification: null,
                            available: true,
                            valid: true,
                        ),
                    ],
                ),
            ],
            scheduleDays: [
                ['day' => 10, 'date' => '10/03/2020'],
            ],
            schedulePerDays: [
                ['schedulePerDays' => [3], 'date' => '10/03/2020'],
            ],
        );

        $actual = $this->presenter->toMonthArray(GetFrequencyResult::ok($table));

        $expected = [
            'valid' => true,
            'students' => [
                [
                    'studentId' => 101,
                    'studentName' => 'ALUNO 01 MATRICULADO ANTES',
                    'schedules' => [
                        [
                            'available' => true,
                            'day' => 10,
                            'week_day' => 'Terça',
                            'schedule' => 3,
                            'fault' => false,
                            'justification' => null,
                            'date' => '10/03/2020',
                            'valid' => true,
                        ],
                    ],
                    'status' => 1,
                    'statusLabel' => 'MATRICULADO',
                ],
            ],
            'scheduleDays' => [
                ['day' => 10, 'date' => '10/03/2020'],
            ],
            'schedulePerDays' => [
                ['schedulePerDays' => [3], 'date' => '10/03/2020'],
            ],
            'isMinor' => false,
        ];

        self::assertSame($expected, $actual);
        self::assertSame(['valid', 'students', 'scheduleDays', 'schedulePerDays', 'isMinor'], array_keys($actual));
    }

    public function testToDayArrayMatchesLegacyShapeAndKeyOrder(): void
    {
        $table = new FrequencyTable(
            classroomId: 1,
            isMinor: true,
            students: [
                new FrequencyStudentRow(
                    studentId: 101,
                    studentName: 'ALUNO 01 MATRICULADO ANTES',
                    status: 1,
                    statusLabel: 'MATRICULADO',
                    cells: [
                        new FrequencyCell(
                            scheduleId: 11,
                            day: 10,
                            month: 3,
                            year: 2020,
                            weekDay: 2,
                            schedule: 1,
                            fault: true,
                            justification: 'Atestado médico',
                            available: true,
                            valid: true,
                        ),
                    ],
                ),
            ],
            scheduleDays: [
                ['day' => 10, 'date' => '10/03/2020'],
            ],
            schedulePerDays: [
                ['schedulePerDays' => [1], 'date' => '10/03/2020'],
            ],
        );

        $actual = $this->presenter->toDayArray(GetFrequencyResult::ok($table));

        $expected = [
            'valid' => true,
            'students' => [
                [
                    'studentId' => 101,
                    'studentName' => 'ALUNO 01 MATRICULADO ANTES',
                    'status' => 1,
                    'statusLabel' => 'MATRICULADO',
                    'schedule' => [
                        1 => [
                            'available' => true,
                            'day' => 10,
                            'schedule' => 1,
                            'fault' => true,
                            'justification' => 'Atestado médico',
                            'valid' => true,
                        ],
                    ],
                ],
            ],
            'isMinorEducation' => true,
        ];

        self::assertSame($expected, $actual);
        self::assertSame(['valid', 'students', 'isMinorEducation'], array_keys($actual));
    }

    public function testErrorResultProducesLegacyErrorArraysForBothModes(): void
    {
        $error = GetFrequencyResult::error('Mensagem de erro.');

        self::assertSame(['valid' => false, 'error' => 'Mensagem de erro.'], $this->presenter->toMonthArray($error));
        self::assertSame(['valid' => false, 'error' => 'Mensagem de erro.'], $this->presenter->toDayArray($error));
    }
}
