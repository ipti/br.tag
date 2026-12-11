<?php

declare(strict_types=1);

namespace Tag\Student\Application\Enrollment;

use Tag\Student\Domain\Enrollment\EnrollmentSummary;

final readonly class DeleteEnrollmentResult
{
    public function __construct(
        public bool $deleted,
        public EnrollmentSummary $enrollment,
    ) {
    }
}
