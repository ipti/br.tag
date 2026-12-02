<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\ApiClient;

/**
 * Credenciais internas de um cliente M2M (`api_client` + estado do usuário de serviço) para autenticação OAuth.
 *
 * Mantido separado de `ApiClientSummary` para que listagens administrativas nunca consultem `secret_hash`.
 */
final readonly class ApiClientCredentials
{
    /**
     * @param list<string>      $scopes
     * @param list<string>|null $allowedSchools
     */
    public function __construct(
        public int $id,
        public string $clientId,
        public string $name,
        public string $secretHash,
        public array $scopes,
        public ?array $allowedSchools,
        public int $serviceUserId,
        public string $serviceUsername,
        public bool $active,
        public bool $serviceUserActive,
    ) {
    }
}
