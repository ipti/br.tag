<?php

declare(strict_types=1);

namespace Tag\Student\Application\Transfer;

use Tag\Shared\Exception\ValidationFailedException;

use function is_scalar;

final readonly class ListTransferClassroomsInput
{
    public function __construct(
        public string $schoolInepId,
    ) {
    }

    public static function fromRaw(mixed $rawSchoolInepId): self
    {
        $schoolInepId = is_scalar($rawSchoolInepId) ? (string) $rawSchoolInepId : '';
        if ($schoolInepId === '') {
            throw new ValidationFailedException(['inep_id' => ['Escola não informada.']], 'Escola não informada.');
        }

        return new self(schoolInepId: $schoolInepId);
    }
}
