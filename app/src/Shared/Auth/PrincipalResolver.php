<?php

declare(strict_types=1);

namespace Tag\Shared\Auth;

/**
 * Carrega a identidade ativa (`LoginInfo` + escolas) correspondente às claims validadas de um JWT.
 */
interface PrincipalResolver
{
    public function resolve(Claims $claims): ?AuthenticatedPrincipal;
}
