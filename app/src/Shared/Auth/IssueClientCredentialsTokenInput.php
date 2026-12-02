<?php

declare(strict_types=1);

namespace Tag\Shared\Auth;

/**
 * Entrada da emissão de token M2M (`POST /api/v1/oauth/token`, `client_credentials`).
 */
final readonly class IssueClientCredentialsTokenInput
{
    public function __construct(
        public ?string $authorizationHeader,
        public ?string $grantType,
        public ?string $scope,
        public string $clientIp,
        public string $issuerHost,
        public string $tenant,
    ) {
    }
}
