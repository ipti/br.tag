<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\ApiClient;

use DateTimeZone;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use Ramsey\Uuid\Uuid;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Exception\NotFoundException;

use function bin2hex;
use function in_array;
use function mb_strlen;
use function mb_substr;
use function password_hash;
use function preg_match;
use function random_bytes;
use function str_replace;
use function substr;
use function trim;

use const PASSWORD_BCRYPT;

/**
 * Caso de uso para gestão de clientes M2M (`api_client` + usuário de serviço sem papel RBAC).
 */
final class ApiClientManager
{
    public function __construct(
        private readonly ApiClientRepository $repository,
        private readonly TransactionManager $transactions,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Cria um novo cliente M2M e seu usuário de serviço (senha inutilizável, sem `auth_assignment` nem `users_school`).
     *
     * @param list<string>      $scopes
     * @param list<string>|null $allowedSchools `null` permite todas as escolas do tenant
     */
    public function create(string $name, array $scopes, ?array $allowedSchools = null): CreatedApiClient
    {
        $cleanName = trim($name);
        if ($cleanName === '') {
            throw new InvalidArgumentException('O nome do cliente M2M (--name) é obrigatório.');
        }
        if (mb_strlen($cleanName) > 150) {
            throw new InvalidArgumentException('O nome do cliente M2M (--name) não pode ultrapassar 150 caracteres.');
        }

        $cleanScopes = $this->normalizeNonEmptyList($scopes, 'Informe ao menos um escopo válido (--scopes).', rejectWhitespace: true);
        $cleanSchools = $allowedSchools !== null
            ? $this->normalizeNonEmptyList($allowedSchools, 'Lista de escolas (--allowed-schools) contém valor vazio.')
            : null;

        $clientId = Uuid::uuid4()->toString();
        // `users.username` tem limite VARCHAR(32): `api-client-` (11) + 16 hex = 27 caracteres.
        $serviceUsername = 'api-client-' . substr(str_replace('-', '', $clientId), 0, 16);
        $serviceUserName = 'API Client: ' . mb_substr($cleanName, 0, 130);
        // Prefixo `!` + 64 hex: rejeitado tanto por `password_verify()` quanto por `UserIdentity::isMd5()` (32 hex).
        $unusablePassword = '!' . bin2hex(random_bytes(32));

        $rawSecret = bin2hex(random_bytes(32));
        $secretHash = password_hash($rawSecret, PASSWORD_BCRYPT, ['cost' => 10]);
        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));

        $summary = $this->transactions->transactional(function () use (
            $clientId,
            $cleanName,
            $secretHash,
            $cleanScopes,
            $cleanSchools,
            $serviceUserName,
            $serviceUsername,
            $unusablePassword,
            $now,
        ): ApiClientSummary {
            $serviceUserId = $this->repository->createServiceUser($serviceUserName, $serviceUsername, $unusablePassword, $now);
            $id = $this->repository->insertClient(
                clientId: $clientId,
                name: $cleanName,
                secretHash: $secretHash,
                scopes: $cleanScopes,
                allowedSchools: $cleanSchools,
                serviceUserId: $serviceUserId,
                now: $now,
            );

            return new ApiClientSummary(
                id: $id,
                clientId: $clientId,
                name: $cleanName,
                scopes: $cleanScopes,
                allowedSchools: $cleanSchools,
                serviceUserId: $serviceUserId,
                serviceUsername: $serviceUsername,
                active: true,
                createdAt: $now,
                lastUsedAt: null,
            );
        });

        return new CreatedApiClient($summary, $rawSecret);
    }

    /**
     * @return list<ApiClientSummary>
     */
    public function list(): array
    {
        return $this->repository->findAll();
    }

    /**
     * Revoga o cliente M2M e desativa seu usuário de serviço.
     *
     * @throws NotFoundException quando o `client_id` não existe no tenant
     */
    public function revoke(string $clientId): ApiClientSummary
    {
        $cleanId = trim($clientId);
        if ($cleanId === '') {
            throw new InvalidArgumentException('Informe o client_id para revogar.');
        }

        return $this->transactions->transactional(function () use ($cleanId): ApiClientSummary {
            $existing = $this->repository->findByClientId($cleanId);
            if ($existing === null) {
                throw new NotFoundException('Cliente M2M não encontrado: ' . $cleanId);
            }

            $this->repository->deactivateClientAndServiceUser($existing->clientId, $existing->serviceUserId);

            return new ApiClientSummary(
                id: $existing->id,
                clientId: $existing->clientId,
                name: $existing->name,
                scopes: $existing->scopes,
                allowedSchools: $existing->allowedSchools,
                serviceUserId: $existing->serviceUserId,
                serviceUsername: $existing->serviceUsername,
                active: false,
                createdAt: $existing->createdAt,
                lastUsedAt: $existing->lastUsedAt,
            );
        });
    }

    /**
     * @param list<string> $items
     *
     * @return list<string>
     */
    private function normalizeNonEmptyList(array $items, string $emptyError, bool $rejectWhitespace = false): array
    {
        $normalized = [];
        foreach ($items as $item) {
            $trimmed = trim($item);
            if ($trimmed === '') {
                continue;
            }
            if ($rejectWhitespace && preg_match('/\s/', $trimmed) === 1) {
                throw new InvalidArgumentException("Valor inválido '{$trimmed}': não pode conter espaços em branco.");
            }
            if (!in_array($trimmed, $normalized, true)) {
                $normalized[] = $trimmed;
            }
        }

        if ($normalized === []) {
            throw new InvalidArgumentException($emptyError);
        }

        return $normalized;
    }
}
