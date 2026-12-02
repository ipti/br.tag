<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Auth;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\RateLimit\AuthAttemptRepository;
use Tag\Shared\Auth\RateLimit\AuthRateLimiter;

use function count;

final class AuthRateLimiterTest extends TestCase
{
    public function testBlocksEleventhAttemptForSameIpAndClientWithinMinuteAndResetsNextMinute(): void
    {
        $clock = new FixedClock('2026-12-02T12:00:15+00:00');
        $state = ['buckets' => [], 'prunedCutoffs' => []];
        $limiter = new AuthRateLimiter($this->createRepository($state), $clock);

        for ($i = 1; $i <= 10; $i++) {
            $decision = $limiter->consume('203.0.113.10', 'client-a');
            self::assertTrue($decision->allowed, "Tentativa {$i} deveria ser permitida.");
            self::assertSame($i, $decision->attempts);
        }

        $blocked = $limiter->consume('203.0.113.10', 'client-a');
        self::assertFalse($blocked->allowed);
        self::assertSame(45, $blocked->retryAfterSeconds);
        self::assertSame(11, $blocked->attempts);
        self::assertSame(10, $blocked->limit);

        // Próxima janela de 60 s libera novamente e dispara limpeza de registros > 1 dia.
        $clock->advance('+45 seconds');
        $nextWindow = $limiter->consume('203.0.113.10', 'client-a');
        self::assertTrue($nextWindow->allowed);
        self::assertSame(1, $nextWindow->attempts);
        self::assertCount(2, $state['prunedCutoffs']);
        self::assertSame('2026-12-01T12:01:00+00:00', $state['prunedCutoffs'][1]->format('c'));
    }

    public function testBlocksThirtyFirstAttemptPerIpAcrossDifferentClients(): void
    {
        $clock = new FixedClock('2026-12-02T12:00:00+00:00');
        $state = ['buckets' => [], 'prunedCutoffs' => []];
        $limiter = new AuthRateLimiter($this->createRepository($state), $clock);

        for ($i = 1; $i <= 30; $i++) {
            $decision = $limiter->consume('203.0.113.99', 'client-' . $i);
            self::assertTrue($decision->allowed);
        }

        $blocked = $limiter->consume('203.0.113.99', 'client-31');
        self::assertFalse($blocked->allowed);
        self::assertSame(60, $blocked->retryAfterSeconds);
        self::assertSame(30, $blocked->limit);

        // Após estourar o limite de IP, novos client_id aleatórios não criam linhas extras de bucket `ip-client`.
        $bucketCountBeforeFlood = count($state['buckets']);
        $floodBlocked = $limiter->consume('203.0.113.99', 'client-flood-aleatorio');
        self::assertFalse($floodBlocked->allowed);
        self::assertSame($bucketCountBeforeFlood, count($state['buckets']));
    }

    /**
     * @param array{buckets: array<string, int>, prunedCutoffs: list<DateTimeImmutable>} $state
     */
    private function createRepository(array &$state): AuthAttemptRepository
    {
        return new class ($state) implements AuthAttemptRepository {
            /**
             * @param array{buckets: array<string, int>, prunedCutoffs: list<DateTimeImmutable>} $state
             */
            public function __construct(private array &$state)
            {
            }

            public function incrementBucket(string $bucketHash, DateTimeImmutable $windowStart): int
            {
                $key = $bucketHash . '|' . $windowStart->format('Y-m-d H:i:s');
                $this->state['buckets'][$key] = ($this->state['buckets'][$key] ?? 0) + 1;

                return $this->state['buckets'][$key];
            }

            public function pruneOlderThan(DateTimeImmutable $cutoff): int
            {
                $this->state['prunedCutoffs'][] = $cutoff;

                return 0;
            }
        };
    }
}
