<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Enrollment;

final readonly class EnrollmentStatusChangeOutcome
{
    /**
     * @param array<string, list<string>> $errors
     */
    public function __construct(
        public bool $saved,
        public ?EnrollmentSummary $enrollment,
        public ?string $displayEnrollmentDate,
        public bool $historyRecorded,
        public ?EnrollmentStatusChange $statusChange,
        public array $errors,
    ) {
    }
}
