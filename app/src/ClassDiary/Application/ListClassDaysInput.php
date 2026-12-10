<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use function is_int;
use function is_numeric;
use function is_string;

/**
 * Entrada para listagem de dias de aula no mes (`DefaultController::actionGetDates`).
 */
final readonly class ListClassDaysInput
{
    public function __construct(
        public int $classroomId,
        public string $rawClassroomId,
        public int $year,
        public int $month,
        public ?int $disciplineId,
        public string $rawDisciplineId,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $rawClassroom = $data['classroom'] ?? '';
        $rawYear = $data['year'] ?? 0;
        $rawMonth = $data['month'] ?? 0;
        $rawDiscipline = $data['discipline'] ?? '';

        $rawClassroomStr = is_string($rawClassroom) || is_int($rawClassroom) ? (string) $rawClassroom : '';
        $rawDisciplineStr = is_string($rawDiscipline) || is_int($rawDiscipline) ? (string) $rawDiscipline : '';

        return new self(
            classroomId: is_numeric($rawClassroom) ? (int) $rawClassroom : 0,
            rawClassroomId: $rawClassroomStr,
            year: is_numeric($rawYear) ? (int) $rawYear : 0,
            month: is_numeric($rawMonth) ? (int) $rawMonth : 0,
            disciplineId: is_numeric($rawDiscipline) ? (int) $rawDiscipline : null,
            rawDisciplineId: $rawDisciplineStr,
        );
    }
}
