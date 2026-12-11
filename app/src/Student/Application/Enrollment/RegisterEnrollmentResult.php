<?php

declare(strict_types=1);

namespace Tag\Student\Application\Enrollment;

use Tag\Student\Domain\Enrollment\EnrollmentSummary;

final readonly class RegisterEnrollmentResult
{
    /**
     * @param array<string, list<string>> $errors
     */
    public function __construct(
        public bool $created,
        public ?EnrollmentSummary $enrollment,
        public array $errors,
    ) {
    }
}
