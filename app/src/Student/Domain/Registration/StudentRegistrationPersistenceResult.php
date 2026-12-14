<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Registration;

final readonly class StudentRegistrationPersistenceResult
{
    public function __construct(
        public bool $saved,
        public ?int $studentId,
        public ?string $studentName,
        public StudentRegistrationErrors $errors,
    ) {
    }
}
