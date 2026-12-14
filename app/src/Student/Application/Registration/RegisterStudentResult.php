<?php

declare(strict_types=1);

namespace Tag\Student\Application\Registration;

use Tag\Student\Domain\Registration\RegistrationOutcome;
use Tag\Student\Domain\Registration\StudentRegistrationErrors;

final readonly class RegisterStudentResult
{
    public function __construct(
        public RegistrationOutcome $outcome,
        public ?int $studentId,
        public ?string $studentName,
        public StudentRegistrationErrors $errors,
        public ?string $flashType,
        public ?string $flashMessage,
    ) {
    }
}
