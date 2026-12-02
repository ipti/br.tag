<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\RateLimit;

use DateTimeImmutable;

/**
 * Persistência atômica dos contadores de `api_auth_attempt`.
 */
interface AuthAttemptRepository
{
    /**
     * Incrementa atomicamente o contador do bucket na janela de 60 s e devolve o novo total.
     */
    public function incrementBucket(string $bucketHash, DateTimeImmutable $windowStart): int;

    /**
     * Remove registros mais antigos que o corte informado para evitar crescimento sem limite da tabela.
     */
    public function pruneOlderThan(DateTimeImmutable $cutoff): int;
}
