<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Infrastructure\Yii;

use Log;

use function is_string;

/**
 * Adaptador Yii para auditoria em lote de conteudos ministrados (`Log::saveBatchAction('class', ...)`).
 *
 * Concreto e nao-`final` para permitir spies nos testes unitarios.
 */
class ClassContentAuditLogger
{
    public function logMonthBatch(
        int $classroomId,
        string $classroomName,
        bool $isMinor,
        ?int $disciplineId,
        int $month,
        int $year,
        int $before,
        int $after,
    ): void {
        $logDiscipline = $isMinor ? null : $disciplineId;
        $rawDiscipline = Log::disciplineLabel($logDiscipline);
        $disciplineLabel = is_string($rawDiscipline) ? $rawDiscipline : '';
        $rawMonth = Log::monthName($month);
        $monthLabel = is_string($rawMonth) ? $rawMonth : (string) $month;

        Log::saveBatchAction(
            'class',
            $classroomId,
            $before,
            $after,
            $classroomName . '|' . $disciplineLabel . '|' . $monthLabel . '/' . $year,
        );
    }

    public function logDayBatch(
        int $classroomId,
        string $classroomName,
        bool $isMinor,
        ?int $disciplineId,
        string $dateBr,
        int $before,
        int $after,
    ): void {
        $logDiscipline = $isMinor ? null : $disciplineId;
        $rawDiscipline = Log::disciplineLabel($logDiscipline);
        $disciplineLabel = is_string($rawDiscipline) ? $rawDiscipline : '';

        Log::saveBatchAction(
            'class',
            $classroomId,
            $before,
            $after,
            $classroomName . '|' . $disciplineLabel . '|' . $dateBr,
        );
    }
}
