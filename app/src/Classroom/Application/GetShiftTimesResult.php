<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

/**
 * Resultado de `GetShiftTimesService::handle()`: o horário inicial e final do turno. `:` nos dois quando não há turno
 * conhecido; `null` quando o turno existe mas a coluna da configuração da escola está vazia.
 */
final readonly class GetShiftTimesResult
{
    public function __construct(
        public ?string $first,
        public ?string $last,
    ) {
    }
}
