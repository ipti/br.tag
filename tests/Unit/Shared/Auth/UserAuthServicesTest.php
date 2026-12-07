<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Auth;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\Application\PasswordAuthenticator;
use Tag\Shared\Auth\AuthAuditLogger;
use Tag\Shared\Auth\Domain\UserPasswordRecord;
use Tag\Shared\Auth\Domain\UserScopes;
use Tag\Shared\Auth\Jwt\JwtIssuer;
use Tag\Shared\Auth\Jwt\JwtVerifier;
use Tag\Shared\Auth\Jwt\KeyRing;
use Tag\Shared\Auth\RateLimit\AuthAttemptRepository;
use Tag\Shared\Auth\RateLimit\AuthRateLimiter;
use Tag\Shared\Auth\RateLimitExceededException;
use Tag\Shared\Auth\RefreshToken\NewRefreshToken;
use Tag\Shared\Auth\RefreshToken\RefreshTokenRecord;
use Tag\Shared\Auth\RefreshToken\RefreshTokenRepository;
use Tag\Shared\Auth\RefreshToken\RefreshTokenService;
use Tag\Shared\Auth\RefreshToken\UserCredentialState;
use Tag\Shared\Auth\SchoolRef;
use Tag\Shared\Auth\SubjectKind;
use Tag\Shared\Auth\UserAuth\LoginWithPasswordInput;
use Tag\Shared\Auth\UserAuth\LoginWithPasswordService;
use Tag\Shared\Auth\UserAuth\LogoutSessionInput;
use Tag\Shared\Auth\UserAuth\LogoutSessionService;
use Tag\Shared\Auth\UserAuth\RefreshUserTokenInput;
use Tag\Shared\Auth\UserAuth\RefreshUserTokenService;
use Tag\Shared\Auth\UserAuth\SwitchUserContextInput;
use Tag\Shared\Auth\UserAuth\SwitchUserContextService;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Tests\Support\Fakes\FakeTransactionManager;

use function password_hash;
use function sprintf;
use function str_repeat;

use const PASSWORD_BCRYPT;

final class UserAuthServicesTest extends TestCase
{
    public function testLoginServiceRejectsM2mInvalidCredentialsAndRateLimitAndIssuesValidJwt(): void
    {
        $env = $this->makeEnv(clientLimit: 2, ipLimit: 5);
        $service = $env['login'];
        $input = new LoginWithPasswordInput('maria', 'certa', 2026, self::ip(1), 'localhost', 'DEMO');

        try {
            $service->handle($input, new UserContext(0, true, null, null, [], []));
            self::fail('Cliente M2M deveria receber 403.');
        } catch (AccessDeniedException $e) {
            self::assertSame(403, $e->getCode());
        }

        $human = new UserContext(0, false, null, null, [], []);
        $result = $service->handle($input, $human);
        self::assertSame(UserScopes::APP_USER, $result->scope);
        self::assertSame('28000001', $result->school);
        self::assertSame(2026, $result->year);
        self::assertSame(1, $env['audit']->count);

        $claims = $env['verifier']->verify($result->accessToken, 'localhost', 'DEMO');
        self::assertSame('user:10', $claims->subject);
        self::assertSame(SubjectKind::User, $claims->kind);
        self::assertSame([UserScopes::APP_USER], $claims->scopes);
        self::assertSame('28000001', $claims->school);
        self::assertSame(2026, $claims->year);
        self::assertNotNull($claims->sessionId);

        // 2ª tentativa com senha errada → 401
        try {
            $service->handle(new LoginWithPasswordInput('maria', 'errada', 2026, self::ip(1), 'localhost', 'DEMO'), $human);
            self::fail('Senha errada deveria receber 401.');
        } catch (AccessDeniedException $e) {
            self::assertSame(401, $e->getCode());
        }

        // 3ª tentativa acima do limite de 2/min → 429 com retryAfterSeconds
        try {
            $service->handle($input, $human);
            self::fail('Tentativa acima do limite deveria lançar RateLimitExceededException.');
        } catch (RateLimitExceededException $e) {
            self::assertSame(429, $e->getCode());
            self::assertGreaterThanOrEqual(1, $e->retryAfterSeconds);
        }
    }

