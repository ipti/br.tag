<?php

declare(strict_types=1);

namespace Tag\Grades\Application;

/**
 * Resultado imutável do recálculo de média final de uma turma/disciplina.
 */
final readonly class RecalculateFinalMediaResult
{
    public function __construct(
        public int $classroomId,
        public int $stageId,
        public int $disciplineId,
        public int $processedEnrollments,
        public bool $valid = true,
    ) {
    }
}
