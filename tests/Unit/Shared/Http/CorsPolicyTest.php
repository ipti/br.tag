<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Http;

use PHPUnit\Framework\TestCase;
use Tag\Shared\Http\CorsPolicy;

final class CorsPolicyTest extends TestCase
{
    public function testDeniesAllOriginsWhenEnvIsEmptyOrUnset(): void
    {
        $fromFalse = CorsPolicy::fromEnv(false);
        $fromEmpty = CorsPolicy::fromEnv('   ');

        self::assertFalse($fromFalse->isOriginAllowed('http://permitida'));
        self::assertFalse($fromEmpty->isOriginAllowed('http://permitida'));
        self::assertArrayNotHasKey('Access-Control-Allow-Origin', $fromFalse->preflightHeaders('http://permitida'));
        self::assertSame([], $fromFalse->responseHeaders('http://permitida'));
    }

    public function testAllowsConfiguredOriginsAndIgnoresWildcardOrMalformedEntries(): void
    {
        $policy = CorsPolicy::fromEnv('*, http://Permitida/, https://app.tag.ong.br:8443, http://invalida/caminho, javascript:alert(1)');

        self::assertTrue($policy->isOriginAllowed('http://permitida'));
        self::assertTrue($policy->isOriginAllowed('HTTP://PERMITIDA'));
        self::assertTrue($policy->isOriginAllowed('https://app.tag.ong.br:8443'));
        self::assertFalse($policy->isOriginAllowed('https://app.tag.ong.br'));
        self::assertFalse($policy->isOriginAllowed('http://outra'));
        self::assertFalse($policy->isOriginAllowed('http://invalida/caminho'));
        self::assertFalse($policy->isOriginAllowed('*'));
        self::assertFalse($policy->isOriginAllowed(null));
    }

    public function testPreflightHeadersIncludeCorsOnlyForAllowedOrigins(): void
    {
        $policy = CorsPolicy::fromEnv('http://permitida');

        $allowed = $policy->preflightHeaders('http://permitida');
        self::assertSame('http://permitida', $allowed['Access-Control-Allow-Origin']);
        self::assertStringContainsString('OPTIONS', $allowed['Access-Control-Allow-Methods']);
        self::assertStringContainsString('POST', $allowed['Access-Control-Allow-Methods']);
        self::assertStringContainsString('Authorization', $allowed['Access-Control-Allow-Headers']);
        self::assertStringContainsString('Content-Type', $allowed['Access-Control-Allow-Headers']);
        self::assertSame('600', $allowed['Access-Control-Max-Age']);
        self::assertSame('Origin, Access-Control-Request-Method, Access-Control-Request-Headers', $allowed['Vary']);

        $blocked = $policy->preflightHeaders('http://bloqueada');
        self::assertArrayNotHasKey('Access-Control-Allow-Origin', $blocked);
        self::assertArrayNotHasKey('Access-Control-Allow-Methods', $blocked);
        self::assertSame('Origin, Access-Control-Request-Method, Access-Control-Request-Headers', $blocked['Vary']);
    }

    public function testResponseHeadersEmitAllowOriginOnlyForAllowedOrigins(): void
    {
        $policy = CorsPolicy::fromEnv('https://app.tag.ong.br');

        self::assertSame([
            'Access-Control-Allow-Origin' => 'https://app.tag.ong.br',
            'Vary' => 'Origin',
        ], $policy->responseHeaders('https://app.tag.ong.br'));

        self::assertSame([
            'Vary' => 'Origin',
        ], $policy->responseHeaders('https://intruso.example'));
    }
}
