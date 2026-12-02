<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\Infrastructure\Yii;

use Tag\Shared\Auth\AuthAuditLogger;
use TLog;

use function implode;

/**
 * Adaptador de auditoria de autenticação sobre `TLog` (nunca registra o token nem o segredo).
 */
final class YiiTLogAuthAuditLogger implements AuthAuditLogger
{
    public function logTokenIssued(
        string $clientId,
        int $serviceUserId,
        array $scopes,
        string $jti,
        string $tenant,
    ): void {
        TLog::info('Token M2M emitido', [
            'client_id' => $clientId,
            'service_user_id' => $serviceUserId,
            'scopes' => implode(' ', $scopes),
            'jti' => $jti,
            'tenant' => $tenant,
        ]);
    }
}
