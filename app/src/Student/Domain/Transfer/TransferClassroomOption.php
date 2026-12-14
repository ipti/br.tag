<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Transfer;

final readonly class TransferClassroomOption
{
    public function __construct(
        public int $classroomId,
        public string $name,
        public int $availableSeats,
    ) {
    }

    public function seatsLabel(): string
    {
        return $this->availableSeats === 1 ? 'Vaga' : 'Vagas';
    }
}
