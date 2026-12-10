<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Domain;

/**
 * Cartao de turma retornado por `classdiary/default/getclassrooms` para a tela inicial do diario.
 */
final readonly class DiaryClassroomCard
{
    public function __construct(
        public int $id,
        public int|string $stage_fk,
        public ?string $instructor_name,
        public ?int $edcenso_discipline_fk,
        public ?string $discipline_name,
        public string $stage_name,
        public string $name,
    ) {
    }

    /**
     * Formato legado de `classrooms[]` (etapa maior / frequencia nao unificada).
     *
     * @return array{
     *     id: int,
     *     stage_fk: int|string,
     *     instructor_name: ?string,
     *     edcenso_discipline_fk: ?int,
     *     discipline_name: ?string,
     *     stage_name: string,
     *     name: string
     * }
     */
    public function toMajorArray(): array
    {
        return [
            'id' => $this->id,
            'stage_fk' => $this->stage_fk,
            'instructor_name' => $this->instructor_name,
            'edcenso_discipline_fk' => $this->edcenso_discipline_fk,
            'discipline_name' => $this->discipline_name,
            'stage_name' => $this->stage_name,
            'name' => $this->name,
        ];
    }

    /**
     * Formato legado de `minorSchoolingClassroom[]` (etapa menor ou frequencia unificada).
     *
     * @return array{
     *     id: int,
     *     stage_name: string,
     *     name: string,
     *     stage_fk: int|string
     * }
     */
    public function toMinorArray(): array
    {
        return [
            'id' => $this->id,
            'stage_name' => $this->stage_name,
            'name' => $this->name,
            'stage_fk' => $this->stage_fk,
        ];
    }
}
