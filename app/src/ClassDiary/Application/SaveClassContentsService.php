<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\ClassDiary\Domain\ClassContentPlan;
use Tag\ClassDiary\Infrastructure\Yii\ClassContentAuditLogger;
use Tag\ClassDiary\Infrastructure\Yii\ClassContentRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Exception\NotFoundException;

use function count;

/**
 * Unifica a gravacao de conteudos ministrados das duas telas:
 * - tela mensal (`ClassesController::actionSaveClassContents`);
 * - tela do dia do professor (`DefaultController::actionSaveClassContents` / `SaveClassContents::exec`).
 *
 * Executa criacao opcional de nova aula no plano, exclusao dos conteudos do usuario
 * e insercao conforme `ClassContentPlan` dentro de uma transacao (`TransactionManager`).
 */
final class SaveClassContentsService
{
    public function __construct(
        private readonly ClassContentRepository $repository,
        private readonly ClassContentPlan $contentPlan,
        private readonly CreateCourseClassService $createCourseClassService,
        private readonly ClassContentAuditLogger $auditLogger,
        private readonly TransactionManager $transactionManager,
    ) {
    }

    /**
     * @throws NotFoundException quando a turma (ou a aula na tela do dia) nao existe
     */
    public function handle(SaveClassContentsInput $input, UserContext $user, bool $emitAuditLog = true): SaveClassContentsResult
    {
        $classroom = $this->repository->findClassroom($input->classroomId);
        if ($classroom === null) {
            throw new NotFoundException('Turma nao encontrada.');
        }

        $isMinor = $classroom['isMinor'];
        $logDiscipline = $isMinor ? null : $input->disciplineId;

        return $this->transactionManager->transactional(function () use ($input, $user, $classroom, $isMinor, $logDiscipline, $emitAuditLog): SaveClassContentsResult {
            $createdCourseClassId = null;
            if ($input->hasNewClassContent && $input->newCourseClass !== null) {
                $createdCourseClassId = $this->createCourseClassService->handle($input->newCourseClass, $user);
            }

            if ($input->isMonthMode()) {
                return $this->handleMonthMode($input, $user, $classroom, $isMinor, $logDiscipline, $emitAuditLog);
            }

            return $this->handleDayMode($input, $user, $classroom, $isMinor, $createdCourseClassId, $emitAuditLog);
        });
    }

    /**
     * @param array{id: int, name: string, isMinor: bool} $classroom
     */
    private function handleMonthMode(
        SaveClassContentsInput $input,
        UserContext $user,
        array $classroom,
        bool $isMinor,
        ?int $logDiscipline,
        bool $emitAuditLog,
    ): SaveClassContentsResult {
        $schedules = $this->repository->findMonthSchedules(
            classroomId: $classroom['id'],
            month: $input->month,
            year: $input->year,
            disciplineId: $input->disciplineId,
            isMinor: $isMinor,
        );

        /** @var array<int, array{id: int, day: int, month: int, year: int, classroomId: int, disciplineFk: ?int}> $firstScheduleByDay */
        $firstScheduleByDay = [];
        foreach ($schedules as $schedule) {
            if (!isset($firstScheduleByDay[$schedule['day']])) {
                $firstScheduleByDay[$schedule['day']] = $schedule;
            }
        }

        $before = $emitAuditLog
            ? $this->repository->countClassroomMonthContents($classroom['id'], $input->month, $input->year, $logDiscipline)
            : 0;

        $daysProcessed = 0;
        $contentsDeleted = 0;
        $contentsInserted = 0;

        foreach ($input->entries as $entry) {
            if (!isset($firstScheduleByDay[$entry['day']])) {
                continue;
            }
            $schedule = $firstScheduleByDay[$entry['day']];
            ++$daysProcessed;

            if ($input->updateDiaries) {
                $this->repository->updateScheduleDiary(
                    $schedule['id'],
                    $entry['diary'] === '' ? null : $entry['diary'],
                );

                foreach ($entry['students'] as $student) {
                    if ($student['diary'] !== '') {
                        $this->repository->upsertStudentDiary($schedule['id'], $student['id'], $student['diary']);
                    } else {
                        $this->repository->deleteStudentDiary($schedule['id'], $student['id']);
                    }
                }
            }

            $contentsDeleted += $this->repository->deleteUserClassContentsForSchedule($schedule['id'], $user->userId);

            $ownedContents = $this->repository->filterOwnedCourseClassIds($entry['contents'], $user->userId);
            $alreadyLinked = $this->repository->findLinkedCourseClassIdsForSchedule($schedule['id']);
            $toInsert = $this->contentPlan->resolveCourseClassIdsToInsert(
                $ownedContents,
                $alreadyLinked,
                $input->skipAlreadyLinked,
            );

            foreach ($toInsert as $courseClassId) {
                $this->repository->insertClassContent(
                    scheduleId: $schedule['id'],
                    courseClassId: $courseClassId,
                    day: $schedule['day'],
                    month: $schedule['month'],
                    year: $schedule['year'],
                    classroomId: $schedule['classroomId'],
                    disciplineFk: $schedule['disciplineFk'],
                );
                ++$contentsInserted;
            }
        }

        $logged = false;
        if ($emitAuditLog) {
            $after = $this->repository->countClassroomMonthContents($classroom['id'], $input->month, $input->year, $logDiscipline);
            $this->auditLogger->logMonthBatch(
                classroomId: $classroom['id'],
                classroomName: $classroom['name'],
                isMinor: $isMinor,
                disciplineId: $input->disciplineId,
                month: $input->month,
                year: $input->year,
                before: $before,
                after: $after,
            );
            $logged = true;
        }

        return new SaveClassContentsResult(
            daysProcessed: $daysProcessed,
            contentsDeleted: $contentsDeleted,
            contentsInserted: $contentsInserted,
            createdCourseClassId: null,
            logged: $logged,
        );
    }