    public function testRefreshServiceRejectsM2mRateLimitAndRevokesFamilyWhenSchoolIsRemoved(): void
    {
        $env = $this->makeEnv(clientLimit: 10, ipLimit: 4);
        $human = new UserContext(0, false, null, null, [], []);
        $login = $env['login']->handle(new LoginWithPasswordInput('maria', 'certa', 2026, self::ip(2), 'localhost', 'DEMO'), $human);

        try {
            $env['refresh']->handle(new RefreshUserTokenInput($login->refreshToken, self::ip(3), 'localhost', 'DEMO'), new UserContext(0, true, null, null, [], []));
            self::fail('Cliente M2M deveria receber 403.');
        } catch (AccessDeniedException $e) {
            self::assertSame(403, $e->getCode());
        }

        // Rotação feliz preserva escola e ano.
        $rotated = $env['refresh']->handle(new RefreshUserTokenInput($login->refreshToken, self::ip(3), 'localhost', 'DEMO'), $human);
        self::assertNotSame($login->refreshToken, $rotated->refreshToken);
        self::assertSame('28000001', $rotated->school);
        self::assertSame(2026, $rotated->year);

        // Remove a escola da usuária: refresh responde 403 E revoga a família inteira (não deixa token órfão).
        $env['accounts']->schoolsByUser[10] = [new SchoolRef('28000002', 'Beta')];
        try {
            $env['refresh']->handle(new RefreshUserTokenInput($rotated->refreshToken, self::ip(3), 'localhost', 'DEMO'), $human);
            self::fail('Escola revogada deveria receber 403.');
        } catch (AccessDeniedException $e) {
            self::assertSame(403, $e->getCode());
        }

        // Mesmo devolvendo a escola depois, a família já foi revogada (401).
        $env['accounts']->schoolsByUser[10] = [new SchoolRef('28000001', 'Alfa')];
        try {
            $env['refresh']->handle(new RefreshUserTokenInput($rotated->refreshToken, self::ip(3), 'localhost', 'DEMO'), $human);
            self::fail('Família revogada deveria responder 401.');
        } catch (AccessDeniedException $e) {
            self::assertSame(401, $e->getCode());
        }
    }

    public function testRefreshServiceReturns429WhenIpRateLimitIsExceeded(): void
    {
        $env = $this->makeEnv(clientLimit: 10, ipLimit: 1);
        $human = new UserContext(0, false, null, null, [], []);

        try {
            $env['refresh']->handle(new RefreshUserTokenInput('invalido', self::ip(5), 'localhost', 'DEMO'), $human);
            self::fail('Token inválido deveria responder 401.');
        } catch (AccessDeniedException $e) {
            self::assertSame(401, $e->getCode());
        }

        $this->expectException(RateLimitExceededException::class);
        $env['refresh']->handle(new RefreshUserTokenInput('invalido', self::ip(5), 'localhost', 'DEMO'), $human);
    }

