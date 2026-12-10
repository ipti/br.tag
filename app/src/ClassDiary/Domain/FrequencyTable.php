<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Domain;

/**
 * Grade de frequencia de uma turma (mensal ou diaria).
 */
final readonly class FrequencyTable
{
    /**
     * @param list<FrequencyStudentRow>                                 $students
     * @param list<array{day: int, date: string}>                       $scheduleDays
     * @param list<array{schedulePerDays: list<int>, date: string}>     $schedulePerDays
     */
    public function __construct(
        public int $classroomId,
        public bool $isMinor,
        public array $students,
        public array $scheduleDays,
        public array $schedulePerDays,
    ) {
    }
}
