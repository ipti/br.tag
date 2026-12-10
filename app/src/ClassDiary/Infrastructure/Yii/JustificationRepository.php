<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Infrastructure\Yii;

use CDbCriteria;
use ClassFaults;

/**
 * Repositorio Yii/ActiveRecord para leitura de falta e atualizacao de justificativa (`class_faults`).
 *
 * Concreto e nao-`final` para permitir dubles em memoria nos testes unitarios de Application.
 * Nenhum ActiveRecord sai desta camada.
 */
class JustificationRepository
{
    public function findFaultId(int $scheduleId, int $studentId): ?int
    {
        $criteria = new CDbCriteria();
        $criteria->select = 'id';
        $criteria->condition = 'schedule_fk = :schedule_fk AND student_fk = :student_fk';
        $criteria->params = [
            ':schedule_fk' => $scheduleId,
            ':student_fk' => $studentId,
        ];

        $fault = ClassFaults::model()->find($criteria);
        if (!$fault instanceof ClassFaults) {
            return null;
        }

        return $fault->id;
    }

    /**
     * Atualiza a justificativa da falta de um aluno em uma aula.
     *
     * Preserva o comportamento silencioso do `ClassFaults::save()` (limite de 200 caracteres
     * definido em `ClassFaults::rules()`): quando a validacao falha, devolve `saved: false`.
     *
     * @return array{found: bool, saved: bool}
     */
    public function updateJustification(int $scheduleId, int $studentId, ?string $justification): array
    {
        $criteria = new CDbCriteria();
        $criteria->condition = 'schedule_fk = :schedule_fk AND student_fk = :student_fk';
        $criteria->params = [
            ':schedule_fk' => $scheduleId,
            ':student_fk' => $studentId,
        ];

        $fault = ClassFaults::model()->find($criteria);
        if (!$fault instanceof ClassFaults) {
            return ['found' => false, 'saved' => false];
        }

        $fault->setAttribute('justification', $justification);
        $saved = $fault->save();

        return ['found' => true, 'saved' => $saved];
    }
}
