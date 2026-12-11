<?php

declare(strict_types=1);

namespace Tag\Classroom\Domain;

use Tag\Shared\Auth\SchoolScope;

/**
 * Qual escola vale ao cadastrar uma turma (SEC-2): a da sessão. A escola postada no formulário é ignorada.
 */
final class ClassroomSchoolPolicy
{
    /**
     * @param string|null $sessionSchool escola escolhida na sessão
     * @param string|null $postedSchool  escola que veio no POST (descartada)
     */
    public static function forCreation(?string $sessionSchool, ?string $postedSchool): ?string
    {
        return SchoolScope::resolve(true, $sessionSchool, $postedSchool);
    }
}
