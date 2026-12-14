<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Health;

final readonly class StudentHealthPersistenceResult
{
    public function __construct(
        public bool $saved,
        public ?int $imcId,
        public int $studentId,
        public StudentHealthErrors $errors,
    ) {
    }
}
