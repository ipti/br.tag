<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Classroom\Domain\ClassroomSummary;

use function array_map;

/**
 * Saída de `ListMyClassroomsService`: lista de turmas visíveis ao usuário na escola e no ano do token.
 */
final readonly class ListMyClassroomsResult
{
    /**
     * @param list<ClassroomSummary> $items
     */
    public function __construct(
        public array $items,
    ) {
    }

    /**
     * @return array{items: list<array{
     *     id: int,
     *     name: string,
     *     school_inep_fk: string,
     *     school_year: int,
     *     edcenso_stage_vs_modality_fk: string,
     *     turn: ?string
     * }>}
     */
    public function toArray(): array
    {
        return [
            'items' => array_map(
                static fn (ClassroomSummary $item): array => $item->toArray(),
                $this->items,
            ),
        ];
    }
}
