<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\RefreshToken\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Tag\Shared\Auth\RefreshToken\RefreshTokenRecord;
use Tag\Shared\Auth\RefreshToken\RefreshTokenRepository;
use Tag\Shared\Auth\RefreshToken\UserCredentialState;

use function is_array;
use function is_int;
use function is_string;

/**
 * Repositório PDO de `api_refresh_token` e do estado de credenciais em `users`.
 */
final class PdoRefreshTokenRepository implements RefreshTokenRepository
{
    private const string SQL_DATETIME_FORMAT = 'Y-m-d H:i:s';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findByTokenHashForUpdate(string $tokenHash): ?RefreshTokenRecord
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, token_hash, family_id, user_fk, sid, school_fk, year, created_at, last_used_at, '
            . 'idle_expires_at, absolute_expires_at, used_at, revoked_at, replaced_by_fk, credential_fingerprint '
            . 'FROM api_refresh_token WHERE token_hash = :hash FOR UPDATE',
        );
        $stmt->execute([':hash' => $tokenHash]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        return $this->hydrate($row);
    }

    public function insert(
        string $tokenHash,
        string $familyId,
        int $userId,
        string $sessionId,
        ?string $school,
        ?int $year,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $idleExpiresAt,
        DateTimeImmutable $absoluteExpiresAt,
        string $credentialFingerprint,
    ): RefreshTokenRecord {
        $stmt = $this->pdo->prepare(
            'INSERT INTO api_refresh_token '
            . '(token_hash, family_id, user_fk, sid, school_fk, year, created_at, idle_expires_at, absolute_expires_at, credential_fingerprint) '
            . 'VALUES (:token_hash, :family_id, :user_fk, :sid, :school_fk, :year, :created_at, :idle_expires_at, :absolute_expires_at, :credential_fingerprint)',
        );
        $stmt->execute([
            ':token_hash' => $tokenHash,
            ':family_id' => $familyId,
            ':user_fk' => $userId,
            ':sid' => $sessionId,
            ':school_fk' => $school,
            ':year' => $year,
            ':created_at' => self::formatUtc($createdAt),
            ':idle_expires_at' => self::formatUtc($idleExpiresAt),
            ':absolute_expires_at' => self::formatUtc($absoluteExpiresAt),
            ':credential_fingerprint' => $credentialFingerprint,
        ]);

        $id = (int) $this->pdo->lastInsertId();

        return new RefreshTokenRecord(
            id: $id,
            tokenHash: $tokenHash,
            familyId: $familyId,
            userId: $userId,
            sessionId: $sessionId,
            school: $school,
            year: $year,
            createdAt: $createdAt->setTimezone(new DateTimeZone('UTC')),
            lastUsedAt: null,
            idleExpiresAt: $idleExpiresAt->setTimezone(new DateTimeZone('UTC')),
            absoluteExpiresAt: $absoluteExpiresAt->setTimezone(new DateTimeZone('UTC')),
            usedAt: null,
            revokedAt: null,
            replacedById: null,
            credentialFingerprint: $credentialFingerprint,
        );
    }

    public function markUsedAndReplaced(int $id, DateTimeImmutable $usedAt, int $replacedById): void
    {
        $formatted = self::formatUtc($usedAt);
        $stmt = $this->pdo->prepare(
            'UPDATE api_refresh_token SET used_at = :used_at, last_used_at = :last_used_at, replaced_by_fk = :replaced_by WHERE id = :id',
        );
        $stmt->execute([
            ':used_at' => $formatted,
            ':last_used_at' => $formatted,
            ':replaced_by' => $replacedById,
            ':id' => $id,
        ]);
    }

    public function revokeFamily(string $familyId, DateTimeImmutable $revokedAt): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE api_refresh_token SET revoked_at = :revoked_at WHERE family_id = :family_id AND revoked_at IS NULL',
        );
        $stmt->execute([
            ':revoked_at' => self::formatUtc($revokedAt),
            ':family_id' => $familyId,
        ]);
    }

    public function findUserCredentialState(int $userId): ?UserCredentialState
    {
        $stmt = $this->pdo->prepare('SELECT id, active, password FROM users WHERE id = :id');
        $stmt->execute([':id' => $userId]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        return new UserCredentialState(
            userId: self::asInt($row['id'] ?? null),
            active: self::asInt($row['active'] ?? 0) === 1,
            passwordHash: self::asString($row['password'] ?? ''),
        );
    }

    /**
     * @param array<mixed, mixed> $row
     */
    private function hydrate(array $row): RefreshTokenRecord
    {
        return new RefreshTokenRecord(
            id: self::asInt($row['id'] ?? null),
            tokenHash: self::asString($row['token_hash'] ?? null),
            familyId: self::asString($row['family_id'] ?? null),
            userId: self::asInt($row['user_fk'] ?? null),
            sessionId: self::asString($row['sid'] ?? null),
            school: self::asNullableString($row['school_fk'] ?? null),
            year: self::asNullableInt($row['year'] ?? null),
            createdAt: self::parseUtc(self::asString($row['created_at'] ?? null)),
            lastUsedAt: self::parseNullableUtc($row['last_used_at'] ?? null),
            idleExpiresAt: self::parseUtc(self::asString($row['idle_expires_at'] ?? null)),
            absoluteExpiresAt: self::parseUtc(self::asString($row['absolute_expires_at'] ?? null)),
            usedAt: self::parseNullableUtc($row['used_at'] ?? null),
            revokedAt: self::parseNullableUtc($row['revoked_at'] ?? null),
            replacedById: self::asNullableInt($row['replaced_by_fk'] ?? null),
            credentialFingerprint: self::asString($row['credential_fingerprint'] ?? null),
        );
    }

    private static function formatUtc(DateTimeImmutable $dateTime): string
    {
        return $dateTime->setTimezone(new DateTimeZone('UTC'))->format(self::SQL_DATETIME_FORMAT);
    }

    private static function parseUtc(string $raw): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!' . self::SQL_DATETIME_FORMAT, $raw, new DateTimeZone('UTC'));
        if ($parsed === false) {
            throw new RuntimeException('Data/hora inválida gravada em api_refresh_token: ' . $raw);
        }

        return $parsed;
    }

    private static function parseNullableUtc(mixed $raw): ?DateTimeImmutable
    {
        if (!is_string($raw) || $raw === '') {
            return null;
        }

        return self::parseUtc($raw);
    }

    private static function asInt(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value)) {
            return (int) $value;
        }

        throw new RuntimeException('Valor inteiro inválido retornado do banco.');
    }

    private static function asNullableInt(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }

        return self::asInt($value);
    }

    private static function asString(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value)) {
            return (string) $value;
        }

        throw new RuntimeException('Valor texto inválido retornado do banco.');
    }

    private static function asNullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return self::asString($value);
    }
}
