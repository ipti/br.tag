<?php

declare(strict_types=1);

namespace Tag\Student\Application\Transfer;

use Tag\Student\Domain\Transfer\TransferOutcome;

final readonly class TransferStudentResult
{
    public function __construct(
        public TransferOutcome $outcome,
        public int $studentId,
        public ?int $destinationEnrollmentId,
        public bool $destinationSaved,
        public bool $destinationReused,
        public string $flashType,
        public string $flashMessage,
    ) {
    }
}
