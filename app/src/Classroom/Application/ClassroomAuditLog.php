<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

/**
 * Porta do log de auditoria do cadastro de turma (tabela `log`), para o teste unitário do service poder trocá-la.
 */
interface ClassroomAuditLog
{
    /**
     * Registra a criação da turma (`crud` = 'C').
     */
    public function created(int $classroomId, ?string $name): void;
}
