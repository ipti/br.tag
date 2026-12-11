<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Enrollment;

final readonly class EnrollmentSummary
{
    public function __construct(
        public int $id,
        public string $schoolInepId,
        public int $studentId,
        public string $studentName,
        public int $classroomId,
        public string $classroomName,
    ) {
    }
}
