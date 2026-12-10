<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\ClassDiary\Infrastructure\Yii\ClassContentQueryRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;

/**
 * Consulta diaria de conteudos ministrados (`DefaultController::actionGetClassesContents` / `GetClassContents::exec`).
 */
final class GetDayClassContentsService
{
    public function __construct(
        private readonly ClassContentQueryRepository $repository,
    ) {
    }

    /**
     * @throws NotFoundException quando a turma nao existe
     */
    public function handle(GetDayClassContentsInput $input, UserContext $user): GetDayClassContentsResult
    {
        $classroom = $this->repository->findClassroom($input->classroomId);
        if ($classroom === null) {
            throw new NotFoundException('Turma nao encontrada.');
        }

        $isMinor = $classroom['isMinor'];
        $schedule = $this->repository->findDaySchedule(
            classroomId: $classroom['id'],
            day: $input->day,
            month: $input->month,
            disciplineId: $input->disciplineId,
            isMinor: $isMinor,
        );

        if ($schedule === null) {
            return GetDayClassContentsResult::error(
                'Não existe quadro de horário com dias letivos para o mês selecionado.',
            );
        }

        $courseClasses = null;
        if ($user->hasRole('instructor')) {
            $schoolInep = $user->school ?? '';
            $modalityFk = $classroom['modalityFk'];
            $courseClasses = $isMinor
                ? $this->repository->courseClassesForDayInstructorMinor($schoolInep, $modalityFk, $user->userId, $user->year)
                : $this->repository->courseClassesForDayInstructorMajor($schoolInep, $modalityFk, $input->disciplineId, $user->userId);
        }

        $classContents = $this->repository->findDayScheduleCourseClassIds($schedule['id']);

        return GetDayClassContentsResult::ok($courseClasses, $classContents);
    }
}
