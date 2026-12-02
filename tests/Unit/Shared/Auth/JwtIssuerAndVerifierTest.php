<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Auth;

use InvalidArgumentException;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Hmac\Sha256;
use Lcobucci\JWT\Signer\Hmac\Sha512;
use Lcobucci\JWT\Signer\Key\InMemory;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\Claims;
use Tag\Shared\Auth\Jwt\JwtIssuer;
use Tag\Shared\Auth\Jwt\JwtVerifier;
use Tag\Shared\Auth\Jwt\KeyRing;
use Tag\Shared\Auth\SubjectKind;
use Tag\Shared\Exception\AccessDeniedException;

use function base64_encode;
use function json_encode;
use function rtrim;
use function str_repeat;
use function strtr;

use const JSON_THROW_ON_ERROR;

final class JwtIssuerAndVerifierTest extends TestCase
{
    public function testIssuesAndVerifiesUserAndClientTokensWithExpectedClaims(): void
    {
        $clock = new FixedClock('2026-12-01T12:00:00+00:00');
        $ring = new KeyRing(['k1' => str_repeat('s', 32)], 'k1');
        $issuer = new JwtIssuer($ring, $clock);
        $verifier = new JwtVerifier($ring, $clock);

        $userClaims = new Claims(
            subject: 'user:42',
            kind: SubjectKind::User,
            scopes: ['grades:read', 'grades:write'],
            school: '28000001',
            year: 2026,
            sessionId: 'sid-uuid-1',
        );

        $issued = $issuer->issue($userClaims, 'demo.tag.ong.br', 'DEMO');
        self::assertSame('k1', $issued->kid);
        self::assertSame(900, $issued->expiresIn);
        self::assertSame('2026-12-01T12:15:00+00:00', $issued->expiresAt->format('c'));

        $verified = $verifier->verify($issued->token, 'demo.tag.ong.br', 'DEMO');
        self::assertSame('user:42', $verified->subject);
        self::assertSame(SubjectKind::User, $verified->kind);
        self::assertSame(['grades:read', 'grades:write'], $verified->scopes);
        self::assertSame('28000001', $verified->school);
        self::assertSame(2026, $verified->year);
        self::assertSame('sid-uuid-1', $verified->sessionId);

        // Token de cliente M2M não carrega school/year mesmo se informados no DTO.
        $clientClaims = new Claims(
            subject: 'client:nham',
            kind: SubjectKind::Client,
            scopes: ['foods.requests:write'],
            school: '28000001',
            year: 2026,
        );
        $clientToken = $issuer->issue($clientClaims, 'demo.tag.ong.br', 'DEMO');
        $verifiedClient = $verifier->verify($clientToken->token, 'demo.tag.ong.br', 'DEMO');

        self::assertSame(SubjectKind::Client, $verifiedClient->kind);
        self::assertSame(['foods.requests:write'], $verifiedClient->scopes);
        self::assertNull($verifiedClient->school);
        self::assertNull($verifiedClient->year);
    }

    public function testTokenIssuedForTenantDemoIsRejectedForTenantOutro(): void
    {
        $clock = new FixedClock('2026-12-01T12:00:00+00:00');
        $ring = new KeyRing(['k1' => str_repeat('m', 32)], 'k1');
        $issuer = new JwtIssuer($ring, $clock);
        $verifier = new JwtVerifier($ring, $clock);

        $issued = $issuer->issue(new Claims('user:7', SubjectKind::User), 'demo.tag.ong.br', 'DEMO');

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionCode(401);

        $verifier->verify($issued->token, 'demo.tag.ong.br', 'OUTRO');
    }

