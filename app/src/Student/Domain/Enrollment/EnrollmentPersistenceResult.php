<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Enrollment;

final readonly class EnrollmentPersistenceResult
{
    /**
     * @param array<string, list<string>> $errors
     */
    public function __construct(
        public bool $saved,
        public ?EnrollmentSummary $enrollment,
        public array $errors,
    ) {
    }
}
