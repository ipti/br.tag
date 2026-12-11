<?php

declare(strict_types=1);

namespace Tag\Student\Application\Enrollment;

use Tag\Student\Domain\Enrollment\EnrollmentSummary;

final readonly class ChangeEnrollmentResult
{
    /**
     * @param array<string, list<string>> $errors
     */
    public function __construct(
        public bool $saved,
        public ?EnrollmentSummary $enrollment,
        public ?string $displayEnrollmentDate,
        public bool $historyRecorded,
        public array $errors,
        public ?string $flashType,
        public ?string $flashMessage,
    ) {
    }
}
