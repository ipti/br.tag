<?php

declare(strict_types=1);

namespace Tag\Shared\Auth;

/**
 * Registro de auditoria da emissão de tokens (sem gravar segredos nem o JWT emitido).
 */
interface AuthAuditLogger
{
    /**
     * @param list<string> $scopes
     */
    public function logTokenIssued(
        string $clientId,
        int $serviceUserId,
        array $scopes,
        string $jti,
        string $tenant,
    ): void;
}
