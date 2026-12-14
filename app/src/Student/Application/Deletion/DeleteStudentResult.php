<?php

declare(strict_types=1);

namespace Tag\Student\Application\Deletion;

use Tag\Student\Domain\Deletion\StudentDeletionOutcome;

final readonly class DeleteStudentResult
{
    public function __construct(
        public StudentDeletionOutcome $outcome,
        public string $flashType,
        public string $flashMessage,
    ) {
    }
}
