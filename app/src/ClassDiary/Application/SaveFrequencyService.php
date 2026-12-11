<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\ClassDiary\Domain\FaultEligibilityPolicy;
use Tag\ClassDiary\Infrastructure\Yii\FrequencyAuditLogger;
use Tag\ClassDiary\Infrastructure\Yii\FrequencyRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;

use function count;

/**
 * Unifica o lancamento e a remocao de frequencia das tres entradas legadas:
 * - `ClassesController::actionSaveFrequency`
 * - `ClassesController::actionSaveFrequencies`
 * - `DefaultController::actionSaveFresquency`
 *
 * Sem `Yii::app()`, sem `$_POST` e sem sessao.
 */
final class SaveFrequencyService
{
    public function __construct(
        private readonly FrequencyRepository $repository,
        private readonly FaultEligibilityPolicy $eligibilityPolicy,
        private readonly FrequencyAuditLogger $auditLogger,
        private readonly TransactionManager $transactionManager,
    ) {
    }

    /**
     * @throws AccessDeniedException     quando o contexto de usuario nao tem id valido
     * @throws NotFoundException         quando a turma ou a aula nao existe
     * @throws ValidationFailedException quando falta disciplina obrigatoria na etapa maior
     */
    public function handle(SaveFrequencyInput $input, UserContext $user): SaveFrequencyResult
    {
        if ($user->userId <= 0) {
            throw new AccessDeniedException('Usuario nao autenticado.');
        }

        $classroom = $this->repository->findClassroom($input->classroomId);
        if ($classroom === null) {
            throw new NotFoundException('Turma nao encontrada.');
        }

        $schedules = $this->resolveTargetSchedules($input, $classroom['isMinor']);
        if (!$classroom['isMinor'] && $schedules === []) {
            throw new NotFoundException('Aula nao encontrada no quadro de horario.');
        }

        return $this->transactionManager->transactional(
            fn (): SaveFrequencyResult => $this->persistAndLog($input, $classroom, $schedules),
        );
    }

    /**
     * @return list<array{id: int, disciplineFk: ?int}>
     * @throws ValidationFailedException
     */
    private function resolveTargetSchedules(SaveFrequencyInput $input, bool $isMinor): array
    {
        if ($isMinor) {
            return $this->repository->findSchedulesForDay(
                $input->classroomId,
                $input->day,
                $input->month,
                $input->year,
            );
        }

        if ($input->allSchedulesOfDay) {
            if ($input->disciplineId === null) {
                throw new ValidationFailedException(
                    ['discipline' => ['Disciplina obrigatoria para lancar frequencia em lote na etapa maior.']],
                    'Disciplina obrigatoria na etapa maior.',
                );
            }

            return $this->repository->findSchedulesForDay(
                $input->classroomId,
                $input->day,
                $input->month,
                $input->year,
                $input->disciplineId,
            );
        }

        if ($input->schedule === null) {
            return [];
        }

        $schedule = $this->repository->findSchedule(
            $input->classroomId,
            $input->day,
            $input->month,
            $input->year,
            $input->schedule,
        );

        return $schedule !== null ? [$schedule] : [];
    }

    /**
     * @param array{id: int, name: string, isMinor: bool} $classroom
     * @param list<array{id: int, disciplineFk: ?int}>    $schedules
     */
    private function persistAndLog(
        SaveFrequencyInput $input,
        array $classroom,
        array $schedules,
    ): SaveFrequencyResult {
        $faultsCreated = $this->applyToSchedules($input, $schedules);
        $shouldLog = $schedules !== [] || $input->logWhenScheduleMissing;

        if ($shouldLog) {
            $disciplineFk = $schedules[0]['disciplineFk'] ?? null;
            $studentLabel = $this->resolveStudentLabel($input);
            $this->auditLogger->log(
                classroomId: $classroom['id'],
                classroomName: $classroom['name'],
                isMinor: $classroom['isMinor'],
                disciplineFk: $disciplineFk,
                day: $input->day,
                month: $input->month,
                year: $input->year,
                studentLabel: $studentLabel,
                crud: $input->fault ? 'C' : 'D',
            );
        }

        return new SaveFrequencyResult(
            classroomId: $classroom['id'],
            schedulesProcessed: count($schedules),
            faultsCreated: $faultsCreated,
            logged: $shouldLog,
        );
    }

    /**
     * @param list<array{id: int, disciplineFk: ?int}> $schedules
     */
    private function applyToSchedules(SaveFrequencyInput $input, array $schedules): int
    {
        if ($schedules === []) {
            return 0;
        }

        if ($input->studentId !== null) {
            return $this->applyForIndividualStudent($input, $schedules, $input->studentId, $input->fault);
        }

        if (!$input->batchWhenStudentMissing) {
            return 0;
        }

        return $this->applyForWholeClassroom($input, $schedules);
    }

    /**
     * Lancamento individual idempotente (#1375) com validacao de elegibilidade da matricula (#1376).
     *
     * @param list<array{id: int, disciplineFk: ?int}> $schedules
     */
    private function applyForIndividualStudent(
        SaveFrequencyInput $input,
        array $schedules,
        int $studentId,
        bool $fault,
    ): int {
        if (!$fault) {
            foreach ($schedules as $schedule) {
                $this->repository->deleteStudentFaults($schedule['id'], $studentId);
            }

            return 0;
        }

        $enrollment = null;
        foreach ($this->repository->findEnrollments($input->classroomId) as $candidate) {
            if ($candidate['studentId'] === $studentId) {
                $enrollment = $candidate;
                break;
            }
        }

        if (
            $enrollment === null
            || !$this->eligibilityPolicy->isEligible($enrollment['window'], $input->classDate(), true)
        ) {
            return 0;
        }

        $created = 0;
        foreach ($schedules as $schedule) {
            if (!$this->repository->hasFault($schedule['id'], $studentId)) {
                $this->repository->insertFault($schedule['id'], $studentId);
                $created++;
            }
        }

        return $created;
    }

    /**
     * @param list<array{id: int, disciplineFk: ?int}> $schedules
     */
    private function applyForWholeClassroom(SaveFrequencyInput $input, array $schedules): int
    {
        if (!$input->fault) {
            foreach ($schedules as $schedule) {
                $this->repository->deleteAllScheduleFaults($schedule['id']);
            }

            return 0;
        }

        $enrollments = $this->repository->findEnrollments($input->classroomId);
        $classDate = $input->classDate();
        $created = 0;

        foreach ($schedules as $schedule) {
            foreach ($enrollments as $enrollment) {
                if (
                    !$this->repository->hasFault($schedule['id'], $enrollment['studentId'])
                    && $this->eligibilityPolicy->isEligible($enrollment['window'], $classDate, true)
                ) {
                    $this->repository->insertFault($schedule['id'], $enrollment['studentId']);
                    $created++;
                }
            }
        }

        return $created;
    }

    private function resolveStudentLabel(SaveFrequencyInput $input): string
    {
        if ($input->studentId !== null) {
            return $this->repository->findStudentName($input->studentId) ?? (string) $input->studentId;
        }

        return $input->batchWhenStudentMissing ? 'todos os alunos' : '';
    }
}