    public function testValidatesExpAndNbfWith30SecondLeeway(): void
    {
        $clock = new FixedClock('2026-12-01T12:00:00+00:00');
        $ring = new KeyRing(['k1' => str_repeat('k', 32)], 'k1');
        $issuer = new JwtIssuer($ring, $clock, ttlSeconds: 900);
        $verifier = new JwtVerifier($ring, $clock, leewaySeconds: 30);

        $issued = $issuer->issue(new Claims('user:7', SubjectKind::User), 'demo.tag.ong.br', 'DEMO');

        // 29s após exp (dentro da tolerância de 30s): aceito.
        $clock->advance('+929 seconds');
        $verified = $verifier->verify($issued->token, 'demo.tag.ong.br', 'DEMO');
        self::assertSame('user:7', $verified->subject);

        // 31s após exp (além da tolerância): rejeitado.
        $clock->advance('+2 seconds');
        try {
            $verifier->verify($issued->token, 'demo.tag.ong.br', 'DEMO');
            self::fail('Token expirado além da tolerância deveria ser rejeitado.');
        } catch (AccessDeniedException $e) {
            self::assertSame(401, $e->getCode());
        }

        // nbf no futuro além de 30s: rejeitado.
        $futureClock = new FixedClock('2026-12-01T12:05:00+00:00');
        $futureToken = (new JwtIssuer($ring, $futureClock))->issue(new Claims('user:7', SubjectKind::User), 'demo.tag.ong.br', 'DEMO');
        $pastVerifier = new JwtVerifier($ring, new FixedClock('2026-12-01T12:04:00+00:00'), leewaySeconds: 30);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionCode(401);
        $pastVerifier->verify($futureToken->token, 'demo.tag.ong.br', 'DEMO');
    }

    public function testSupportsKidRotationAndRejectsRemovedKid(): void
    {
        $clock = new FixedClock('2026-12-01T12:00:00+00:00');
        $k1 = str_repeat('1', 32);
        $k2 = str_repeat('2', 32);

        $tokenK1 = (new JwtIssuer(new KeyRing(['k1' => $k1], 'k1'), $clock))
            ->issue(new Claims('client:1', SubjectKind::Client, ['foods.requests:write']), 'demo.tag.ong.br', 'DEMO');

        // Após rotação para k2 (mantendo k1 no chaveiro): token assinado com k1 continua válido.
        $rotatedRing = new KeyRing(['k1' => $k1, 'k2' => $k2], 'k2');
        $verified = (new JwtVerifier($rotatedRing, $clock))->verify($tokenK1->token, 'demo.tag.ong.br', 'DEMO');
        self::assertSame('client:1', $verified->subject);

        // Após remover k1 do chaveiro: token assinado com k1 é rejeitado com 401.
        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionCode(401);
        (new JwtVerifier(new KeyRing(['k2' => $k2], 'k2'), $clock))->verify($tokenK1->token, 'demo.tag.ong.br', 'DEMO');
    }

    public function testRejectsAlgNoneAndOtherHmacAlgorithms(): void
    {
        $clock = new FixedClock('2026-12-01T12:00:00+00:00');
        $ring = new KeyRing(['k1' => str_repeat('z', 32)], 'k1');
        $verifier = new JwtVerifier($ring, $clock);

        // 1) Token forjado com alg: none
        $header = self::base64UrlEncode(json_encode(['alg' => 'none', 'typ' => 'JWT', 'kid' => 'k1'], JSON_THROW_ON_ERROR));
        $payload = self::base64UrlEncode(json_encode([
            'iss' => 'demo.tag.ong.br',
            'aud' => 'DEMO',
            'sub' => 'user:1',
            'iat' => $clock->now()->getTimestamp(),
            'nbf' => $clock->now()->getTimestamp(),
            'exp' => $clock->now()->getTimestamp() + 900,
        ], JSON_THROW_ON_ERROR));
        $unsigned = $header . '.' . $payload . '.';

        try {
            $verifier->verify($unsigned, 'demo.tag.ong.br', 'DEMO');
            self::fail('alg: none deveria ser rejeitado.');
        } catch (AccessDeniedException $e) {
            self::assertSame(401, $e->getCode());
        }

        // 2) Token assinado com HS512 (algoritmo trocado)
        $hs512Config = Configuration::forSymmetricSigner(new Sha512(), InMemory::plainText(str_repeat('q', 64)));
        $hs512Token = $hs512Config->builder()
            ->withHeader('kid', 'k1')
            ->issuedBy('demo.tag.ong.br')
            ->permittedFor('DEMO')
            ->relatedTo('user:1')
            ->issuedAt($clock->now())
            ->canOnlyBeUsedAfter($clock->now())
            ->expiresAt($clock->now()->modify('+15 minutes'))
            ->getToken($hs512Config->signer(), $hs512Config->signingKey())
            ->toString();

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionCode(401);
        $verifier->verify($hs512Token, 'demo.tag.ong.br', 'DEMO');
    }

