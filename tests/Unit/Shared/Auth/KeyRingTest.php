<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Auth;

use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\Jwt\KeyRing;
use Tag\Shared\Auth\Jwt\KeyRingException;

use function base64_encode;
use function hash_hkdf;
use function json_encode;
use function str_repeat;

use const JSON_THROW_ON_ERROR;

final class KeyRingTest extends TestCase
{
    public function testDerivesDistinctKeysPerTenantUsingExactHkdfFormula(): void
    {
        $master = str_repeat('a', 32);
        $ring = new KeyRing(['k1' => $master], 'k1');

        $demoKey = $ring->deriveKeyForTenant('k1', 'DEMO');
        $otherKey = $ring->deriveKeyForTenant('k1', 'OUTRO');

        self::assertSame(hash_hkdf('sha256', $master, 32, 'tag-jwt:DEMO'), $demoKey);
        self::assertNotSame($demoKey, $otherKey);
        self::assertSame($demoKey, $ring->activeKeyForTenant('DEMO'));
    }

    public function testLoadsJsonPairAndBase64FormatsFromEnv(): void
    {
        $secret1 = str_repeat('1', 32);
        $secret2 = str_repeat('2', 40);

        $fromJson = KeyRing::fromEnv(
            json_encode(['k1' => $secret1, 'k2' => 'base64:' . base64_encode($secret2)], JSON_THROW_ON_ERROR),
            'k2',
        );
        self::assertSame('k2', $fromJson->activeKid());
        self::assertTrue($fromJson->hasKid('k1'));
        self::assertSame(hash_hkdf('sha256', $secret2, 32, 'tag-jwt:DEMO'), $fromJson->activeKeyForTenant('DEMO'));

        $fromPairs = KeyRing::fromEnv('k1:' . $secret1 . ', k2:base64:' . base64_encode($secret2), 'k1');
        self::assertSame('k1', $fromPairs->activeKid());
        self::assertTrue($fromPairs->hasKid('k2'));
    }

    public function testFailsClosedOnMissingShortOrUnknownKeys(): void
    {
        $cases = [
            'JWT_KEYS ausente' => [false, 'k1'],
            'JWT_ACTIVE_KID ausente' => ['{"k1":"' . str_repeat('x', 32) . '"}', false],
            'segredo curto (<32 bytes)' => ['{"k1":"segredo-curto"}', 'k1'],
            'activeKid inexistente' => ['{"k1":"' . str_repeat('x', 32) . '"}', 'k2'],
            'JSON inválido' => ['{quebrado', 'k1'],
            'base64 inválido' => ['{"k1":"base64:!!!"}', 'k1'],
        ];

        foreach ($cases as $label => [$keys, $active]) {
            try {
                KeyRing::fromEnv($keys, $active);
                self::fail('Esperava KeyRingException para: ' . $label);
            } catch (KeyRingException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testCredentialFingerprintSurvivesKeyRotationAndDetectsPasswordOrTenantChange(): void
    {
        $k1 = str_repeat('a', 32);
        $k2 = str_repeat('b', 32);

        $ringV1 = new KeyRing(['k1' => $k1], 'k1');
        $fingerprint = $ringV1->credentialFingerprint('$2y$10$hash-original', 'DEMO');

        $ringV2 = new KeyRing(['k1' => $k1, 'k2' => $k2], 'k2');
        self::assertTrue($ringV2->verifyCredentialFingerprint($fingerprint, '$2y$10$hash-original', 'DEMO'));
        self::assertFalse($ringV2->verifyCredentialFingerprint($fingerprint, '$2y$10$hash-trocado', 'DEMO'));
        self::assertFalse($ringV2->verifyCredentialFingerprint($fingerprint, '$2y$10$hash-original', 'OUTRO'));
    }
}
