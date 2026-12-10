<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Psr\Clock\ClockInterface;
use Tag\ClassDiary\Infrastructure\SystemLocalClock;
use Tag\ClassDiary\Infrastructure\Yii\ClassContentQueryRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;

use function sprintf;

/**
 * Consulta mensal de conteudos ministrados (`ClassesController::actionGetClassContents`).
 */
final class GetMonthClassContentsService
{
    private readonly ClockInterface $clock;

    public function __construct(
        private readonly ClassContentQueryRepository $repository,
        ?ClockInterface $clock = null,
    ) {
        $this->clock = $clock ?? new SystemLocalClock();
    }

    /**
     * @throws NotFoundException quando a turma nao existe
     */
    public function handle(GetMonthClassContentsInput $input, UserContext $user): GetMonthClassContentsResult
    {
        $classroom = $this->repository->findClassroom($input->classroomId);
        if ($classroom === null) {
            throw new NotFoundException('Turma nao encontrada.');
        }

        $isMinor = $classroom['isMinor'];
        $students = $this->repository->findStudentsByClassroom($classroom['id']);
        $totalClasses = $this->repository->countMonthClasses($classroom['id'], $input->month, $input->year, $input->disciplineId);
        $totalClassContents = $this->repository->countMonthClassContents($classroom['id'], $input->month, $input->year, $input->disciplineId);

        $substituteFilter = $user->hasRole('instructor')
            ? $this->repository->isSubstituteInstructor($user->userId, $classroom['id'])
            : null;

        $schedules = $this->repository->findMonthSchedules(
            classroomId: $classroom['id'],
            month: $input->month,
            year: $input->year,
            disciplineId: $input->disciplineId,
            isMinor: $isMinor,
            substituteFilter: $substituteFilter,
        );

        if ($schedules === []) {
            return GetMonthClassContentsResult::error(
                'Mês/Ano ' . (!$isMinor ? 'e Disciplina' : '') . ' sem aula no Quadro de Horário.',
            );
        }

        $todayYmd = $this->clock->now()->format('Y-m-d');
        $classContents = [];
        foreach ($schedules as $schedule) {
            $scheduleDate = sprintf('%04d-%02d-%02d', $schedule['year'], $schedule['month'], $schedule['day']);
            $diariesByStudent = $this->repository->findStudentDiariesForSchedule($schedule['id']);

            $studentRows = [];
            foreach ($students as $student) {
                $studentRows[] = [
                    'id' => $student['id'],
                    'name' => $student['name'],
                    'diary' => $diariesByStudent[$student['id']] ?? '',
                ];
            }

            $dayEntry = [
                'available' => $todayYmd >= $scheduleDate,
                'diary' => $schedule['diary'] ?? '',
                'students' => [$studentRows],
            ];

            $contentIds = $this->repository->findMonthDayCourseClassIds(
                classroomId: $schedule['classroomId'],
                year: $schedule['year'],
                month: $schedule['month'],
                day: $schedule['day'],
                disciplineId: $schedule['disciplineFk'],
            );
            if ($contentIds !== []) {
                $dayEntry['contents'] = $contentIds;
            }

            $classContents[$schedule['day']] = $dayEntry;
        }

        $schoolInep = $user->school ?? '';
        $modalityFk = $classroom['modalityFk'];
        if ($user->hasRole('instructor')) {
            $courseClasses = $isMinor
                ? $this->repository->courseClassesForMonthInstructorMinor($schoolInep, $modalityFk, $user->userId, $input->year)
                : $this->repository->courseClassesForMonthInstructorMajor($schoolInep, $modalityFk, $input->disciplineId, $user->userId, $input->year);
        } else {
            $courseClasses = $isMinor
                ? $this->repository->courseClassesForMonthAdminMinor($schoolInep, $modalityFk, $input->year)
                : $this->repository->courseClassesForMonthAdminMajor($schoolInep, $modalityFk, $input->disciplineId, $input->year);
        }

        return GetMonthClassContentsResult::ok(
            classContents: $classContents,
            courseClasses: $courseClasses,
            isMinorEducation: $isMinor,
            totalClasses: $totalClasses,
            totalClassContents: $totalClassContents,
        );
    }
}
