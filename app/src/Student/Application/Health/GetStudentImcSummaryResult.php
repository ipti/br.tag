<?php

declare(strict_types=1);

namespace Tag\Student\Application\Health;

use Tag\Student\Domain\Health\StudentImcSummary;

final readonly class GetStudentImcSummaryResult
{
    public function __construct(
        public int $studentId,
        public StudentImcSummary $summary,
    ) {
    }
}
