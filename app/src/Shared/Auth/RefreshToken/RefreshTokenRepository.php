<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\RefreshToken;

use DateTimeImmutable;

/**
 * Contrato de persistência de `api_refresh_token` e leitura do estado de credencial do usuário.
 */
interface RefreshTokenRepository
{
    /**
     * Busca o registro pelo SHA-256 com bloqueio pessimista (`FOR UPDATE`) dentro da transação ativa.
     */
    public function findByTokenHashForUpdate(string $tokenHash): ?RefreshTokenRecord;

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
    ): RefreshTokenRecord;

    public function markUsedAndReplaced(int $id, DateTimeImmutable $usedAt, int $replacedById): void;

    public function revokeFamily(string $familyId, DateTimeImmutable $revokedAt): void;

    public function findUserCredentialState(int $userId): ?UserCredentialState;
}
