<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Infrastructure;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * Relogio no fuso horario local configurado no TAG (`America/Sao_Paulo` em `config.php`).
 */
final class SystemLocalClock implements ClockInterface
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now');
    }
}
