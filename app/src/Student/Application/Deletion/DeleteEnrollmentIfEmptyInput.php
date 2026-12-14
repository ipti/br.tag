<?php

declare(strict_types=1);

namespace Tag\Student\Application\Deletion;

use Tag\Shared\Exception\ValidationFailedException;

use function filter_var;

use const FILTER_VALIDATE_INT;

final readonly class DeleteEnrollmentIfEmptyInput
{
    public function __construct(
        public int $enrollmentId,
    ) {
    }

    public static function fromRaw(mixed $rawEnrollmentId): self
    {
        $parsedId = filter_var($rawEnrollmentId, FILTER_VALIDATE_INT);
        if ($parsedId === false || $parsedId <= 0) {
            throw new ValidationFailedException(['enrollmentId' => ['ID de matrícula inválido.']], 'ID de matrícula inválido.');
        }

        return new self(enrollmentId: $parsedId);
    }
}
