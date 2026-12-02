<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\Jwt;

use DateTimeImmutable;

/**
 * Access token JWT emitido pelo `JwtIssuer`.
 */
final readonly class AccessToken
{
    public function __construct(
        public string $token,
        public string $jti,
        public string $kid,
        public DateTimeImmutable $issuedAt,
        public DateTimeImmutable $expiresAt,
        public int $expiresIn,
    ) {
    }
}
