<?php

declare(strict_types=1);

namespace Tag\Shared\Auth;

use RuntimeException;

/**
 * Lançada quando um endpoint de autenticação de pessoa excede a janela de rate limit.
 *
 * O controller a traduz em HTTP 429 `application/problem+json` com `Retry-After` (o `ApiExceptionMapper` não
 * conhece este tipo, por isso ela não deve escapar da action).
 */
final class RateLimitExceededException extends RuntimeException
{
    public function __construct(
        public readonly int $retryAfterSeconds,
        string $message = 'Limite de tentativas excedido. Tente novamente em instantes.',
    ) {
        parent::__construct($message, 429);
    }
}
