<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\RefreshToken;

/**
 * Refresh token recém-emitido ou rotacionado: `$rawToken` (opaco, 256 bits) só é entregue uma vez ao cliente.
 */
final readonly class IssuedRefreshToken
{
    public function __construct(
        public string $rawToken,
        public RefreshTokenRecord $record,
    ) {
    }
}
