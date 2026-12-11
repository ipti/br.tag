<?php

declare(strict_types=1);

namespace Tag\Student\Application\Enrollment;

use Tag\Shared\Exception\ValidationFailedException;

use function filter_var;

use const FILTER_VALIDATE_INT;

final readonly class ChangeEnrollmentInput
{
    /**
     * @param array<string, mixed> $attributes
     */
    public function __construct(
        public int $enrollmentId,
        public array $attributes,
    ) {
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public static function fromRaw(mixed $rawEnrollmentId, array $attributes): self
    {
        $parsedId = filter_var($rawEnrollmentId, FILTER_VALIDATE_INT);
        if ($parsedId === false || $parsedId <= 0) {
            throw new ValidationFailedException(['id' => ['Matrícula inválida.']], 'Matrícula inválida.');
        }

        return new self(
            enrollmentId: $parsedId,
            attributes: $attributes,
        );
    }
}
