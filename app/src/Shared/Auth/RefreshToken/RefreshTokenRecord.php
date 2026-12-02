<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\RefreshToken;

use DateTimeImmutable;

/**
 * Representação imutável de uma linha da tabela `api_refresh_token`.
 */
final readonly class RefreshTokenRecord
{
    public function __construct(
        public int $id,
        public string $tokenHash,
        public string $familyId,
        public int $userId,
        public string $sessionId,
        public ?string $school,
        public ?int $year,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $lastUsedAt,
        public DateTimeImmutable $idleExpiresAt,
        public DateTimeImmutable $absoluteExpiresAt,
        public ?DateTimeImmutable $usedAt,
        public ?DateTimeImmutable $revokedAt,
        public ?int $replacedById,
        public string $credentialFingerprint,
    ) {
    }
}
