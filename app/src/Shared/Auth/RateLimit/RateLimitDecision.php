<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\RateLimit;

/**
 * Resultado da checagem de limite de tentativas de autenticação.
 */
final readonly class RateLimitDecision
{
    public function __construct(
        public bool $allowed,
        public int $retryAfterSeconds,
        public int $attempts,
        public int $limit,
    ) {
    }
}
