<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\RefreshToken;

use DateTimeImmutable;

/**
 * Dados imutáveis para inserção de um novo registro em `api_refresh_token`.
 */
final readonly class NewRefreshToken
{
    public function __construct(
        public string $tokenHash,
        public string $familyId,
        public int $userId,
        public string $sessionId,
        public ?string $school,
        public ?int $year,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $idleExpiresAt,
        public DateTimeImmutable $absoluteExpiresAt,
        public string $credentialFingerprint,
    ) {
    }
}
