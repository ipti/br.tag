<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Deletion;

final readonly class StudentFileEnrollmentCounts
{
    public function __construct(
        public int $enrollmentId,
        public int $faults,
        public int $nonZeroGrades,
        public int $gradeResults = 0,
    ) {
    }
}
