<?php

declare(strict_types=1);

namespace Tag\Shared\Auth;

/**
 * Resposta de emissão de token M2M (RFC 6749 seção 5.1).
 */
final readonly class IssueClientCredentialsTokenResult
{
    public function __construct(
        public string $accessToken,
        public string $tokenType,
        public int $expiresIn,
        public string $scope,
    ) {
    }

    /**
     * @return array{access_token: string, token_type: string, expires_in: int, scope: string}
     */
    public function toArray(): array
    {
        return [
            'access_token' => $this->accessToken,
            'token_type' => $this->tokenType,
            'expires_in' => $this->expiresIn,
            'scope' => $this->scope,
        ];
    }
}
