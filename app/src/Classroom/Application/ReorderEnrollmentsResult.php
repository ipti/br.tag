<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

/**
 * Resultado de `ReorderEnrollmentsService::handle()`: as matrículas na ordem final, com a posição gravada.
 *
 * `toArray()` é o contrato com o JS da aba "Ordem diária" (`JSON.parse` do corpo): `[{id, name, daily_order}]`.
 */
final readonly class ReorderEnrollmentsResult
{
    /**
     * @param list<array{id: int, name: string, daily_order: int}> $items na ordem final (a da posição gravada)
     */
    public function __construct(public array $items)
    {
    }

    /**
     * @return list<array{id: int, name: string, daily_order: int}>
     */
    public function toArray(): array
    {
        return $this->items;
    }
}
