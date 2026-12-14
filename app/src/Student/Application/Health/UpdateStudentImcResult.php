<?php

declare(strict_types=1);

namespace Tag\Student\Application\Health;

use Tag\Student\Domain\Health\StudentHealthErrors;

final readonly class UpdateStudentImcResult
{
    public function __construct(
        public bool $updated,
        public int $imcId,
        public int $studentId,
        public StudentHealthErrors $errors,
    ) {
    }
}
