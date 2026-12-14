<?php

declare(strict_types=1);

namespace Tag\Student\Application\Registration;

use Tag\Student\Domain\Registration\StudentRegistrationErrors;
use Tag\Student\Domain\Registration\UpdateStudentOutcome;

final readonly class UpdateStudentResult
{
    public function __construct(
        public UpdateStudentOutcome $outcome,
        public int $studentId,
        public string $studentName,
        public StudentRegistrationErrors $errors,
        public ?string $flashType,
        public ?string $flashMessage,
    ) {
    }
}
