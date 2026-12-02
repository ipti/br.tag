<?php

declare(strict_types=1);

namespace Tag\Shared\Auth;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

/**
 * Relógio em UTC para emissão e validação de tokens (independe do `America/Sao_Paulo` de `config.php`).
 */
final class SystemUtcClock implements ClockInterface
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
