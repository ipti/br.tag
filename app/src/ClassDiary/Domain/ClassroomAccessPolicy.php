<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Domain;

use Tag\Shared\Auth\UserContext;

/**
 * Política de autorização por turma para o diário de classe.
 *
 * Regras:
 * - Sessão sem escola ou sem ano: nega (fail-closed).
 * - Todos os perfis: turma deve pertencer à escola e ao ano da sessão.
 * - Professor (papel `instructor`): além disso, deve lecionar na turma (linha em `instructor_teaching_data`).
 *
 * Pura: sem Yii::app(), sem ActiveRecord, sem superglobais.
 */
final class ClassroomAccessPolicy
{
    public function isAllowed(UserContext $user, ClassroomAccessFacts $facts): bool
    {
        if ($user->school === null || $user->year === null) {
            return false;
        }

        if ($facts->schoolInep !== $user->school || $facts->year !== $user->year) {
            return false;
        }

        if ($user->hasRole('instructor') && !$facts->userTeachesInClassroom) {
            return false;
        }

        return true;
    }
}
