<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\RateLimit;

use function array_reverse;
use function ctype_digit;
use function explode;
use function filter_var;
use function inet_pton;
use function intdiv;
use function is_string;
use function ord;
use function str_contains;
use function strlen;
use function substr;
use function trim;

use const FILTER_FLAG_NO_PRIV_RANGE;
use const FILTER_FLAG_NO_RES_RANGE;
use const FILTER_VALIDATE_IP;

/**
 * Resolve o IP real do cliente para o limite de tentativas, confiando em `X-Forwarded-For` somente
 * quando `REMOTE_ADDR` pertence a um proxy confiável (faixas privadas RFC 1918 + loopback/reservadas
 * por padrão, ou lista explícita em `API_TRUSTED_PROXIES`).
 */
final class ClientIpResolver
{
    /**
     * @param list<string>|null $trustedCidrs `null` usa a política padrão (faixas privadas RFC 1918 + loopback)
     */
    public function __construct(private readonly ?array $trustedCidrs = null)
    {
    }

    public static function fromEnv(string|false|null $rawTrustedProxies): self
    {
        if (!is_string($rawTrustedProxies) || trim($rawTrustedProxies) === '') {
            return new self(null);
        }

        $cidrs = [];
        foreach (explode(',', $rawTrustedProxies) as $entry) {
            $trimmed = trim($entry);
            if ($trimmed !== '') {
                $cidrs[] = $trimmed;
            }
        }

        return new self($cidrs);
    }

    public function resolve(?string $remoteAddr, ?string $xForwardedFor = null): string
    {
        $remote = $this->normalizeIp($remoteAddr);
        if ($remote === null) {
            return '0.0.0.0';
        }

        if ($xForwardedFor === null || trim($xForwardedFor) === '' || !$this->isTrustedProxy($remote)) {
            return $remote;
        }

        return $this->pickFromForwardedHeader($xForwardedFor) ?? $remote;
    }

    private function pickFromForwardedHeader(string $header): ?string
    {
        $validHops = [];
        foreach (explode(',', $header) as $part) {
            $ip = $this->normalizeIp($part);
            if ($ip !== null) {
                $validHops[] = $ip;
            }
        }

        if ($validHops === []) {
            return null;
        }

        // Caminha da direita (hop adicionado pelo ingress confiável) para a esquerda até o primeiro IP não-proxy.
        foreach (array_reverse($validHops) as $hop) {
            if (!$this->isTrustedProxy($hop)) {
                return $hop;
            }
        }

        return $validHops[0];
    }

    private function normalizeIp(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '' || filter_var($trimmed, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        return $trimmed;
    }

    private function isTrustedProxy(string $ip): bool
    {
        if ($this->trustedCidrs === null) {
            // Aceita apenas faixas privadas RFC 1918, ULA IPv6 e loopback/reservadas (rejeita IPs públicos roteáveis).
            return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        }

        foreach ($this->trustedCidrs as $cidr) {
            if ($this->ipMatchesCidr($ip, $cidr)) {
                return true;
            }
        }

        return false;
    }

    private function ipMatchesCidr(string $ip, string $cidr): bool
    {
        $ipBin = inet_pton($ip);
        $parsed = $ipBin !== false ? $this->parseCidr($cidr) : null;
        if ($ipBin === false || $parsed === null) {
            return false;
        }

        [$subnetBin, $prefix] = $parsed;
        if (strlen($ipBin) !== strlen($subnetBin) || $prefix > strlen($ipBin) * 8) {
            return false;
        }

        return $this->compareMaskedBytes($ipBin, $subnetBin, $prefix);
    }

    /**
     * @return array{0: string, 1: int}|null
     */
    private function parseCidr(string $cidr): ?array
    {
        if (!str_contains($cidr, '/')) {
            $subnetBin = inet_pton(trim($cidr));

            return $subnetBin !== false ? [$subnetBin, strlen($subnetBin) * 8] : null;
        }

        [$subnet, $prefixRaw] = explode('/', $cidr, 2);
        $subnetBin = inet_pton(trim($subnet));
        $prefixStr = trim($prefixRaw);
        if ($subnetBin === false || !ctype_digit($prefixStr)) {
            return null;
        }

        return [$subnetBin, (int) $prefixStr];
    }

    private function compareMaskedBytes(string $ipBin, string $subnetBin, int $prefix): bool
    {
        $fullBytes = intdiv($prefix, 8);
        if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
            return false;
        }

        $remainingBits = $prefix % 8;
        if ($remainingBits === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainingBits)) & 0xFF;

        return (ord($ipBin[$fullBytes]) & $mask) === (ord($subnetBin[$fullBytes]) & $mask);
    }
}
