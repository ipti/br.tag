<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use function sprintf;

/**
 * Apresentador para os dois formatos de array esperados pelo legado:
 * - grade mensal (`ClassesController::actionGetFrequency`);
 * - tela do dia do professor (`GetFrequency::exec` / `DefaultController`).
 *
 * Mantem ordem de chaves e tipos identicos aos snapshots do golden master.
 */
final class LegacyFrequencyPresenter
{
    /** @var array<int, string> */
    private const array WEEK_DAYS = [
        0 => 'Domingo',
        1 => 'Segunda',
        2 => 'Terça',
        3 => 'Quarta',
        4 => 'Quinta',
        5 => 'Sexta',
        6 => 'Sábado',
    ];

    /**
     * @return array<string, mixed>
     */
    public function toMonthArray(GetFrequencyResult $result): array
    {
        if (!$result->valid || $result->table === null) {
            return [
                'valid' => false,
                'error' => $result->error ?? '',
            ];
        }

        $table = $result->table;
        $students = [];
        foreach ($table->students as $row) {
            $schedules = [];
            foreach ($row->cells as $cell) {
                $schedules[] = [
                    'available' => $cell->available,
                    'day' => $cell->day,
                    'week_day' => self::WEEK_DAYS[$cell->weekDay] ?? '',
                    'schedule' => $cell->schedule,
                    'fault' => $cell->fault,
                    'justification' => $cell->justification,
                    'date' => sprintf('%02d/%02d/%d', $cell->day, $cell->month, $cell->year),
                    'valid' => $cell->valid,
                ];
            }

            $students[] = [
                'studentId' => $row->studentId,
                'studentName' => $row->studentName,
                'schedules' => $schedules,
                'status' => $row->status,
                'statusLabel' => $row->statusLabel,
            ];
        }

        return [
            'valid' => true,
            'students' => $students,
            'scheduleDays' => $table->scheduleDays,
            'schedulePerDays' => $table->schedulePerDays,
            'isMinor' => $table->isMinor,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDayArray(GetFrequencyResult $result): array
    {
        if (!$result->valid || $result->table === null) {
            return [
                'valid' => false,
                'error' => $result->error ?? '',
            ];
        }

        $table = $result->table;
        $students = [];
        foreach ($table->students as $row) {
            $scheduleMap = [];
            foreach ($row->cells as $cell) {
                $scheduleMap[$cell->schedule] = [
                    'available' => $cell->available,
                    'day' => $cell->day,
                    'schedule' => $cell->schedule,
                    'fault' => $cell->fault,
                    'justification' => $cell->justification,
                    'valid' => $cell->valid,
                ];
            }

            $students[] = [
                'studentId' => $row->studentId,
                'studentName' => $row->studentName,
                'status' => $row->status,
                'statusLabel' => $row->statusLabel,
                'schedule' => $scheduleMap,
            ];
        }

        return [
            'valid' => true,
            'students' => $students,
            'isMinorEducation' => $table->isMinor,
        ];
    }
}
