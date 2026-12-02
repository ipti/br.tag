<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Auth;

use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\RateLimit\ClientIpResolver;

final class ClientIpResolverTest extends TestCase
{
    public function testIgnoresXForwardedForWhenRemoteAddrIsNotTrustedProxy(): void
    {
        $resolver = new ClientIpResolver();

        self::assertSame('198.51.100.7', $resolver->resolve('198.51.100.7', '203.0.113.9'));
    }

    public function testExtractsRightmostUntrustedClientIpBehindTrustedPrivateProxies(): void
    {
        $resolver = new ClientIpResolver();

        // Cliente real 203.0.113.5 passou pelo ingress 10.0.1.5 e pelo nginx 172.18.0.2 (forjando 198.51.100.1 à esquerda).
        self::assertSame(
            '203.0.113.5',
            $resolver->resolve('172.18.0.2', '198.51.100.1, 203.0.113.5, 10.0.1.5'),
        );
        self::assertSame(
            '203.0.113.42',
            $resolver->resolve('127.0.0.1', '203.0.113.42'),
        );
        self::assertSame(
            '192.168.10.20',
            $resolver->resolve('192.168.1.1', '192.168.10.20, 10.0.0.2'),
        );
    }

    public function testHandlesMissingInvalidOrEnvConfiguredProxies(): void
    {
        $resolver = ClientIpResolver::fromEnv('10.20.0.0/16, 127.0.0.1');

        self::assertSame('203.0.113.8', $resolver->resolve('10.20.1.5', '203.0.113.8'));
        self::assertSame('192.168.1.5', $resolver->resolve('192.168.1.5', '203.0.113.8'));
        self::assertSame('0.0.0.0', $resolver->resolve('not-an-ip', '203.0.113.8'));
        self::assertSame('127.0.0.1', $resolver->resolve('127.0.0.1', 'invalid-ip'));
    }

    public function testFailsClosedOnMalformedCidrPrefixes(): void
    {
        $resolver = ClientIpResolver::fromEnv('10.0.0.0/abc, 10.0.0.0/, 10.0.0.0/-1, 10.0.0.0/33');

        // Nenhum CIDR malformado pode virar `/0` e confiar em X-Forwarded-For de IP público.
        self::assertSame('198.51.100.77', $resolver->resolve('198.51.100.77', '203.0.113.9'));
        self::assertSame('10.0.0.5', $resolver->resolve('10.0.0.5', '203.0.113.9'));
    }
}
