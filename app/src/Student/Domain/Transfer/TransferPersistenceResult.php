<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Transfer;

final readonly class TransferPersistenceResult
{
    public function __construct(
        public TransferOutcome $outcome,
        public ?int $originEnrollmentId,
        public bool $originSaved,
        public ?string $originLogInfo,
        public ?int $destinationEnrollmentId,
        public bool $destinationSaved,
        public bool $destinationReused,
        public ?string $errorMessage = null,
    ) {
    }
}
