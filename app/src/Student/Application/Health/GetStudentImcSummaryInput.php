<?php

declare(strict_types=1);

namespace Tag\Student\Application\Health;

use Tag\Shared\Exception\ValidationFailedException;

use function filter_var;

use const FILTER_VALIDATE_INT;

final readonly class GetStudentImcSummaryInput
{
    public function __construct(
        public int $studentId,
    ) {
    }

    public static function fromRaw(mixed $rawStudentId): self
    {
        $studentId = filter_var($rawStudentId, FILTER_VALIDATE_INT);
        if ($studentId === false || $studentId <= 0) {
            throw new ValidationFailedException(['studentId' => ['Estudante inválido.']], 'Estudante inválido.');
        }

        return new self(studentId: $studentId);
    }
}