    public function testLogoutAndSwitchContextServicesEnforceActorActiveUserAndSchoolPolicy(): void
    {
        $env = $this->makeEnv();
        $human = new UserContext(0, false, null, null, [], []);
        $login = $env['login']->handle(new LoginWithPasswordInput('maria', 'certa', 2026, self::ip(6), 'localhost', 'DEMO'), $human);
        $claims = $env['verifier']->verify($login->accessToken, 'localhost', 'DEMO');
        $actor = new UserContext(10, false, '28000001', 2026, [], [UserScopes::APP_USER]);

        // SwitchContext: M2M → 403, userId <= 0 → 401, escola proibida → 403.
        foreach ([
            [new UserContext(10, true, null, null, [], [UserScopes::APP_USER]), '28000002', 403],
            [new UserContext(0, false, null, null, [], [UserScopes::APP_USER]), '28000002', 401],
            [$actor, '28999999', 403],
        ] as [$badActor, $school, $expectedCode]) {
            try {
                $env['context']->handle(new SwitchUserContextInput($school, 2025, $claims->sessionId, 'localhost', 'DEMO'), $badActor);
                self::fail("Era esperado HTTP {$expectedCode}.");
            } catch (AccessDeniedException $e) {
                self::assertSame($expectedCode, $e->getCode());
            }
        }

        // SwitchContext válido atualiza a família de refresh e mantém o mesmo sid.
        $switched = $env['context']->handle(new SwitchUserContextInput('28000002', 2025, $claims->sessionId, 'localhost', 'DEMO'), $actor);
        self::assertSame('28000002', $switched->school);
        self::assertSame(2025, $switched->year);
        $switchedClaims = $env['verifier']->verify($switched->accessToken, 'localhost', 'DEMO');
        self::assertSame($claims->sessionId, $switchedClaims->sessionId);

        // Logout: M2M → 403, userId <= 0 → 401, sid vazio → revoked=false, sid válido → revoga família.
        foreach ([
            [new UserContext(10, true, null, null, [], [UserScopes::APP_USER]), 403],
            [new UserContext(0, false, null, null, [], [UserScopes::APP_USER]), 401],
        ] as [$badActor, $expectedCode]) {
            try {
                $env['logout']->handle(new LogoutSessionInput($claims->sessionId), $badActor);
                self::fail("Era esperado HTTP {$expectedCode}.");
            } catch (AccessDeniedException $e) {
                self::assertSame($expectedCode, $e->getCode());
            }
        }

        self::assertFalse($env['logout']->handle(new LogoutSessionInput('  '), $actor)->revoked);
        self::assertTrue($env['logout']->handle(new LogoutSessionInput($claims->sessionId), $actor)->revoked);

        // Refresh após logout falha com 401.
        try {
            $env['refresh']->handle(new RefreshUserTokenInput($login->refreshToken, self::ip(7), 'localhost', 'DEMO'), $human);
            self::fail('Refresh após logout deveria falhar com 401.');
        } catch (AccessDeniedException $e) {
            self::assertSame(401, $e->getCode());
        }

        // Usuário desativado no SwitchContext → 401.
        $env['accounts']->addUser(new UserPasswordRecord(10, 'maria', 'Maria', $env['accounts']->hashOf(10), false));
        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionCode(401);
        $env['context']->handle(new SwitchUserContextInput('28000002', 2025, $claims->sessionId, 'localhost', 'DEMO'), $actor);
    }

    /**
     * @return array{
     *     accounts: FakeUserAccounts,
     *     audit: object,
     *     verifier: JwtVerifier,
     *     login: LoginWithPasswordService,
     *     refresh: RefreshUserTokenService,
     *     logout: LogoutSessionService,
     *     context: SwitchUserContextService
     * }
     */
    private function makeEnv(int $clientLimit = 10, int $ipLimit = 30): array
    {
        $clock = new FixedClock('2026-12-01T12:00:00+00:00');
        $keyRing = new KeyRing(['k1' => str_repeat('a', 32)], 'k1');
        $hash = password_hash('certa', PASSWORD_BCRYPT, ['cost' => 4]);

        $accounts = new FakeUserAccounts();
        $accounts->addUser(new UserPasswordRecord(10, 'maria', 'Maria', $hash, true));
        $accounts->schoolsByUser[10] = [new SchoolRef('28000001', 'Alfa'), new SchoolRef('28000002', 'Beta')];

        $authenticator = new PasswordAuthenticator($accounts, new FakeHasher());
        $refreshRepo = $this->makeRefreshRepo($accounts);
        $refreshTokens = new RefreshTokenService($refreshRepo, new FakeTransactionManager(), $keyRing, $clock);
        $rateLimiter = new AuthRateLimiter($this->makeAttemptRepo(), $clock, $clientLimit, $ipLimit);
        $jwtIssuer = new JwtIssuer($keyRing, $clock);
        $verifier = new JwtVerifier($keyRing, $clock);
        $audit = new class () implements AuthAuditLogger {
            public int $count = 0;

            public function logTokenIssued(string $clientId, int $serviceUserId, array $scopes, string $jti, string $tenant): void
            {
                ++$this->count;
            }
        };

        return [
            'accounts' => $accounts,
            'audit' => $audit,
            'verifier' => $verifier,
            'login' => new LoginWithPasswordService($authenticator, $rateLimiter, $refreshTokens, $jwtIssuer, $audit),
            'refresh' => new RefreshUserTokenService($refreshTokens, $authenticator, $rateLimiter, $jwtIssuer, $audit),
            'logout' => new LogoutSessionService($refreshTokens),
            'context' => new SwitchUserContextService($authenticator, $refreshTokens, $jwtIssuer, $audit),
        ];
    }

