<?php

declare(strict_types=1);

namespace Tag\Shared\Http;

use function explode;
use function implode;
use function in_array;
use function is_string;
use function parse_url;
use function rtrim;
use function strtolower;
use function trim;

/**
 * Política de CORS da API baseada em lista explícita de origens (`API_CORS_ORIGINS`).
 *
 * Sem origens configuradas, nenhuma origem recebe `Access-Control-Allow-Origin` (negar por padrão).
 * A comparação é exata em esquema + host + porta (sem wildcard `*` refletido).
 */
final class CorsPolicy
{
    /** @var list<string> */
    private const array ALLOWED_METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];

    /** @var list<string> */
    private const array ALLOWED_HEADERS = ['Authorization', 'Content-Type', 'Accept'];

    private const int MAX_AGE_SECONDS = 600;

    /**
     * @param list<string> $allowedOrigins origens normalizadas (`esquema://host[:porta]`)
     */
    public function __construct(private readonly array $allowedOrigins)
    {
    }

    public static function fromEnv(string|false|null $envValue): self
    {
        if (!is_string($envValue) || trim($envValue) === '') {
            return new self([]);
        }

        $origins = [];
        foreach (explode(',', $envValue) as $rawOrigin) {
            $normalized = self::normalizeOrigin($rawOrigin);
            if ($normalized !== null && !in_array($normalized, $origins, true)) {
                $origins[] = $normalized;
            }
        }

        return new self($origins);
    }

    public function isOriginAllowed(?string $origin): bool
    {
        if ($origin === null || $this->allowedOrigins === []) {
            return false;
        }

        $normalized = self::normalizeOrigin($origin);
        if ($normalized === null) {
            return false;
        }

        return in_array($normalized, $this->allowedOrigins, true);
    }

    /**
     * Cabeçalhos para resposta de preflight (`OPTIONS`, HTTP 204).
     *
     * @return array<string, string>
     */
    public function preflightHeaders(?string $origin): array
    {
        $headers = [
            'Vary' => 'Origin, Access-Control-Request-Method, Access-Control-Request-Headers',
        ];

        if ($this->isOriginAllowed($origin)) {
            $normalized = self::normalizeOrigin((string) $origin);
            if ($normalized !== null) {
                $headers['Access-Control-Allow-Origin'] = $normalized;
                $headers['Access-Control-Allow-Methods'] = implode(', ', self::ALLOWED_METHODS);
                $headers['Access-Control-Allow-Headers'] = implode(', ', self::ALLOWED_HEADERS);
                $headers['Access-Control-Max-Age'] = (string) self::MAX_AGE_SECONDS;
            }
        }

        return $headers;
    }

    /**
     * Cabeçalhos para respostas normais (não-OPTIONS).
     *
     * @return array<string, string>
     */
    public function responseHeaders(?string $origin): array
    {
        if (!$this->isOriginAllowed($origin)) {
            return $this->allowedOrigins !== [] ? ['Vary' => 'Origin'] : [];
        }

        $normalized = self::normalizeOrigin((string) $origin);
        if ($normalized === null) {
            return [];
        }

        return [
            'Access-Control-Allow-Origin' => $normalized,
            'Vary' => 'Origin',
        ];
    }

    private static function normalizeOrigin(string $origin): ?string
    {
        $trimmed = rtrim(trim($origin), '/');
        if ($trimmed === '' || $trimmed === '*') {
            return null;
        }

        $parts = parse_url($trimmed);
        if (
            $parts === false
            || !isset($parts['scheme'], $parts['host'])
            || isset($parts['path'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || isset($parts['user'])
            || isset($parts['pass'])
        ) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }

        $host = strtolower($parts['host']);
        $port = isset($parts['port']) ? ':' . $parts['port'] : '';

        return $scheme . '://' . $host . $port;
    }
}
