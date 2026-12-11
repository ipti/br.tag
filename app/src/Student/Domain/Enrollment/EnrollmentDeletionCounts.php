<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Enrollment;

final readonly class EnrollmentDeletionCounts
{
    public function __construct(
        public int $faults,
        public int $grades,
        public int $gradeResults,
    ) {
    }
}
