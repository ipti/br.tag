<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\ApiClient\Infrastructure\Yii;

use CDbConnection;
use DateTimeImmutable;
use Tag\Shared\Auth\ApiClient\ApiClientCredentials;
use Tag\Shared\Auth\ApiClient\ApiClientRepository;
use Tag\Shared\Auth\ApiClient\ApiClientSummary;
use Tag\Shared\Auth\SqlRowMapper;
use Yii;

use function is_array;
use function is_string;
use function json_decode;
use function json_encode;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Repositório Yii (`CDbConnection`) de `api_client` e de seus usuários de serviço em `users`.
 *
 * Sem conexão injetada, resolve `Yii::app()->getDb()` no momento do uso (mesmo padrão de `YiiTransactionManager`),
 * compatível com o autowiring do `ContainerFactory` e com conexões por tenant em comandos de console.
 */
final class YiiApiClientRepository implements ApiClientRepository
{
    private const string TABLE = 'api_client';

    public function __construct(private readonly ?CDbConnection $connection = null)
    {
    }

    public function createServiceUser(string $name, string $username, string $unusablePassword, DateTimeImmutable $now): int
    {
        $db = $this->db();
        $formatted = SqlRowMapper::formatUtc($now);

        $db->createCommand()->insert('users', [
            'name' => $name,
            'username' => $username,
            'password' => $unusablePassword,
            'active' => 1,
            'created_at' => $formatted,
            'updated_at' => $formatted,
        ]);

        return (int) $db->getLastInsertID();
    }

    public function insertClient(
        string $clientId,
        string $name,
        string $secretHash,
        array $scopes,
        ?array $allowedSchools,
        int $serviceUserId,
        DateTimeImmutable $now,
    ): int {
        $db = $this->db();
        $db->createCommand()->insert(self::TABLE, [
            'client_id' => $clientId,
            'name' => $name,
            'secret_hash' => $secretHash,
            'scopes' => json_encode($scopes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'allowed_schools' => $allowedSchools !== null
                ? json_encode($allowedSchools, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                : null,
            'service_user_fk' => $serviceUserId,
            'active' => 1,
            'created_at' => SqlRowMapper::formatUtc($now),
        ]);

        return (int) $db->getLastInsertID();
    }

    public function findAll(): array
    {
        $rows = $this->db()
            ->createCommand(
                'SELECT c.id, c.client_id, c.name, c.scopes, c.allowed_schools, c.service_user_fk, u.username AS service_username, '
                . 'c.active, c.created_at, c.last_used_at '
                . 'FROM api_client c INNER JOIN users u ON u.id = c.service_user_fk ORDER BY c.id ASC',
            )
            ->queryAll();

        $result = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $result[] = $this->hydrate($row);
            }
        }

        return $result;
    }

    public function findByClientId(string $clientId): ?ApiClientSummary
    {
        $row = $this->db()
            ->createCommand(
                'SELECT c.id, c.client_id, c.name, c.scopes, c.allowed_schools, c.service_user_fk, u.username AS service_username, '
                . 'c.active, c.created_at, c.last_used_at '
                . 'FROM api_client c INNER JOIN users u ON u.id = c.service_user_fk WHERE c.client_id = :client_id',
            )
            ->queryRow(true, [':client_id' => $clientId]);

        if (!is_array($row)) {
            return null;
        }

        return $this->hydrate($row);
    }

    public function findCredentialsByClientId(string $clientId): ?ApiClientCredentials
    {
        $row = $this->db()
            ->createCommand(
                'SELECT c.id, c.client_id, c.name, c.secret_hash, c.scopes, c.allowed_schools, '
                . 'c.service_user_fk, u.username AS service_username, c.active, u.active AS service_user_active '
                . 'FROM api_client c INNER JOIN users u ON u.id = c.service_user_fk WHERE c.client_id = :client_id',
            )
            ->queryRow(true, [':client_id' => $clientId]);

        if (!is_array($row)) {
            return null;
        }

        return new ApiClientCredentials(
            id: SqlRowMapper::asInt($row['id'] ?? null),
            clientId: SqlRowMapper::asString($row['client_id'] ?? null),
            name: SqlRowMapper::asString($row['name'] ?? null),
            secretHash: SqlRowMapper::asString($row['secret_hash'] ?? null),
            scopes: self::decodeStringList(SqlRowMapper::asString($row['scopes'] ?? '[]')),
            allowedSchools: self::decodeNullableStringList($row['allowed_schools'] ?? null),
            serviceUserId: SqlRowMapper::asInt($row['service_user_fk'] ?? null),
            serviceUsername: SqlRowMapper::asString($row['service_username'] ?? null),
            active: SqlRowMapper::asInt($row['active'] ?? 0) === 1,
            serviceUserActive: SqlRowMapper::asInt($row['service_user_active'] ?? 0) === 1,
        );
    }

    public function touchLastUsedAt(int $id, DateTimeImmutable $usedAt): void
    {
        $this->db()->createCommand()->update(
            self::TABLE,
            ['last_used_at' => SqlRowMapper::formatUtc($usedAt)],
            'id = :id',
            [':id' => $id],
        );
    }

    public function deactivateClientAndServiceUser(string $clientId, int $serviceUserId): void
    {
        $db = $this->db();
        $db->createCommand()->update(self::TABLE, ['active' => 0], 'client_id = :client_id', [':client_id' => $clientId]);
        $db->createCommand()->update('users', ['active' => 0], 'id = :id', [':id' => $serviceUserId]);
    }

    private function db(): CDbConnection
    {
        return $this->connection ?? Yii::app()->getDb();
    }

    /**
     * @param array<mixed, mixed> $row
     */
    private function hydrate(array $row): ApiClientSummary
    {
        return new ApiClientSummary(
            id: SqlRowMapper::asInt($row['id'] ?? null),
            clientId: SqlRowMapper::asString($row['client_id'] ?? null),
            name: SqlRowMapper::asString($row['name'] ?? null),
            scopes: self::decodeStringList(SqlRowMapper::asString($row['scopes'] ?? '[]')),
            allowedSchools: self::decodeNullableStringList($row['allowed_schools'] ?? null),
            serviceUserId: SqlRowMapper::asInt($row['service_user_fk'] ?? null),
            serviceUsername: SqlRowMapper::asString($row['service_username'] ?? null),
            active: SqlRowMapper::asInt($row['active'] ?? 0) === 1,
            createdAt: SqlRowMapper::parseUtc(SqlRowMapper::asString($row['created_at'] ?? null), self::TABLE),
            lastUsedAt: SqlRowMapper::parseNullableUtc($row['last_used_at'] ?? null, self::TABLE),
        );
    }

    /**
     * @return list<string>
     */
    private static function decodeStringList(string $json): array
    {
        $decoded = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            return [];
        }

        $list = [];
        foreach ($decoded as $item) {
            if (is_string($item)) {
                $list[] = $item;
            }
        }

        return $list;
    }

    /**
     * @return list<string>|null
     */
    private static function decodeNullableStringList(mixed $raw): ?array
    {
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        return self::decodeStringList($raw);
    }
}
