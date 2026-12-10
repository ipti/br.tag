<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use function is_numeric;

/**
 * Entrada para listagem de meses (e opcionalmente disciplinas) do calendario da turma.
 */
final readonly class ListCalendarMonthsInput
{
    public function __construct(
        public int $classroomId,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $rawClassroom = $data['classroom'] ?? null;

        return new self(
            classroomId: is_numeric($rawClassroom) ? (int) $rawClassroom : 0,
        );
    }
}
