<?php

declare(strict_types=1);

namespace Tag\Classroom\Domain;

use function implode;

/**
 * Quando a exclusão de uma turma é recusada (regra de `DefaultController::actionDelete`).
 *
 * Informa todos os impedimentos presentes (matrículas e/ou professores vinculados) na mesma resposta (#1454).
 */
final class ClassroomDeletionPolicy
{
    public const string ENROLLMENTS_MESSAGE = 'Não foi possível excluir a turma porque existem alunos matriculados.';

    public const string TEACHERS_MESSAGE = 'Não se pode remover turma com professores vinculados.';

    /**
     * A mensagem da recusa, ou `null` quando a turma pode ser excluída.
     */
    public static function refusal(int $enrollmentCount, int $teachingAssignmentCount): ?string
    {
        $messages = [];
        if ($enrollmentCount > 0) {
            $messages[] = self::ENROLLMENTS_MESSAGE;
        }

        if ($teachingAssignmentCount > 0) {
            $messages[] = self::TEACHERS_MESSAGE;
        }

        return $messages === [] ? null : implode(' ', $messages);
    }
}
