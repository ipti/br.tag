<?php

declare(strict_types=1);

namespace Tag\Grades\Application;

/**
 * Resultado imutável do lançamento de notas via `SaveGradesReleaseService`.
 */
final readonly class SaveGradesReleaseResult
{
    public function __construct(
        public int $classroomId,
        public int $disciplineId,
        public int $processedStudents,
        public bool $valid = true,
    ) {
    }
}
