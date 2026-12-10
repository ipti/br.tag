<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\ClassDiary\Infrastructure\Yii\FrequencyRepository;
use Tag\ClassDiary\Infrastructure\Yii\StudentDiaryRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;

/**
 * Cria, atualiza ou remove a observacao individual do aluno (`class_diaries`).
 *
 * Passo 8 (decisao da pergunta 10(c) registrada em 2026-12-10): lanca
 * `ValidationFailedException` quando a persistencia falha por validacao.
 */
final class SaveStudentObservationService
{
    public function __construct(
        private readonly FrequencyRepository $frequencyRepository,
        private readonly StudentDiaryRepository $diaryRepository,
    ) {
    }

    /**
     * @return array{saved: bool, deleted: bool, errors: array<string, list<string>>}
     * @throws NotFoundException         quando a turma ou a aula nao existe
     * @throws ValidationFailedException quando a validacao do registro falha
     */
    public function handle(SaveStudentObservationInput $input, UserContext $user): array
    {
        $classroom = $this->frequencyRepository->findClassroom($input->classroomId);
        if ($classroom === null) {
            throw new NotFoundException('Turma nao encontrada.');
        }

        $schedule = $this->frequencyRepository->findFirstAvailableScheduleForDate(
            classroomId: $classroom['id'],
            day: $input->day,
            month: $input->month,
            disciplineId: $input->disciplineId,
            isMinor: $classroom['isMinor'],
            orderBySchedule: true,
        );

        if ($schedule === null) {
            throw new NotFoundException('Aula nao encontrada para a observacao do aluno.');
        }

        if ($input->observation === '') {
            $this->diaryRepository->deleteDiary($schedule['id'], $input->studentId);

            return [
                'saved' => true,
                'deleted' => true,
                'errors' => [],
            ];
        }

        $result = $this->diaryRepository->saveDiary(
            scheduleId: $schedule['id'],
            studentId: $input->studentId,
            observation: $input->observation,
        );

        if (!$result['saved']) {
            throw new ValidationFailedException($result['errors'], 'Nao foi possivel salvar a observacao do aluno.');
        }

        return [
            'saved' => true,
            'deleted' => false,
            'errors' => [],
        ];
    }
}
