<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Infrastructure\Yii;

use CDbCriteria;
use ClassDiaries;

use function is_array;
use function is_string;

/**
 * Repositorio Yii/ActiveRecord para observacao individual do aluno (`class_diaries`).
 *
 * Concreto e nao-`final` para permitir dubles em memoria nos testes unitarios de Application.
 * Nenhum ActiveRecord sai desta camada.
 */
class StudentDiaryRepository
{
    public function findDiaryText(int $scheduleId, int $studentId): string
    {
        $criteria = new CDbCriteria();
        $criteria->select = 'diary';
        $criteria->condition = 'schedule_fk = :schedule_fk AND student_fk = :student_fk';
        $criteria->params = [
            ':schedule_fk' => $scheduleId,
            ':student_fk' => $studentId,
        ];

        $row = ClassDiaries::model()->find($criteria);
        if (!$row instanceof ClassDiaries) {
            return '';
        }

        $rawDiary = $row->getAttribute('diary');

        return is_string($rawDiary) ? $rawDiary : '';
    }

    /**
     * Cria ou atualiza a observacao individual do aluno em uma aula.
     *
     * @return array{saved: bool, errors: array<string, list<string>>}
     */
    public function saveDiary(int $scheduleId, int $studentId, string $observation): array
    {
        $criteria = new CDbCriteria();
        $criteria->condition = 'schedule_fk = :schedule_fk AND student_fk = :student_fk';
        $criteria->params = [
            ':schedule_fk' => $scheduleId,
            ':student_fk' => $studentId,
        ];

        $row = ClassDiaries::model()->find($criteria);
        if (!$row instanceof ClassDiaries) {
            $row = new ClassDiaries();
            $row->schedule_fk = $scheduleId;
            $row->student_fk = $studentId;
        }

        $row->setAttribute('diary', $observation === '' ? null : $observation);
        if ($row->save()) {
            return ['saved' => true, 'errors' => []];
        }

        $normalizedErrors = [];
        $rawErrors = $row->getErrors();
        foreach ($rawErrors as $field => $messages) {
            if (!is_string($field) || !is_array($messages)) {
                continue;
            }
            $fieldMessages = [];
            foreach ($messages as $message) {
                if (is_string($message)) {
                    $fieldMessages[] = $message;
                }
            }
            $normalizedErrors[$field] = $fieldMessages;
        }

        return ['saved' => false, 'errors' => $normalizedErrors];
    }

    public function deleteDiary(int $scheduleId, int $studentId): void
    {
        $criteria = new CDbCriteria();
        $criteria->condition = 'schedule_fk = :schedule_fk AND student_fk = :student_fk';
        $criteria->params = [
            ':schedule_fk' => $scheduleId,
            ':student_fk' => $studentId,
        ];

        ClassDiaries::model()->deleteAll($criteria);
    }
}