    public function testRejectsWrongIssuerMissingKidAndInvalidSubjectPrefix(): void
    {
        $clock = new FixedClock('2026-12-01T12:00:00+00:00');
        $ring = new KeyRing(['k1' => str_repeat('v', 32)], 'k1');
        $issuer = new JwtIssuer($ring, $clock);
        $verifier = new JwtVerifier($ring, $clock);

        // 1) iss divergente
        $issued = $issuer->issue(new Claims('user:7', SubjectKind::User), 'demo.tag.ong.br', 'DEMO');
        try {
            $verifier->verify($issued->token, 'outro-host.tag.ong.br', 'DEMO');
            self::fail('iss divergente deveria ser rejeitado.');
        } catch (AccessDeniedException $e) {
            self::assertSame(401, $e->getCode());
        }

        // 2) Header sem kid
        $derivedKey = $ring->deriveKeyForTenant('k1', 'DEMO');
        $hs256Config = Configuration::forSymmetricSigner(new Sha256(), InMemory::plainText($derivedKey));
        $tokenWithoutKid = $hs256Config->builder()
            ->issuedBy('demo.tag.ong.br')
            ->permittedFor('DEMO')
            ->relatedTo('user:7')
            ->issuedAt($clock->now())
            ->canOnlyBeUsedAfter($clock->now())
            ->expiresAt($clock->now()->modify('+15 minutes'))
            ->getToken($hs256Config->signer(), $hs256Config->signingKey())
            ->toString();

        try {
            $verifier->verify($tokenWithoutKid, 'demo.tag.ong.br', 'DEMO');
            self::fail('Token sem kid deveria ser rejeitado.');
        } catch (AccessDeniedException $e) {
            self::assertSame(401, $e->getCode());
        }

        // 3) sub sem prefixo user:/client:
        $tokenWithInvalidSub = $hs256Config->builder()
            ->withHeader('kid', 'k1')
            ->issuedBy('demo.tag.ong.br')
            ->permittedFor('DEMO')
            ->relatedTo('admin:7')
            ->issuedAt($clock->now())
            ->canOnlyBeUsedAfter($clock->now())
            ->expiresAt($clock->now()->modify('+15 minutes'))
            ->getToken($hs256Config->signer(), $hs256Config->signingKey())
            ->toString();

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionCode(401);
        $verifier->verify($tokenWithInvalidSub, 'demo.tag.ong.br', 'DEMO');
    }

    public function testIssuerRejectsMismatchedSubjectPrefixAndWhitespaceInScopes(): void
    {
        $clock = new FixedClock('2026-12-01T12:00:00+00:00');
        $ring = new KeyRing(['k1' => str_repeat('w', 32)], 'k1');
        $issuer = new JwtIssuer($ring, $clock);

        foreach ([
            new Claims('client:1', SubjectKind::User),
            new Claims('user:', SubjectKind::User),
            new Claims('user:1', SubjectKind::User, ['grades read']),
            new Claims('user:1', SubjectKind::User, ["grades\tread"]),
        ] as $invalidClaims) {
            try {
                $issuer->issue($invalidClaims, 'demo.tag.ong.br', 'DEMO');
                self::fail('Claims inválidas deveriam lançar InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    private static function base64UrlEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
