<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\ClassDiary\Infrastructure\Yii\DiaryClassroomRepository;
use Tag\Shared\Auth\UserContext;

/**
 * Lista as turmas do modulo `classdiary` para:
 * - a tela inicial (`DefaultController::actionGetClassrooms`), com o mesmo formato
 *   `{valid, classrooms, minorSchoolingClassroom}` para professor e nao-professor;
 * - as tres paginas de selecao (`actionClassContents`, `actionValidateClassContents`, `actionFrequency`).
 *
 * Tambem expoe as disciplinas do professor (`DefaultController::actionIndex` / `GetDisciplines`).
 */
final class ListDiaryClassroomsService
{
    public function __construct(
        private readonly DiaryClassroomRepository $repository,
    ) {
    }

    public function handle(ListDiaryClassroomsInput $input, UserContext $user): ListDiaryClassroomsResult
    {
        $year = $user->year ?? 0;
        $schoolInep = $user->school ?? '';
        $isInstructor = $user->hasRole('instructor');

        if ($input->isHomeMode()) {
            if ($isInstructor) {
                return new ListDiaryClassroomsResult(
                    classrooms: $this->repository->findHomeMajorClassroomsForInstructor(
                        userId: $user->userId,
                        year: $year,
                        disciplineId: $input->disciplineId,
                    ),
                    minorSchoolingClassroom: $this->repository->findHomeMinorClassroomsForInstructor(
                        userId: $user->userId,
                        year: $year,
                    ),
                );
            }

            return new ListDiaryClassroomsResult(
                classrooms: $this->repository->findHomeMajorClassroomsForNonInstructor(
                    schoolInep: $schoolInep,
                    year: $year,
                    disciplineId: $input->disciplineId,
                ),
                minorSchoolingClassroom: $this->repository->findHomeMinorClassroomsForNonInstructor(
                    schoolInep: $schoolInep,
                    year: $year,
                ),
            );
        }

        $options = $isInstructor
            ? $this->repository->findPageClassroomsForInstructor($user->userId, $schoolInep, $year)
            : $this->repository->findPageClassroomsForNonInstructor($schoolInep, $year);

        return new ListDiaryClassroomsResult(options: $options);
    }

    /**
     * @return array<int, string> mapa [disciplineId => name]
     */
    public function listInstructorDisciplines(UserContext $user): array
    {
        return $this->repository->findInstructorDisciplines($user->userId, $user->year ?? 0);
    }
}
