<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\UserAuth;

/**
 * Entrada para `LogoutSessionService` (`POST /api/v1/auth/logout`).
 */
final readonly class LogoutSessionInput
{
    public function __construct(
        public ?string $sessionId,
    ) {
    }
}
