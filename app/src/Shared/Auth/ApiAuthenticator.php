<?php

declare(strict_types=1);

namespace Tag\Shared\Auth;

use Tag\Shared\Exception\AccessDeniedException;

/**
 * Autentica uma requisição HTTP da API a partir do cabeçalho `Authorization`.
 *
 * - Retorna `null` quando a requisição chega sem credenciais (o controller decide se exige login).
 * - Lança `AccessDeniedException(..., 401)` quando credenciais são enviadas mas são inválidas ou expiradas.
 * - Retorna `AuthenticatedPrincipal` quando válidas.
 *
 * A implementação JWT entra no R3-API-03; nos testes de integração do R3-API-02 usa-se um autenticador falso.
 */
interface ApiAuthenticator
{
    /**
     * @throws AccessDeniedException com código 401 quando o token é inválido ou expirado
     */
    public function authenticate(?string $authorizationHeader): ?AuthenticatedPrincipal;
}
