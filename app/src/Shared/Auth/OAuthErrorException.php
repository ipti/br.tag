<?php

declare(strict_types=1);

namespace Tag\Shared\Auth;

use RuntimeException;

use function array_merge;
use function max;

/**
 * Erro no formato OAuth 2.0 (RFC 6749 seção 5.2) devolvido por `POST /api/v1/oauth/token`.
 *
 * Toda resposta de erro do endpoint de token inclui `Cache-Control: no-store` e `Pragma: no-cache`.
 */
final class OAuthErrorException extends RuntimeException
{
    /** @var array<string, string> */
    public const array NO_STORE_HEADERS = [
        'Cache-Control' => 'no-store',
        'Pragma' => 'no-cache',
    ];

    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $statusCode,
        public readonly string $oauthError,
        public readonly string $errorDescription,
        public readonly array $headers = [],
    ) {
        parent::__construct($errorDescription, $statusCode);
    }

    public static function invalidClient(): self
    {
        return new self(
            statusCode: 401,
            oauthError: 'invalid_client',
            errorDescription: 'Credenciais do cliente inválidas.',
            headers: array_merge(self::NO_STORE_HEADERS, [
                'WWW-Authenticate' => 'Basic realm="TAG API"',
            ]),
        );
    }

    public static function invalidRequest(string $description): self
    {
        return new self(
            statusCode: 400,
            oauthError: 'invalid_request',
            errorDescription: $description,
            headers: self::NO_STORE_HEADERS,
        );
    }

    public static function unsupportedGrantType(): self
    {
        return new self(
            statusCode: 400,
            oauthError: 'unsupported_grant_type',
            errorDescription: 'Apenas grant_type=client_credentials é suportado.',
            headers: self::NO_STORE_HEADERS,
        );
    }

    public static function invalidScope(): self
    {
        return new self(
            statusCode: 400,
            oauthError: 'invalid_scope',
            errorDescription: 'Escopo solicitado não permitido para este cliente.',
            headers: self::NO_STORE_HEADERS,
        );
    }

    public static function rateLimitExceeded(int $retryAfterSeconds): self
    {
        return new self(
            statusCode: 429,
            oauthError: 'rate_limit_exceeded',
            errorDescription: 'Limite de tentativas excedido. Tente novamente mais tarde.',
            headers: array_merge(self::NO_STORE_HEADERS, [
                'Retry-After' => (string) max(1, $retryAfterSeconds),
            ]),
        );
    }

    /**
     * @return array{error: string, error_description: string}
     */
    public function toPayload(): array
    {
        return [
            'error' => $this->oauthError,
            'error_description' => $this->errorDescription,
        ];
    }
}
