<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\ClassDiary\Infrastructure\Yii\FrequencyRepository;
use Tag\ClassDiary\Infrastructure\Yii\JustificationRepository;
use Tag\ClassDiary\Infrastructure\Yii\StudentDiaryRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;

/**
 * Consulta os dados do diario individual do aluno (nome, existencia de falta na aula
 * e observacao individual) para `DefaultController::actionStudentClassDiary`.
 */
final class GetStudentDiaryService
{
    public function __construct(
        private readonly FrequencyRepository $frequencyRepository,
        private readonly JustificationRepository $justificationRepository,
        private readonly StudentDiaryRepository $diaryRepository,
    ) {
    }

    /**
     * @throws NotFoundException quando a turma nao existe
     */
    public function handle(GetStudentDiaryInput $input, UserContext $user): GetStudentDiaryResult
    {
        $classroom = $this->frequencyRepository->findClassroom($input->classroomId);
        if ($classroom === null) {
            throw new NotFoundException('Turma nao encontrada.');
        }

        $studentName = $this->frequencyRepository->findStudentName($input->studentId) ?? '';

        $faultSchedule = $this->frequencyRepository->findAvailableScheduleForFault(
            classroomId: $classroom['id'],
            day: $input->day,
            month: $input->month,
            disciplineId: $input->disciplineId,
            scheduleNumber: $input->schedule,
            isMinor: $classroom['isMinor'],
        );

        $hasFault = false;
        if ($faultSchedule !== null) {
            $hasFault = $this->justificationRepository->findFaultId($faultSchedule['id'], $input->studentId) !== null;
        }

        $diarySchedule = $this->frequencyRepository->findFirstAvailableScheduleForDate(
            classroomId: $classroom['id'],
            day: $input->day,
            month: $input->month,
            disciplineId: $input->disciplineId,
            isMinor: $classroom['isMinor'],
            orderBySchedule: false,
        );

        $observation = '';
        if ($diarySchedule !== null) {
            $observation = $this->diaryRepository->findDiaryText($diarySchedule['id'], $input->studentId);
        }

        return new GetStudentDiaryResult(
            studentId: $input->studentId,
            studentName: $studentName,
            hasFault: $hasFault,
            observation: $observation,
        );
    }
}
