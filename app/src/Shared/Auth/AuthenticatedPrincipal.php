<?php

declare(strict_types=1);

namespace Tag\Shared\Auth;

/**
 * Resultado da autenticação de uma requisição da API: claims do token + identidade legada em memória.
 */
final readonly class AuthenticatedPrincipal
{
    /**
     * @param list<SchoolRef> $usersSchools escolas às quais o sujeito tem acesso (contrato `SchoolRef`)
     * @param bool            $hardfoot     restrição por escola (`true` = fail-closed; `false` só opt-in para papéis irrestritos)
     */
    public function __construct(
        public Claims $claims,
        public LoginInfo $login,
        public array $usersSchools = [],
        public bool $hardfoot = true,
    ) {
    }
}
