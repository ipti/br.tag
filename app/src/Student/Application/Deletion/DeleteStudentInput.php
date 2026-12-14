<?php

declare(strict_types=1);

namespace Tag\Student\Application\Deletion;

use Tag\Shared\Exception\ValidationFailedException;

use function filter_var;

use const FILTER_VALIDATE_INT;

final readonly class DeleteStudentInput
{
    public function __construct(
        public int $studentId,
    ) {
    }

    public static function fromRaw(mixed $rawStudentId): self
    {
        $parsedId = filter_var($rawStudentId, FILTER_VALIDATE_INT);
        if ($parsedId === false || $parsedId <= 0) {
            throw new ValidationFailedException(['id' => ['Aluno inválido.']], 'Aluno inválido.');
        }

        return new self(studentId: $parsedId);
    }
}
