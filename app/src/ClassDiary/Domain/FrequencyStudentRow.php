<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Domain;

/**
 * Linha de um aluno na grade/tabela de frequencia.
 */
final readonly class FrequencyStudentRow
{
    /**
     * @param list<FrequencyCell> $cells
     */
    public function __construct(
        public int $studentId,
        public string $studentName,
        public int|string|null $status,
        public string $statusLabel,
        public array $cells,
    ) {
    }
}
