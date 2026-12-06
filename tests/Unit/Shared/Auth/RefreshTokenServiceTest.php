<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Auth;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\AuthStorageException;
use Tag\Shared\Auth\Jwt\KeyRing;
use Tag\Shared\Auth\RefreshToken\NewRefreshToken;
use Tag\Shared\Auth\RefreshToken\RefreshTokenRecord;
use Tag\Shared\Auth\RefreshToken\RefreshTokenRepository;
use Tag\Shared\Auth\RefreshToken\RefreshTokenService;
use Tag\Shared\Auth\RefreshToken\UserCredentialState;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Tests\Support\Fakes\FakeTransactionManager;

use function hash;
use function str_repeat;
use function strlen;

final class RefreshTokenServiceTest extends TestCase
{
    public function testRotatesTokenAndRevokesEntireFamilyOnReuse(): void
    {
        $clock = new FixedClock('2026-12-01T12:00:00+00:00');
        $ring = new KeyRing(['k1' => str_repeat('r', 32)], 'k1');
        $users = [
            42 => new UserCredentialState(42, true, '$2y$10$hash-v1'),
        ];
        $repo = $this->createInMemoryRepository($users);
        $tx = new FakeTransactionManager();
        $service = new RefreshTokenService($repo, $tx, $ring, $clock);

        $first = $service->issue(42, '$2y$10$hash-v1', 'DEMO', '28000001', 2026);
        self::assertSame(64, strlen($first->rawToken));
        self::assertSame(hash('sha256', $first->rawToken), $first->record->tokenHash);
        self::assertNotSame($first->rawToken, $first->record->tokenHash);

        $clock->advance('+10 days');
        $second = $service->rotate($first->rawToken, 'DEMO');
        self::assertSame($first->record->familyId, $second->record->familyId);
        self::assertSame($first->record->sessionId, $second->record->sessionId);
        self::assertNotSame($first->rawToken, $second->rawToken);

        // Reuso do primeiro token já rotacionado → falha 401 E revoga toda a família com commit (sem rollback!).
        $clock->advance('+1 minute');
        try {
            $service->rotate($first->rawToken, 'DEMO');
            self::fail('Reuso de refresh token deveria lançar 401.');
        } catch (AccessDeniedException $e) {
            self::assertSame(401, $e->getCode());
        }
        self::assertSame(3, $tx->completed, 'A revogação da família precisa commitar dentro da transação.');
        self::assertSame(0, $tx->failed, 'A exceção 401 não pode causar rollback da revogação.');

        // O segundo token (que era o mais recente da família) também foi revogado!
        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionCode(401);
        $service->rotate($second->rawToken, 'DEMO');
    }

    public function testEnforcesIdle30DayAndAbsolute90DayExpirations(): void
    {
        $clock = new FixedClock('2026-12-01T00:00:00+00:00');
        $ring = new KeyRing(['k1' => str_repeat('e', 32)], 'k1');
        $users = [
            10 => new UserCredentialState(10, true, '$2y$10$hash-a'),
        ];
        $repo = $this->createInMemoryRepository($users);
        $service = new RefreshTokenService($repo, new FakeTransactionManager(), $ring, $clock);

        // 1) Expiração por ociosidade (30 dias)
        $idleToken = $service->issue(10, '$2y$10$hash-a', 'DEMO');
        $clock->advance('+30 days +1 second');
        try {
            $service->rotate($idleToken->rawToken, 'DEMO');
            self::fail('Token ocioso por mais de 30 dias deveria expirar.');
        } catch (AccessDeniedException $e) {
            self::assertSame(401, $e->getCode());
        }

        // 2) Expiração absoluta (90 dias), mesmo rotacionando a cada 25 dias
        $clock = new FixedClock('2026-12-01T00:00:00+00:00');
        $service = new RefreshTokenService($repo, new FakeTransactionManager(), $ring, $clock);
        $current = $service->issue(10, '$2y$10$hash-a', 'DEMO');

        for ($i = 0; $i < 3; $i++) {
            $clock->advance('+25 days');
            $current = $service->rotate($current->rawToken, 'DEMO');
        }

        // Total: 75 dias → próximo +16 dias = 91 dias (ultrapassa o teto absoluto de 90 dias).
        $clock->advance('+16 days');
        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionCode(401);
        $service->rotate($current->rawToken, 'DEMO');
    }

