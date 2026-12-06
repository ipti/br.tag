<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\UserAuth;

use Tag\Shared\Exception\ValidationFailedException;

use function is_string;
use function trim;

/**
 * Entrada validada para `RefreshUserTokenService` (`POST /api/v1/auth/refresh`).
 */
final readonly class RefreshUserTokenInput
{
    public function __construct(
        public string $refreshToken,
        public string $clientIp,
        public string $issuerHost,
        public string $tenant,
    ) {
    }

    /**
     * @param array<mixed> $body
     *
     * @throws ValidationFailedException quando `refresh_token` estiver ausente ou vazio
     */
    public static function fromPayload(
        array $body,
        string $clientIp,
        string $issuerHost,
        string $tenant,
    ): self {
        $raw = $body['refresh_token'] ?? null;
        $token = is_string($raw) ? trim($raw) : '';
        if ($token === '') {
            throw new ValidationFailedException(
                ['refresh_token' => ['Informe o refresh token.']],
                'Refresh token obrigatório.',
            );
        }

        return new self(
            refreshToken: $token,
            clientIp: $clientIp,
            issuerHost: $issuerHost,
            tenant: $tenant,
        );
    }
}
