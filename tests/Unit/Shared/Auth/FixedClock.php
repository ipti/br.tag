<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Auth;

use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

final class FixedClock implements ClockInterface
{
    private DateTimeImmutable $current;

    public function __construct(string $isoUtc = '2026-12-01T12:00:00+00:00')
    {
        $this->current = (new DateTimeImmutable($isoUtc))->setTimezone(new DateTimeZone('UTC'));
    }

    public function now(): DateTimeImmutable
    {
        return $this->current;
    }

    public function advance(string $modifier): void
    {
        $this->current = $this->current->modify($modifier);
    }
}
