<?php

declare(strict_types=1);

namespace Tag\Grades\Application;

/**
 * Resultado imutável do fechamento de turma(s) via `CloseClassroomService`.
 */
final readonly class CloseClassroomResult
{
    /**
     * @param list<int> $closedClassroomIds   IDs das turmas efetivamente fechadas (`is_closed = 1`).
     * @param list<int> $skippedMultistageIds IDs das turmas multietapa preservadas abertas.
     */
    public function __construct(
        public array $closedClassroomIds,
        public array $skippedMultistageIds,
        public bool $success = true,
    ) {
    }
}
