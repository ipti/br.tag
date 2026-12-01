<?php

declare(strict_types=1);

namespace Tag\Grades\Domain;

/**
 * Conjunto de lançamentos de uma matrícula no fluxo `SaveGradesRelease`.
 */
final readonly class ReleaseStudentGrades
{
    /**
     * @param list<ReleaseGradeEntry> $grades
     */
    public function __construct(
        public int $enrollmentId,
        public array $grades,
        public float|int|string|null $recFinal = null,
        public float|int|string|null $finalConcept = null,
    ) {
    }
}
