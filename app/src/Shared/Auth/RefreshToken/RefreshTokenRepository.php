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

    public function insert(NewRefreshToken $token): RefreshTokenRecord;

    public function markUsedAndReplaced(int $id, DateTimeImmutable $usedAt, int $replacedById): void;

    public function revokeFamily(string $familyId, DateTimeImmutable $revokedAt): void;

    public function revokeBySessionId(int $userId, string $sessionId, DateTimeImmutable $revokedAt): void;

    public function updateActiveSessionContext(int $userId, string $sessionId, ?string $school, int $year): void;

    public function findUserCredentialState(int $userId): ?UserCredentialState;

    /**
     * Indica se a conexão subjacente já está dentro de uma transação externa ativa.
     */
    public function hasActiveTransaction(): bool;
}
