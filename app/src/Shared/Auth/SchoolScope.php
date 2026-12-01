<?php

declare(strict_types=1);

namespace Tag\Shared\Auth;

/**
 * Qual escola vale numa operação em que o perfil pode estar preso à escola da sessão.
 *
 * O servidor é quem decide: o formulário só pré-preenche. Quem está preso (o gerente do almoxarifado) usa sempre a
 * escola da sessão, e o que veio no POST é ignorado. Quem não está preso (administrador e demais perfis) continua
 * escolhendo a escola.
 */
final class SchoolScope
{
    /**
     * @param bool        $lockedToSessionSchool o perfil só age na escola da sessão (papel `manager`)
     * @param string|null $sessionSchool         escola escolhida na sessão (`user->school`)
     * @param string|null $requestedSchool       escola que veio no POST (já lida do corpo, sem validação)
     */
    public static function resolve(bool $lockedToSessionSchool, ?string $sessionSchool, ?string $requestedSchool): ?string
    {
        $school = $lockedToSessionSchool ? $sessionSchool : $requestedSchool;

        return $school === '' ? null : $school;
    }
}
