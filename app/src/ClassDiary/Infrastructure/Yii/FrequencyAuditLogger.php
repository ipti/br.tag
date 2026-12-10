<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Infrastructure\Yii;

use Log;

use function is_string;
use function sprintf;

/**
 * Adaptador de auditoria para lancamento/remocao de frequencia via `Log::saveAction`.
 *
 * Concreto e nao-`final` para permitir dubles em memoria nos testes unitarios de Application.
 */
class FrequencyAuditLogger
{
    public function log(
        int $classroomId,
        string $classroomName,
        bool $isMinor,
        ?int $disciplineFk,
        int $day,
        int $month,
        int $year,
        string $studentLabel,
        string $crud,
    ): void {
        $date = sprintf('%02d/%02d/%04d', $day, $month, $year);
        $rawDisciplineLabel = Log::disciplineLabel($isMinor ? null : $disciplineFk);
        $disciplineLabel = is_string($rawDisciplineLabel) ? $rawDisciplineLabel : '';
        $info = sprintf('%s|%s|%s|%s', $classroomName, $disciplineLabel, $date, $studentLabel);

        Log::saveAction('frequency', $classroomId, $crud, $info);
    }
}
