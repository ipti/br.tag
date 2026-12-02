<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\ApiClient;

use DateTimeImmutable;

/**
 * Resumo público de um cliente M2M (nunca carrega `secret_hash` nem o segredo em claro).
 */
final readonly class ApiClientSummary
{
    /**
     * @param list<string>      $scopes
     * @param list<string>|null $allowedSchools `null` significa todas as escolas do tenant
     */
    public function __construct(
        public int $id,
        public string $clientId,
        public string $name,
        public array $scopes,
        public ?array $allowedSchools,
        public int $serviceUserId,
        public string $serviceUsername,
        public bool $active,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $lastUsedAt,
    ) {
    }
}
