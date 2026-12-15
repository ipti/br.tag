<?php

declare(strict_types=1);

namespace Tag\Classroom\Infrastructure\Yii;

use Log;
use Tag\Classroom\Application\ClassroomAuditLog;

/**
 * Log de auditoria da turma na tabela `log` (usuário e escola vêm da sessão, como em todo o legado).
 *
 * Não é `final` para o teste poder substituí-la por um dublê.
 */
class YiiClassroomAuditLog implements ClassroomAuditLog
{
    public function created(int $classroomId, ?string $name): void
    {
        Log::saveAction('classroom', $classroomId, 'C', $name);
    }

    public function updated(int $classroomId, ?string $name): void
    {
        Log::saveAction('classroom', $classroomId, 'U', $name);
    }

    public function calendarChanged(int $classroomId, ?string $name): void
    {
        Log::saveAction('classroom_calendar', $classroomId, 'U', $name);
    }

    public function gradeRuleChanged(int $classroomId, ?string $name): void
    {
        Log::saveAction('classroom_grade_rules', $classroomId, 'U', $name);
    }

    public function aeeRecordsDeleted(int $classroomId, ?string $name, int $deletedCount): void
    {
        $suffix = $deletedCount === 1 ? '1 registro de AEE' : "{$deletedCount} registros de AEE";
        $info = $name !== null && $name !== '' ? "{$name} ({$suffix})" : $suffix;
        Log::saveAction('student_aee_record', $classroomId, 'D', $info);
    }

    public function deleted(int $classroomId, ?string $name): void
    {
        Log::saveAction('classroom', $classroomId, 'D', $name);
    }
}
