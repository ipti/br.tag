<?php

declare(strict_types=1);

namespace Tag\Student\Application\Enrollment;

use Tag\Shared\Exception\ValidationFailedException;

use function filter_var;

use const FILTER_VALIDATE_INT;

final readonly class CheckEnrollmentDeletionInput
{
    public function __construct(
        public int $enrollmentId,
    ) {
    }

    public static function fromRaw(mixed $rawId): self
    {
        $parsedId = filter_var($rawId, FILTER_VALIDATE_INT);
        if ($parsedId === false || $parsedId <= 0) {
            throw ValidationFailedException::forField('enrollmentId', 'Matrícula inválida.');
        }

        return new self($parsedId);
    }
}
