<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

/**
 * Resultado de `ListStageAndCalendarOptionsService::handle()`: os componentes da matriz curricular e os calendários da
 * etapa no ano da sessão. Os valores seguem como o banco os devolveu (o JSON da tela os lê assim).
 */
final readonly class ListStageAndCalendarOptionsResult
{
    /**
     * @param list<array{id: int|string|null, name: string|null}>  $disciplines componentes da matriz da etapa
     * @param list<array{id: int|string|null, title: string|null}> $calendars   calendários da etapa
     */
    public function __construct(
        public array $disciplines,
        public array $calendars,
    ) {
    }
}
