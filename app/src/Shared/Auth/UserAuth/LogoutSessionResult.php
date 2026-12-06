<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\UserAuth;

/**
 * Saída de `LogoutSessionService` (operação idempotente; resposta HTTP 204).
 */
final readonly class LogoutSessionResult
{
    public function __construct(
        public bool $revoked,
    ) {
    }
}
