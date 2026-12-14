<?php

declare(strict_types=1);

namespace Tag\Student\Application\Health;

use Tag\Shared\Exception\ValidationFailedException;

use function filter_var;

use const FILTER_VALIDATE_INT;

final readonly class DeleteStudentImcInput
{
    public function __construct(
        public int $imcId,
    ) {
    }

    public static function fromRaw(mixed $rawImcId): self
    {
        $imcId = filter_var($rawImcId, FILTER_VALIDATE_INT);
        if ($imcId === false || $imcId <= 0) {
            throw new ValidationFailedException(['id' => ['Registro inválido.']], 'Registro inválido.');
        }

        return new self(imcId: $imcId);
    }
}
