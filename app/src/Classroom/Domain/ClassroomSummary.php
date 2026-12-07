<?php

declare(strict_types=1);

namespace Tag\Classroom\Domain;

/**
 * Resumo imutável de uma turma (`classroom`) exposto por `GET /api/v1/me/classrooms` (R4-API-02).
 */
final readonly class ClassroomSummary
{
    public function __construct(
        public int $id,
        public string $name,
        public string $schoolInepFk,
        public int $schoolYear,
        public string $edcensoStageVsModalityFk,
        public ?string $turn,
    ) {
    }

    /**
     * @return array{
     *     id: int,
     *     name: string,
     *     school_inep_fk: string,
     *     school_year: int,
     *     edcenso_stage_vs_modality_fk: string,
     *     turn: ?string
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'school_inep_fk' => $this->schoolInepFk,
            'school_year' => $this->schoolYear,
            'edcenso_stage_vs_modality_fk' => $this->edcensoStageVsModalityFk,
            'turn' => $this->turn,
        ];
    }
}
