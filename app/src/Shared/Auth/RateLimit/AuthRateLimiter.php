<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\RateLimit;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;

use function hash;
use function max;
use function trim;

/**
 * Limite de tentativas em janela fixa de 60 segundos para rotas de emissão de token.
 *
 * Padrão aprovado (R3-API-04):
 * - 10 tentativas por minuto por (IP + client_id);
 * - 30 tentativas por minuto por IP;
 * - limpeza automática de janelas com mais de 1 dia no início de novas janelas.
 */
final class AuthRateLimiter
{
    public const int DEFAULT_CLIENT_LIMIT_PER_MINUTE = 10;

    public const int DEFAULT_IP_LIMIT_PER_MINUTE = 30;

    public const int WINDOW_SECONDS = 60;

    public const int RETENTION_SECONDS = 86400;

    public function __construct(
        private readonly AuthAttemptRepository $repository,
        private readonly ClockInterface $clock,
        private readonly int $clientLimitPerMinute = self::DEFAULT_CLIENT_LIMIT_PER_MINUTE,
        private readonly int $ipLimitPerMinute = self::DEFAULT_IP_LIMIT_PER_MINUTE,
    ) {
        if ($clientLimitPerMinute <= 0 || $ipLimitPerMinute <= 0) {
            throw new InvalidArgumentException('Os limites por minuto do rate limiter precisam ser positivos.');
        }
    }

    public function consume(string $clientIp, ?string $clientId = null): RateLimitDecision
    {
        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
        $timestamp = $now->getTimestamp();
        $offsetInWindow = $timestamp % self::WINDOW_SECONDS;
        $windowStart = (new DateTimeImmutable('@' . ($timestamp - $offsetInWindow)))->setTimezone(new DateTimeZone('UTC'));
        $retryAfter = max(1, self::WINDOW_SECONDS - $offsetInWindow);

        $normalizedIp = trim($clientIp) !== '' ? trim($clientIp) : '0.0.0.0';
        $ipBucket = hash('sha256', 'ip:' . $normalizedIp);
        $ipAttempts = $this->repository->incrementBucket($ipBucket, $windowStart);

        if ($ipAttempts === 1) {
            $this->repository->pruneOlderThan($now->modify('-' . self::RETENTION_SECONDS . ' seconds'));
        }

        // Checa o limite de IP antes de gravar bucket `ip-client`, impedindo flood de linhas com `client_id` aleatório.
        if ($ipAttempts > $this->ipLimitPerMinute) {
            return new RateLimitDecision(false, $retryAfter, $ipAttempts, $this->ipLimitPerMinute);
        }

        $cleanClientId = $clientId !== null ? trim($clientId) : '';
        $clientAttempts = 0;
        if ($cleanClientId !== '') {
            $clientBucket = hash('sha256', 'ip-client:' . $normalizedIp . ':' . $cleanClientId);
            $clientAttempts = $this->repository->incrementBucket($clientBucket, $windowStart);
        }

        if ($cleanClientId !== '' && $clientAttempts > $this->clientLimitPerMinute) {
            return new RateLimitDecision(false, $retryAfter, $clientAttempts, $this->clientLimitPerMinute);
        }

        return new RateLimitDecision(
            allowed: true,
            retryAfterSeconds: 0,
            attempts: $cleanClientId !== '' ? $clientAttempts : $ipAttempts,
            limit: $cleanClientId !== '' ? $this->clientLimitPerMinute : $this->ipLimitPerMinute,
        );
    }
}