    /**
     * @param array{id: int, name: string, isMinor: bool} $classroom
     */
    private function handleDayMode(
        SaveClassContentsInput $input,
        UserContext $user,
        array $classroom,
        bool $isMinor,
        ?int $createdCourseClassId,
        bool $emitAuditLog,
    ): SaveClassContentsResult {
        $day = $input->day ?? 1;
        $before = $emitAuditLog
            ? $this->repository->countTeacherDayContents($classroom['id'], $day, $input->month, $input->year, $user->userId)
            : 0;

        $schedule = $this->repository->findDaySchedule(
            classroomId: $classroom['id'],
            day: $day,
            month: $input->month,
            disciplineId: $input->disciplineId,
            isMinor: $isMinor,
        );
        if ($schedule === null) {
            throw new NotFoundException('Aula nao encontrada no quadro de horario para a data informada.');
        }

        $requestedContents = $input->entries[0]['contents'] ?? [];
        if ($createdCourseClassId !== null) {
            $requestedContents[] = $createdCourseClassId;
        }

        $contentsDeleted = $this->repository->deleteUserClassContentsForSchedule($schedule['id'], $user->userId);

        $ownedContents = $this->repository->filterOwnedCourseClassIds($requestedContents, $user->userId);
        $alreadyLinked = $this->repository->findLinkedCourseClassIdsForSchedule($schedule['id']);
        $toInsert = $this->contentPlan->resolveCourseClassIdsToInsert(
            $ownedContents,
            $alreadyLinked,
            $input->skipAlreadyLinked,
        );

        foreach ($toInsert as $courseClassId) {
            $this->repository->insertClassContent(
                scheduleId: $schedule['id'],
                courseClassId: $courseClassId,
                day: $schedule['day'],
                month: $schedule['month'],
                year: $schedule['year'],
                classroomId: $schedule['classroomId'],
                disciplineFk: $schedule['disciplineFk'],
            );
        }

        $logged = false;
        if ($emitAuditLog && $input->dateBr !== null) {
            $after = $this->repository->countTeacherDayContents($classroom['id'], $day, $input->month, $input->year, $user->userId);
            $this->auditLogger->logDayBatch(
                classroomId: $classroom['id'],
                classroomName: $classroom['name'],
                isMinor: $isMinor,
                disciplineId: $input->disciplineId,
                dateBr: $input->dateBr,
                before: $before,
                after: $after,
            );
            $logged = true;
        }

        return new SaveClassContentsResult(
            daysProcessed: 1,
            contentsDeleted: $contentsDeleted,
            contentsInserted: count($toInsert),
            createdCourseClassId: $createdCourseClassId,
            logged: $logged,
        );
    }
}
