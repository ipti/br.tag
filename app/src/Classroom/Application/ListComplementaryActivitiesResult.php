<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

/**
 * Resultado de `ListComplementaryActivitiesService::handle()`: as atividades complementares que ainda podem ser
 * escolhidas. O nome vai cru; quem escapa para HTML é o apresentador.
 */
final readonly class ListComplementaryActivitiesResult
{
    /**
     * @param list<array{id: int, name: string}> $options atividades do catálogo que não estão entre as escolhidas
     */
    public function __construct(public array $options)
    {
    }
}
