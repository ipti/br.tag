<?php

declare(strict_types=1);

namespace Tag\Student\Application\Health;

final readonly class DeleteStudentImcResult
{
    public function __construct(
        public int $imcId,
        public int $studentId,
    ) {
    }
}
