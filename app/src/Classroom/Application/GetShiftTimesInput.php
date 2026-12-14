<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use function is_array;

/**
 * DTO imutável de entrada para `GetShiftTimesService::handle()`: o turno postado em `Classroom[turn]`, como veio
 * (`null` quando ausente). Só os textos `M`, `T`, `N` e `I` têm horário (veja `ShiftTimes`).
 */
final readonly class GetShiftTimesInput
{
    public function __construct(public mixed $turn)
    {
    }

    /**
     * @param array<array-key, mixed> $post o POST da requisição
     */
    public static function fromArray(array $post): self
    {
        $classroom = $post['Classroom'] ?? null;

        return new self(is_array($classroom) ? ($classroom['turn'] ?? null) : null);
    }
}
