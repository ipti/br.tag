<?php

declare(strict_types=1);

namespace Tag\Grades\Domain;

/**
 * DTO puro de `grade_results` (mais a nota lançada na unidade `RF`, se existir),
 * devolvido por `GradeResultRepository`.
 */
final readonly class GradeResultData
{
    /**
     * @param list<float|int|string|null>       $unitGrades            Notas `grade_1..grade_8` (índice 0..7).
     * @param array<int, float|int|string|null> $partialRecoveryGrades Mapa `order => rec_partial_<order>` (1..8).
     */
    public function __construct(
        public int $id,
        public int $enrollmentId,
        public int $disciplineId,
        public array $unitGrades,
        public array $partialRecoveryGrades,
        public float|int|string|null $semAverage1 = null,
        public float|int|string|null $semAverage2 = null,
        public float|int|string|null $semRecPartial1 = null,
        public float|int|string|null $semRecPartial2 = null,
        public float|int|string|null $finalMedia = null,
        public float|int|string|null $recFinal = null,
        public ?string $situation = null,
        public float|int|string|null $finalRecoveryGrade = null,
    ) {
    }
}
