<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

/**
 * Resultado de `ListClassroomGradeRulesService::handle()`: as regras de avaliação ligadas à turma e as demais do ano da
 * sessão. Os nomes vão crus; quem escapa para HTML é o apresentador.
 */
final readonly class ListClassroomGradeRulesResult
{
    /**
     * @param list<array{id: int, name: string}> $selected  regras ligadas à turma (de qualquer ano)
     * @param list<array{id: int, name: string}> $available regras do ano da sessão que a turma não usa
     */
    public function __construct(
        public array $selected,
        public array $available,
    ) {
    }
}
