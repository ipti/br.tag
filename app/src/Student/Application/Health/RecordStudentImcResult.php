<?php

declare(strict_types=1);

namespace Tag\Student\Application\Health;

use Tag\Student\Domain\Health\StudentHealthErrors;

final readonly class RecordStudentImcResult
{
    public function __construct(
        public bool $created,
        public ?int $imcId,
        public int $studentId,
        public StudentHealthErrors $errors,
        public ?string $flashType,
        public ?string $flashMessage,
        public ?string $logError,
    ) {
    }
}
