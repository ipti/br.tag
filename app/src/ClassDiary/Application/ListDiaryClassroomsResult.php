<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\ClassDiary\Domain\DiaryClassroomCard;
use Tag\ClassDiary\Domain\DiaryClassroomOption;

use function array_map;

/**
 * Resultado da listagem de turmas do diario (`ListDiaryClassroomsService`).
 */
final readonly class ListDiaryClassroomsResult
{
    /**
     * @param list<DiaryClassroomOption> $options
     * @param list<DiaryClassroomCard>   $classrooms
     * @param list<DiaryClassroomCard>   $minorSchoolingClassroom
     */
    public function __construct(
        public array $options = [],
        public array $classrooms = [],
        public array $minorSchoolingClassroom = [],
    ) {
    }

    /**
     * Formato JSON esperado por `app/modules/classdiary/resources/index/functions.js`.
     *
     * @return array{
     *     valid: true,
     *     classrooms: list<array{
     *         id: int,
     *         stage_fk: int|string,
     *         instructor_name: ?string,
     *         edcenso_discipline_fk: ?int,
     *         discipline_name: ?string,
     *         stage_name: string,
     *         name: string
     *     }>,
     *     minorSchoolingClassroom: list<array{
     *         id: int,
     *         stage_name: string,
     *         name: string,
     *         stage_fk: int|string
     *     }>
     * }
     */
    public function toHomeArray(): array
    {
        return [
            'valid' => true,
            'classrooms' => array_map(
                static fn (DiaryClassroomCard $card): array => $card->toMajorArray(),
                $this->classrooms,
            ),
            'minorSchoolingClassroom' => array_map(
                static fn (DiaryClassroomCard $card): array => $card->toMinorArray(),
                $this->minorSchoolingClassroom,
            ),
        ];
    }
}
