<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

/**
 * Resultado de `ResolveAssistanceTypeService::handle()`. Cada pedido preenche a sua parte e deixa a outra vazia:
 *
 * - `TYPE_OPTIONS`: `postedType` e `typeOptions` (lista vazia quando a escola não tem estrutura cadastrada);
 * - `DEPENDENCIES`: `maisEdu`, `aeeActivity`, `modalities`, `stages` e `stageEmpty`.
 *
 * Os textos vão crus; quem escapa e monta as `<option>` é o apresentador.
 */
final readonly class ResolveAssistanceTypeResult
{
    /**
     * @param mixed                                                  $postedType  o `assistance_type` postado, como veio (vai em `val`)
     * @param list<array{value: int, label: string, selected: bool}> $typeOptions tipos oferecidos pela escola da sessão
     * @param list<array{value: int, label: string, selected: bool}> $modalities  modalidades, com a postada marcada
     * @param list<array{id: int, name: string, selected: bool}>     $stages      etapas permitidas para o tipo
     */
    public function __construct(
        public mixed $postedType,
        public array $typeOptions,
        public bool $maisEdu,
        public bool $aeeActivity,
        public array $modalities,
        public array $stages,
        public bool $stageEmpty,
    ) {
    }
}