    public function testRevokesFamilyWhenPasswordChangesOrUserIsDeactivated(): void
    {
        $clock = new FixedClock('2026-12-01T00:00:00+00:00');
        $ring = new KeyRing(['k1' => str_repeat('p', 32)], 'k1');
        $users = [
            7 => new UserCredentialState(7, true, '$2y$10$senha-1'),
            8 => new UserCredentialState(8, true, '$2y$10$senha-2'),
        ];
        $repo = $this->createInMemoryRepository($users);
        $service = new RefreshTokenService($repo, new FakeTransactionManager(), $ring, $clock);

        $token7 = $service->issue(7, '$2y$10$senha-1', 'DEMO');
        $token8 = $service->issue(8, '$2y$10$senha-2', 'DEMO');

        // Troca de senha do usuário 7
        $users[7] = new UserCredentialState(7, true, '$2y$10$senha-nova');
        try {
            $service->rotate($token7->rawToken, 'DEMO');
            self::fail('Troca de senha deveria revogar o refresh token.');
        } catch (AccessDeniedException $e) {
            self::assertSame(401, $e->getCode());
        }

        // Desativação do usuário 8
        $users[8] = new UserCredentialState(8, false, '$2y$10$senha-2');
        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionCode(401);
        $service->rotate($token8->rawToken, 'DEMO');
    }