    private function makeRefreshRepo(FakeUserAccounts $accounts): RefreshTokenRepository
    {
        return new class ($accounts) implements RefreshTokenRepository {
            /** @var array<int, RefreshTokenRecord> */
            private array $records = [];

            private int $nextId = 1;

            public function __construct(private readonly FakeUserAccounts $accounts)
            {
            }

            public function findByTokenHashForUpdate(string $tokenHash): ?RefreshTokenRecord
            {
                foreach ($this->records as $record) {
                    if ($record->tokenHash === $tokenHash) {
                        return $record;
                    }
                }

                return null;
            }

            public function insert(NewRefreshToken $token): RefreshTokenRecord
            {
                $id = $this->nextId++;
                $record = new RefreshTokenRecord(
                    $id,
                    $token->tokenHash,
                    $token->familyId,
                    $token->userId,
                    $token->sessionId,
                    $token->school,
                    $token->year,
                    $token->createdAt,
                    null,
                    $token->idleExpiresAt,
                    $token->absoluteExpiresAt,
                    null,
                    null,
                    null,
                    $token->credentialFingerprint,
                );
                $this->records[$id] = $record;

                return $record;
            }

            public function markUsedAndReplaced(int $id, DateTimeImmutable $usedAt, int $replacedById): void
            {
                $old = $this->records[$id];
                $this->records[$id] = new RefreshTokenRecord(
                    $old->id,
                    $old->tokenHash,
                    $old->familyId,
                    $old->userId,
                    $old->sessionId,
                    $old->school,
                    $old->year,
                    $old->createdAt,
                    $usedAt,
                    $old->idleExpiresAt,
                    $old->absoluteExpiresAt,
                    $usedAt,
                    $old->revokedAt,
                    $replacedById,
                    $old->credentialFingerprint,
                );
            }

            public function revokeFamily(string $familyId, DateTimeImmutable $revokedAt): void
            {
                foreach ($this->records as $id => $r) {
                    if ($r->familyId === $familyId && $r->revokedAt === null) {
                        $this->records[$id] = new RefreshTokenRecord(
                            $r->id,
                            $r->tokenHash,
                            $r->familyId,
                            $r->userId,
                            $r->sessionId,
                            $r->school,
                            $r->year,
                            $r->createdAt,
                            $r->lastUsedAt,
                            $r->idleExpiresAt,
                            $r->absoluteExpiresAt,
                            $r->usedAt,
                            $revokedAt,
                            $r->replacedById,
                            $r->credentialFingerprint,
                        );
                    }
                }
            }

            public function revokeBySessionId(int $userId, string $sessionId, DateTimeImmutable $revokedAt): void
            {
                foreach ($this->records as $r) {
                    if ($r->userId === $userId && $r->sessionId === $sessionId) {
                        $this->revokeFamily($r->familyId, $revokedAt);
                    }
                }
            }

            public function updateActiveSessionContext(int $userId, string $sessionId, ?string $school, int $year): void
            {
                foreach ($this->records as $id => $r) {
                    if ($r->userId === $userId && $r->sessionId === $sessionId && $r->usedAt === null && $r->revokedAt === null) {
                        $this->records[$id] = new RefreshTokenRecord(
                            $r->id,
                            $r->tokenHash,
                            $r->familyId,
                            $r->userId,
                            $r->sessionId,
                            $school,
                            $year,
                            $r->createdAt,
                            $r->lastUsedAt,
                            $r->idleExpiresAt,
                            $r->absoluteExpiresAt,
                            $r->usedAt,
                            $r->revokedAt,
                            $r->replacedById,
                            $r->credentialFingerprint,
                        );
                    }
                }
            }

            public function findUserCredentialState(int $userId): ?UserCredentialState
            {
                $user = $this->accounts->findById($userId);

                return $user === null ? null : new UserCredentialState($user->id, $user->active, $user->passwordHash);
            }

            public function hasActiveTransaction(): bool
            {
                return false;
            }
        };
    }

    private function makeAttemptRepo(): AuthAttemptRepository
    {
        return new class () implements AuthAttemptRepository {
            /** @var array<string, int> */
            private array $buckets = [];

            public function incrementBucket(string $bucketHash, DateTimeImmutable $windowStart): int
            {
                $key = $bucketHash . '|' . $windowStart->getTimestamp();
                $this->buckets[$key] = ($this->buckets[$key] ?? 0) + 1;

                return $this->buckets[$key];
            }

            public function pruneOlderThan(DateTimeImmutable $cutoff): int
            {
                return 0;
            }
        };
    }

    private static function ip(int $lastOctet): string
    {
        return sprintf('203.0.113.%d', $lastOctet);
    }
}
