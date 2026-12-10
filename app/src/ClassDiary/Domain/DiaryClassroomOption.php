<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Domain;

/**
 * Opcao de turma exibida nos seletores das paginas do diario (`classContents`,
 * `validateClassContents`, `frequency`).
 *
 * Mantem os nomes de propriedades esperados pelas views legadas (`id`, `name`,
 * `edcenso_stage_vs_modality_fk`).
 */
final readonly class DiaryClassroomOption
{
    public function __construct(
        public int $id,
        public string $name,
        public string $edcenso_stage_vs_modality_fk,
    ) {
    }
}
