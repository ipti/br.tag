<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\RefreshToken\Infrastructure\Yii;

use CDbConnection;
use DateTimeImmutable;
use DateTimeZone;
use Tag\Shared\Auth\RefreshToken\NewRefreshToken;
use Tag\Shared\Auth\RefreshToken\RefreshTokenRecord;
use Tag\Shared\Auth\RefreshToken\RefreshTokenRepository;
use Tag\Shared\Auth\RefreshToken\UserCredentialState;
use Tag\Shared\Auth\SqlRowMapper;
use Yii;

use function is_array;

/**
 * Repositório Yii (`CDbConnection`) de `api_refresh_token` e do estado de credenciais em `users`.
 *
 * Sem conexão injetada, resolve `Yii::app()->getDb()` no momento do uso (mesmo padrão de `YiiTransactionManager`),
 * compatível com o autowiring do `ContainerFactory` e com conexões por tenant em comandos de console.
 */
final class YiiRefreshTokenRepository implements RefreshTokenRepository
{
    private const string TABLE = 'api_refresh_token';

    public function __construct(private readonly ?CDbConnection $connection = null)
    {
    }

    public function findByTokenHashForUpdate(string $tokenHash): ?RefreshTokenRecord
    {
        $row = $this->db()
            ->createCommand(
                'SELECT id, token_hash, family_id, user_fk, sid, school_fk, year, created_at, last_used_at, '
                . 'idle_expires_at, absolute_expires_at, used_at, revoked_at, replaced_by_fk, credential_fingerprint '
                . 'FROM api_refresh_token WHERE token_hash = :hash FOR UPDATE',
            )
            ->queryRow(true, [':hash' => $tokenHash]);

        if (!is_array($row)) {
            return null;
        }

        return $this->hydrate($row);
    }

    public function insert(NewRefreshToken $token): RefreshTokenRecord
    {
        $db = $this->db();
        $db->createCommand()->insert(self::TABLE, [
            'token_hash' => $token->tokenHash,
            'family_id' => $token->familyId,
            'user_fk' => $token->userId,
            'sid' => $token->sessionId,
            'school_fk' => $token->school,
            'year' => $token->year,
            'created_at' => SqlRowMapper::formatUtc($token->createdAt),
            'idle_expires_at' => SqlRowMapper::formatUtc($token->idleExpiresAt),
            'absolute_expires_at' => SqlRowMapper::formatUtc($token->absoluteExpiresAt),
            'credential_fingerprint' => $token->credentialFingerprint,
        ]);

        $id = (int) $db->getLastInsertID();
        $utc = new DateTimeZone('UTC');

        return new RefreshTokenRecord(
            id: $id,
            tokenHash: $token->tokenHash,
            familyId: $token->familyId,
            userId: $token->userId,
            sessionId: $token->sessionId,
            school: $token->school,
            year: $token->year,
            createdAt: $token->createdAt->setTimezone($utc),
            lastUsedAt: null,
            idleExpiresAt: $token->idleExpiresAt->setTimezone($utc),
            absoluteExpiresAt: $token->absoluteExpiresAt->setTimezone($utc),
            usedAt: null,
            revokedAt: null,
            replacedById: null,
            credentialFingerprint: $token->credentialFingerprint,
        );
    }

    public function markUsedAndReplaced(int $id, DateTimeImmutable $usedAt, int $replacedById): void
    {
        $formatted = SqlRowMapper::formatUtc($usedAt);
        $this->db()->createCommand()->update(
            self::TABLE,
            [
                'used_at' => $formatted,
                'last_used_at' => $formatted,
                'replaced_by_fk' => $replacedById,
            ],
            'id = :id',
            [':id' => $id],
        );
    }

    public function revokeFamily(string $familyId, DateTimeImmutable $revokedAt): void
    {
        $this->db()->createCommand()->update(
            self::TABLE,
            ['revoked_at' => SqlRowMapper::formatUtc($revokedAt)],
            'family_id = :family_id AND revoked_at IS NULL',
            [':family_id' => $familyId],
        );
    }

    public function revokeBySessionId(int $userId, string $sessionId, DateTimeImmutable $revokedAt): void
    {
        $this->db()->createCommand()->update(
            self::TABLE,
            ['revoked_at' => SqlRowMapper::formatUtc($revokedAt)],
            'user_fk = :user_fk AND sid = :sid AND revoked_at IS NULL',
            [':user_fk' => $userId, ':sid' => $sessionId],
        );
    }

    public function updateActiveSessionContext(int $userId, string $sessionId, ?string $school, int $year): void
    {
        $this->db()->createCommand()->update(
            self::TABLE,
            ['school_fk' => $school, 'year' => $year],
            'user_fk = :user_fk AND sid = :sid AND used_at IS NULL AND revoked_at IS NULL',
            [':user_fk' => $userId, ':sid' => $sessionId],
        );
    }

    public function findUserCredentialState(int $userId): ?UserCredentialState
    {
        $row = $this->db()
            ->createCommand('SELECT id, active, password FROM users WHERE id = :id')
            ->queryRow(true, [':id' => $userId]);

        if (!is_array($row)) {
            return null;
        }

        return new UserCredentialState(
            userId: SqlRowMapper::asInt($row['id'] ?? null),
            active: SqlRowMapper::asInt($row['active'] ?? 0) === 1,
            passwordHash: SqlRowMapper::asString($row['password'] ?? ''),
        );
    }

    public function hasActiveTransaction(): bool
    {
        return $this->isNotNull($this->db()->getCurrentTransaction());
    }

    private function isNotNull(mixed $value): bool
    {
        return $value !== null;
    }

    private function db(): CDbConnection
    {
        return $this->connection ?? Yii::app()->getDb();
    }

    /**
     * @param array<mixed, mixed> $row
     */
    private function hydrate(array $row): RefreshTokenRecord
    {
        return new RefreshTokenRecord(
            id: SqlRowMapper::asInt($row['id'] ?? null),
            tokenHash: SqlRowMapper::asString($row['token_hash'] ?? null),
            familyId: SqlRowMapper::asString($row['family_id'] ?? null),
            userId: SqlRowMapper::asInt($row['user_fk'] ?? null),
            sessionId: SqlRowMapper::asString($row['sid'] ?? null),
            school: SqlRowMapper::asNullableString($row['school_fk'] ?? null),
            year: SqlRowMapper::asNullableInt($row['year'] ?? null),
            createdAt: SqlRowMapper::parseUtc(SqlRowMapper::asString($row['created_at'] ?? null), self::TABLE),
            lastUsedAt: SqlRowMapper::parseNullableUtc($row['last_used_at'] ?? null, self::TABLE),
            idleExpiresAt: SqlRowMapper::parseUtc(SqlRowMapper::asString($row['idle_expires_at'] ?? null), self::TABLE),
            absoluteExpiresAt: SqlRowMapper::parseUtc(SqlRowMapper::asString($row['absolute_expires_at'] ?? null), self::TABLE),
            usedAt: SqlRowMapper::parseNullableUtc($row['used_at'] ?? null, self::TABLE),
            revokedAt: SqlRowMapper::parseNullableUtc($row['revoked_at'] ?? null, self::TABLE),
            replacedById: SqlRowMapper::asNullableInt($row['replaced_by_fk'] ?? null),
            credentialFingerprint: SqlRowMapper::asString($row['credential_fingerprint'] ?? null),
        );
    }
}
