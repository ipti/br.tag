<?php

declare(strict_types=1);

namespace Tag\Grades\Domain;

/**
 * Estado mínimo de uma matrícula (`isActive` e status textual atual) devolvido pelo repositório.
 */
final readonly class EnrollmentStatusInfo
{
    public function __construct(
        public int $enrollmentId,
        public bool $isActive,
        public ?string $currentStatus,
    ) {
    }
}
