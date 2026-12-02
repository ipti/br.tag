<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Auth;

use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\AuthenticatedPrincipal;
use Tag\Shared\Auth\Claims;
use Tag\Shared\Auth\Jwt\JwtApiAuthenticator;
use Tag\Shared\Auth\Jwt\JwtIssuer;
use Tag\Shared\Auth\Jwt\KeyRing;
use Tag\Shared\Auth\Jwt\KeyRingException;
use Tag\Shared\Auth\LoginInfo;
use Tag\Shared\Auth\PrincipalResolver;
use Tag\Shared\Auth\SubjectKind;
use Tag\Shared\Exception\AccessDeniedException;

use function getenv;
use function putenv;
use function str_repeat;

final class JwtApiAuthenticatorTest extends TestCase
{
    public function testReturnsNullWhenAuthorizationHeaderIsAbsent(): void
    {
        $authenticator = new JwtApiAuthenticator(
            principalResolver: $this->makeResolver(null),
            keyRing: null,
            clock: new FixedClock('2026-12-02T12:00:00+00:00'),
            expectedIssuer: 'demo.tag.ong.br',
            expectedTenant: 'DEMO',
        );

        self::assertNull($authenticator->authenticate(null));
        self::assertNull($authenticator->authenticate('   '));
    }

    public function testAuthenticatesValidBearerJwtAndRejectsInvalidOrRevokedPrincipal(): void
    {
        $clock = new FixedClock('2026-12-02T12:00:00+00:00');
        $ring = new KeyRing(['k1' => str_repeat('j', 32)], 'k1');
        $token = (new JwtIssuer($ring, $clock))
            ->issue(new Claims('client:nham', SubjectKind::Client, ['foods.requests:write']), 'demo.tag.ong.br', 'DEMO');

        $expectedPrincipal = new AuthenticatedPrincipal(
            claims: new Claims('client:nham', SubjectKind::Client, ['foods.requests:write']),
            login: new LoginInfo(99, 'api-client-nham', 'br-nham'),
        );

        $authenticator = new JwtApiAuthenticator(
            principalResolver: $this->makeResolver($expectedPrincipal),
            keyRing: $ring,
            clock: $clock,
            expectedIssuer: 'demo.tag.ong.br',
            expectedTenant: 'DEMO',
        );

        $authenticated = $authenticator->authenticate('Bearer ' . $token->token);
        self::assertNotNull($authenticated);
        self::assertSame('client:nham', $authenticated->claims->subject);
        self::assertSame(99, $authenticated->login->id);

        // Esquema não-Bearer → 401
        try {
            $authenticator->authenticate('Basic abcdef');
            self::fail('Esquema Basic não deve ser aceito em rota Bearer.');
        } catch (AccessDeniedException $e) {
            self::assertSame(401, $e->getCode());
        }

        // Principal revogado/inativo → 401
        $revokedAuth = new JwtApiAuthenticator(
            principalResolver: $this->makeResolver(null),
            keyRing: $ring,
            clock: $clock,
            expectedIssuer: 'demo.tag.ong.br',
            expectedTenant: 'DEMO',
        );
        try {
            $revokedAuth->authenticate('Bearer ' . $token->token);
            self::fail('Principal revogado deveria ser rejeitado com 401.');
        } catch (AccessDeniedException $e) {
            self::assertSame(401, $e->getCode());
        }

        // Token emitido para tenant DEMO é rejeitado quando o autenticador espera OUTRO → 401
        $otherTenantAuth = new JwtApiAuthenticator(
            principalResolver: $this->makeResolver($expectedPrincipal),
            keyRing: $ring,
            clock: $clock,
            expectedIssuer: 'demo.tag.ong.br',
            expectedTenant: 'OUTRO',
        );
        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionCode(401);
        $otherTenantAuth->authenticate('Bearer ' . $token->token);
    }

    public function testFailsClosedWithKeyRingExceptionWhenBearerArrivesWithoutJwtKeys(): void
    {
        $prevKeys = getenv('JWT_KEYS');
        $prevKid = getenv('JWT_ACTIVE_KID');

        try {
            putenv('JWT_KEYS=');
            putenv('JWT_ACTIVE_KID=');

            $authenticator = new JwtApiAuthenticator(
                principalResolver: $this->makeResolver(null),
                keyRing: null,
                clock: new FixedClock('2026-12-02T12:00:00+00:00'),
                expectedIssuer: 'demo.tag.ong.br',
                expectedTenant: 'DEMO',
            );

            $this->expectException(KeyRingException::class);
            $authenticator->authenticate('Bearer qualquer.token.jwt');
        } finally {
            putenv($prevKeys === false ? 'JWT_KEYS' : 'JWT_KEYS=' . $prevKeys);
            putenv($prevKid === false ? 'JWT_ACTIVE_KID' : 'JWT_ACTIVE_KID=' . $prevKid);
        }
    }

    private function makeResolver(?AuthenticatedPrincipal $result): PrincipalResolver
    {
        return new class ($result) implements PrincipalResolver {
            public function __construct(private readonly ?AuthenticatedPrincipal $result)
            {
            }

            public function resolve(Claims $claims): ?AuthenticatedPrincipal
            {
                if ($this->result === null) {
                    return null;
                }

                return new AuthenticatedPrincipal(
                    claims: $claims,
                    login: $this->result->login,
                    usersSchools: $this->result->usersSchools,
                    hardfoot: $this->result->hardfoot,
                );
            }
        };
    }
}
