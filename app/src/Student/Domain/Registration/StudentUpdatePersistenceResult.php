<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Registration;

final readonly class StudentUpdatePersistenceResult
{
    public function __construct(
        public UpdateStudentOutcome $outcome,
        public int $studentId,
        public string $studentName,
        public StudentRegistrationErrors $errors,
    ) {
    }
}
