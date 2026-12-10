<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

/**
 * Dados de exibicao da pagina de diario individual do aluno (`studentClassDiary`).
 */
final readonly class GetStudentDiaryResult
{
    public function __construct(
        public int $studentId,
        public string $studentName,
        public bool $hasFault,
        public string $observation,
    ) {
    }
}
