<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\ApiClient;

use DateTimeImmutable;

/**
 * Contrato de persistência para clientes M2M (`api_client`) e seus usuários de serviço (`users`).
 */
interface ApiClientRepository
{
    public function createServiceUser(string $name, string $username, string $unusablePassword, DateTimeImmutable $now): int;

    /**
     * @param list<string>      $scopes
     * @param list<string>|null $allowedSchools
     */
    public function insertClient(
        string $clientId,
        string $name,
        string $secretHash,
        array $scopes,
        ?array $allowedSchools,
        int $serviceUserId,
        DateTimeImmutable $now,
    ): int;

    /**
     * @return list<ApiClientSummary>
     */
    public function findAll(): array;

    public function findByClientId(string $clientId): ?ApiClientSummary;

    public function findCredentialsByClientId(string $clientId): ?ApiClientCredentials;

    public function touchLastUsedAt(int $id, DateTimeImmutable $usedAt): void;

    public function deactivateClientAndServiceUser(string $clientId, int $serviceUserId): void;
}
