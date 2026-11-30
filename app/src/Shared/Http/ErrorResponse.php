<?php

declare(strict_types=1);

namespace Tag\Shared\Http;

/**
 * Resposta de erro pronta para virar JSON: o status HTTP e o corpo.
 */
final readonly class ErrorResponse
{
    /**
     * @param array<string, mixed> $body
     */
    public function __construct(
        public int $status,
        public array $body,
    ) {
    }
}
