<?php

declare(strict_types=1);

namespace Tag\Grades\Domain;

/**
 * Dados mínimos de uma matrícula ativa para o recálculo de média final e situação.
 */
final readonly class EnrollmentGradeContext
{
    public function __construct(
        public int $enrollmentId,
        public ?string $currentStatus,
        public float|int|string|null $frequency,
    ) {
    }
}
