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
}
