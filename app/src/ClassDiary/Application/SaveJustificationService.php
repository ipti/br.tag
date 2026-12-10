<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\ClassDiary\Infrastructure\Yii\FrequencyAuditLogger;
use Tag\ClassDiary\Infrastructure\Yii\FrequencyRepository;
use Tag\ClassDiary\Infrastructure\Yii\JustificationRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;

use function count;

/**
 * Grava a justificativa de falta de um aluno, unificando:
 * - `ClassesController::actionSaveJustification` e `actionSaveJustifications`;
 * - `DefaultController::actionStudentClassDiary` / `SaveJustification::exec`.
 *
 * Preserva o limite silencioso de 200 caracteres de `ClassFaults::rules()` e
 * converte falta inexistente em `NotFoundException` (excecao de negocio).
 */
final class SaveJustificationService
{
    public function __construct(
        private readonly FrequencyRepository $frequencyRepository,
        private readonly JustificationRepository $justificationRepository,
        private readonly FrequencyAuditLogger $auditLogger,
    ) {
    }

    /**
     * @throws NotFoundException quando a turma, aula ou falta nao existe
     */
    public function handle(SaveJustificationInput $input, UserContext $user): SaveJustificationResult
    {
        $classroom = $this->frequencyRepository->findClassroom($input->classroomId);
        if ($classroom === null) {
            throw new NotFoundException('Turma nao encontrada.');
        }

        $isMinor = $classroom['isMinor'];
        $schedules = $this->resolveSchedules($input, $classroom['id'], $isMinor);

        $normalizedText = $input->justification === '' ? null : $input->justification;
        $savedCount = 0;

        foreach ($schedules as $schedule) {
            $update = $this->justificationRepository->updateJustification(
                scheduleId: $schedule['id'],
                studentId: $input->studentId,
                justification: $normalizedText,
            );
            if (!$update['found']) {
                throw new NotFoundException('Falta nao encontrada para o aluno na aula informada.');
            }
            if ($update['saved']) {
                ++$savedCount;
            }
        }

        $logged = false;
        if ($schedules !== []) {
            $studentLabel = $this->frequencyRepository->findStudentName($input->studentId)
                ?? (string) $input->studentId;

            $this->auditLogger->log(
                classroomId: $classroom['id'],
                classroomName: $classroom['name'],
                isMinor: $isMinor,
                disciplineFk: $input->disciplineId ?? $schedules[0]['disciplineFk'],
                day: $input->day,
                month: $input->month,
                year: $input->year,
                studentLabel: $studentLabel,
                crud: 'U',
            );
            $logged = true;
        }

        return new SaveJustificationResult(
            schedulesProcessed: count($schedules),
            savedCount: $savedCount,
            logged: $logged,
        );
    }

    /**
     * @return list<array{id: int, disciplineFk: ?int}>
     */
    private function resolveSchedules(SaveJustificationInput $input, int $classroomId, bool $isMinor): array
    {
        if ($input->allSchedulesOfDay || $isMinor) {
            if ($input->filterByYear) {
                return $this->frequencyRepository->findSchedulesForDay(
                    $classroomId,
                    $input->day,
                    $input->month,
                    $input->year,
                );
            }

            return $this->frequencyRepository->findSchedulesForDayWithoutYear(
                $classroomId,
                $input->day,
                $input->month,
            );
        }

        if ($input->schedule === null) {
            throw new NotFoundException('Horario da aula nao informado.');
        }

        $schedule = $input->filterByYear
            ? $this->frequencyRepository->findSchedule(
                $classroomId,
                $input->day,
                $input->month,
                $input->year,
                $input->schedule,
            )
            : $this->frequencyRepository->findScheduleWithoutYear(
                $classroomId,
                $input->day,
                $input->month,
                $input->schedule,
            );

        if ($schedule === null) {
            throw new NotFoundException('Aula nao encontrada.');
        }

        return [$schedule];
    }
}
