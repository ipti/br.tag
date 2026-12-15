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

    /**
     * Registra a atualização da turma (`classroom`, `crud` = 'U').
     */
    public function updated(int $classroomId, ?string $name): void;

    /**
     * Registra a troca do calendário da turma (`classroom_calendar`, `crud` = 'U').
     */
    public function calendarChanged(int $classroomId, ?string $name): void;

    /**
     * Registra a troca da regra de nota da turma (`classroom_grade_rules`, `crud` = 'U').
     */
    public function gradeRuleChanged(int $classroomId, ?string $name): void;

    /**
     * Registra a exclusão dos registros de AEE vinculados à turma (`student_aee_record`, `crud` = 'D').
     */
    public function aeeRecordsDeleted(int $classroomId, ?string $name, int $deletedCount): void;

    /**
     * Registra a exclusão da turma (`classroom`, `crud` = 'D').
     */
    public function deleted(int $classroomId, ?string $name): void;
}