    public function testExplicitRevokeFamilyInvalidatesActiveTokenAndValidatesContextBounds(): void
    {
        $clock = new FixedClock('2026-12-01T00:00:00+00:00');
        $ring = new KeyRing(['k1' => str_repeat('f', 32)], 'k1');
        $users = [
            9 => new UserCredentialState(9, true, '$2y$10$senha-9'),
        ];
        $repo = $this->createInMemoryRepository($users);
        $tx = new FakeTransactionManager();
        $service = new RefreshTokenService($repo, $tx, $ring, $clock);

        $issued = $service->issue(9, '$2y$10$senha-9', 'DEMO', '28000001', 2026, 'sid-custom-1');
        $service->revokeFamily($issued->record->familyId);
        self::assertSame(2, $tx->completed);

        try {
            $service->rotate($issued->rawToken, 'DEMO');
            self::fail('Token de família explicitamente revogada deveria lançar 401.');
        } catch (AccessDeniedException $e) {
            self::assertSame(401, $e->getCode());
        }

        // Valida limites de persistência de school, year e sessionId
        foreach ([
            ['', 2026, null],
            ['123456789', 2026, null],
            ['28000001', 0, null],
            ['28000001', 2026, ''],
            ['28000001', 2026, str_repeat('s', 37)],
        ] as [$school, $year, $sid]) {
            try {
                $service->issue(9, '$2y$10$senha-9', 'DEMO', $school, $year, $sid);
                self::fail('Contexto inválido deveria lançar InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testRejectsRotationWhenOuterTransactionIsAlreadyActive(): void
    {
        $clock = new FixedClock('2026-12-01T00:00:00+00:00');
        $ring = new KeyRing(['k1' => str_repeat('t', 32)], 'k1');
        $users = [
            11 => new UserCredentialState(11, true, '$2y$10$senha-11'),
        ];
        $outerActive = false;
        $repo = $this->createInMemoryRepository($users, $outerActive);
        $service = new RefreshTokenService($repo, new FakeTransactionManager(), $ring, $clock);

        $issued = $service->issue(11, '$2y$10$senha-11', 'DEMO');
        $outerActive = true;

        $this->expectException(AuthStorageException::class);
        $service->rotate($issued->rawToken, 'DEMO');
    }

    public function testRevokeSessionRevokesTheWholeFamilyOfTheSidAndUpdateSessionContextChangesOnlyTheActiveToken(): void
    {
        $clock = new FixedClock('2026-12-01T12:00:00+00:00');
        $ring = new KeyRing(['k1' => str_repeat('s', 32)], 'k1');
        $users = [7 => new UserCredentialState(7, true, '$2y$10$hash-s')];
        $service = new RefreshTokenService($this->createInMemoryRepository($users), new FakeTransactionManager(), $ring, $clock);

        $issued = $service->issue(7, '$2y$10$hash-s', 'DEMO', '28000001', 2026);
        $service->updateSessionContext(7, $issued->record->sessionId, '28000002', 2025);

        $rotated = $service->rotate($issued->rawToken, 'DEMO');
        self::assertSame('28000002', $rotated->record->school);
        self::assertSame(2025, $rotated->record->year);

        // Sessão de outro usuário ou sid vazio são ignorados (idempotente).
        $service->revokeSession(8, $issued->record->sessionId);
        $service->revokeSession(7, '');
        $service->updateSessionContext(7, '', '28000001', 2026);

        $service->revokeSession(7, $issued->record->sessionId);
        $service->revokeSession(7, $issued->record->sessionId);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionCode(401);
        $service->rotate($rotated->rawToken, 'DEMO');
    }

    /**
     * @param array<int, UserCredentialState> $users
     */
    private function createInMemoryRepository(array &$users, bool &$activeTransaction = false): RefreshTokenRepository
    {
        return new class ($users, $activeTransaction) implements RefreshTokenRepository {
            /** @var array<int, RefreshTokenRecord> */
            private array $records = [];

            private int $nextId = 1;

            /**
             * @param array<int, UserCredentialState> $users
             */
            public function __construct(private array &$users, private bool &$activeTransaction)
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
                    id: $id,
                    tokenHash: $token->tokenHash,
                    familyId: $token->familyId,
                    userId: $token->userId,
                    sessionId: $token->sessionId,
                    school: $token->school,
                    year: $token->year,
                    createdAt: $token->createdAt,
                    lastUsedAt: null,
                    idleExpiresAt: $token->idleExpiresAt,
                    absoluteExpiresAt: $token->absoluteExpiresAt,
                    usedAt: null,
                    revokedAt: null,
                    replacedById: null,
                    credentialFingerprint: $token->credentialFingerprint,
                );
                $this->records[$id] = $record;

                return $record;
            }

            public function markUsedAndReplaced(int $id, DateTimeImmutable $usedAt, int $replacedById): void
            {
                $old = $this->records[$id];
                $this->records[$id] = new RefreshTokenRecord(
                    id: $old->id,
                    tokenHash: $old->tokenHash,
                    familyId: $old->familyId,
                    userId: $old->userId,
                    sessionId: $old->sessionId,
                    school: $old->school,
                    year: $old->year,
                    createdAt: $old->createdAt,
                    lastUsedAt: $usedAt,
                    idleExpiresAt: $old->idleExpiresAt,
                    absoluteExpiresAt: $old->absoluteExpiresAt,
                    usedAt: $usedAt,
                    revokedAt: $old->revokedAt,
                    replacedById: $replacedById,
                    credentialFingerprint: $old->credentialFingerprint,
                );
            }

            public function revokeFamily(string $familyId, DateTimeImmutable $revokedAt): void
            {
                foreach ($this->records as $id => $record) {
                    if ($record->familyId === $familyId && $record->revokedAt === null) {
                        $this->records[$id] = new RefreshTokenRecord(
                            id: $record->id,
                            tokenHash: $record->tokenHash,
                            familyId: $record->familyId,
                            userId: $record->userId,
                            sessionId: $record->sessionId,
                            school: $record->school,
                            year: $record->year,
                            createdAt: $record->createdAt,
                            lastUsedAt: $record->lastUsedAt,
                            idleExpiresAt: $record->idleExpiresAt,
                            absoluteExpiresAt: $record->absoluteExpiresAt,
                            usedAt: $record->usedAt,
                            revokedAt: $revokedAt,
                            replacedById: $record->replacedById,
                            credentialFingerprint: $record->credentialFingerprint,
                        );
                    }
                }
            }

            public function revokeBySessionId(int $userId, string $sessionId, DateTimeImmutable $revokedAt): void
            {
                foreach ($this->records as $record) {
                    if ($record->userId === $userId && $record->sessionId === $sessionId) {
                        $this->revokeFamily($record->familyId, $revokedAt);
                    }
                }
            }

            public function updateActiveSessionContext(int $userId, string $sessionId, ?string $school, int $year): void
            {
                foreach ($this->records as $id => $record) {
                    if ($record->userId === $userId && $record->sessionId === $sessionId && $record->usedAt === null && $record->revokedAt === null) {
                        $this->records[$id] = new RefreshTokenRecord(
                            id: $record->id,
                            tokenHash: $record->tokenHash,
                            familyId: $record->familyId,
                            userId: $record->userId,
                            sessionId: $record->sessionId,
                            school: $school,
                            year: $year,
                            createdAt: $record->createdAt,
                            lastUsedAt: $record->lastUsedAt,
                            idleExpiresAt: $record->idleExpiresAt,
                            absoluteExpiresAt: $record->absoluteExpiresAt,
                            usedAt: $record->usedAt,
                            revokedAt: $record->revokedAt,
                            replacedById: $record->replacedById,
                            credentialFingerprint: $record->credentialFingerprint,
                        );
                    }
                }
            }

            public function findUserCredentialState(int $userId): ?UserCredentialState
            {
                return $this->users[$userId] ?? null;
            }

            public function hasActiveTransaction(): bool
            {
                return $this->activeTransaction;
            }
        };
    }
}
