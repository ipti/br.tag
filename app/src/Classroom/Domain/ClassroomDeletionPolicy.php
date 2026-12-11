<?php

declare(strict_types=1);

namespace Tag\Classroom\Domain;

/**
 * Quando a exclusão de uma turma é recusada (regra de `DefaultController::actionDelete`, R4-CLASSROOM-12).
 *
 * Só a primeira recusa vale, nesta ordem: matrículas (de qualquer status) e depois professores vinculados. Com as duas
 * coisas na turma, só a mensagem das matrículas sai (issue #1454: o usuário só descobre os professores depois de remover
 * os alunos); preservado de propósito.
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
        if ($enrollmentCount > 0) {
            return self::ENROLLMENTS_MESSAGE;
        }

        if ($teachingAssignmentCount > 0) {
            return self::TEACHERS_MESSAGE;
        }

        return null;
    }
}
