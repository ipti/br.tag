<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Auth;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\ApiClient\ApiClientCredentials;
use Tag\Shared\Auth\ApiClient\ApiClientManager;
use Tag\Shared\Auth\ApiClient\ApiClientRepository;
use Tag\Shared\Auth\ApiClient\ApiClientSummary;
use Tag\Shared\Exception\NotFoundException;
use Tag\Tests\Support\Fakes\FakeTransactionManager;

use function password_verify;
use function preg_match;
use function str_repeat;
use function str_starts_with;
use function strlen;

final class ApiClientManagerTest extends TestCase
{
    public function testCreatesListsAndRevokesClientInsideTransaction(): void
    {
        $clock = new FixedClock('2026-12-01T14:00:00+00:00');
        $tx = new FakeTransactionManager();
        $state = ['clients' => [], 'users' => []];
        $repo = $this->createInMemoryRepository($state);
        $manager = new ApiClientManager($repo, $tx, $clock);

        $created = $manager->create('  br-nham  ', ['foods.requests:write', 'foods.requests:write'], ['28000001']);

        self::assertSame(1, $tx->completed);
        self::assertSame(0, $tx->failed);
        self::assertSame('br-nham', $created->client->name);
        self::assertSame(['foods.requests:write'], $created->client->scopes);
        self::assertSame(['28000001'], $created->client->allowedSchools);
        self::assertSame(64, strlen($created->rawSecret));
        self::assertTrue(str_starts_with($created->client->serviceUsername, 'api-client-'));
        self::assertLessThanOrEqual(32, strlen($created->client->serviceUsername));

        $storedClient = $state['clients'][$created->client->clientId];
        self::assertNotSame($created->rawSecret, $storedClient['secretHash']);
        self::assertTrue(password_verify($created->rawSecret, $storedClient['secretHash']));

        $storedUser = $state['users'][$created->client->serviceUserId];
        self::assertTrue(str_starts_with($storedUser['password'], '!'));
        self::assertNotSame(1, preg_match('/^[a-fA-F0-9]{32}$/', $storedUser['password']));
        self::assertTrue($storedUser['active']);

        self::assertCount(1, $manager->list());

        $revoked = $manager->revoke($created->client->clientId);
        self::assertFalse($revoked->active);
        self::assertFalse($state['clients'][$created->client->clientId]['active']);
        self::assertFalse($state['users'][$created->client->serviceUserId]['active']);
        self::assertSame(2, $tx->completed);
    }

    public function testRejectsInvalidCreateInputs(): void
    {
        $state = ['clients' => [], 'users' => []];
        $manager = new ApiClientManager(
            $this->createInMemoryRepository($state),
            new FakeTransactionManager(),
            new FixedClock('2026-12-01T14:00:00+00:00'),
        );

        $invalidCases = [
            ['', ['foods.requests:write'], null],
            [str_repeat('a', 151), ['foods.requests:write'], null],
            ['Cliente', [], null],
            ['Cliente', ['foods requests:write'], null],
            ['Cliente', ['foods.requests:write'], []],
            ['Cliente', ['foods.requests:write'], ['   ']],
        ];

        foreach ($invalidCases as [$name, $scopes, $schools]) {
            try {
                $manager->create($name, $scopes, $schools);
                self::fail('Entrada inválida deveria lançar InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testRevokeThrowsNotFoundForUnknownClientIdAndInvalidArgumentForBlank(): void
    {
        $state = ['clients' => [], 'users' => []];
        $manager = new ApiClientManager(
            $this->createInMemoryRepository($state),
            new FakeTransactionManager(),
            new FixedClock('2026-12-01T14:00:00+00:00'),
        );

        try {
            $manager->revoke('   ');
            self::fail('client_id vazio deveria lançar InvalidArgumentException.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->expectException(NotFoundException::class);
        $manager->revoke('00000000-0000-4000-8000-000000000000');
    }

    /**
     * @param array{
     *     clients: array<string, array{summary: ApiClientSummary, secretHash: string, active: bool}>,
     *     users: array<int, array{name: string, username: string, password: string, active: bool}>
     * } $state
     */
    private function createInMemoryRepository(array &$state): ApiClientRepository
    {
        return new class ($state) implements ApiClientRepository {
            private int $nextUserId = 100;

            private int $nextClientId = 1;

            /**
             * @param array{
             *     clients: array<string, array{summary: ApiClientSummary, secretHash: string, active: bool}>,
             *     users: array<int, array{name: string, username: string, password: string, active: bool}>
             * } $state
             */
            public function __construct(private array &$state)
            {
            }

            public function createServiceUser(string $name, string $username, string $unusablePassword, DateTimeImmutable $now): int
            {
                $id = $this->nextUserId++;
                $this->state['users'][$id] = [
                    'name' => $name,
                    'username' => $username,
                    'password' => $unusablePassword,
                    'active' => true,
                ];

                return $id;
            }

            public function insertClient(
                string $clientId,
                string $name,
                string $secretHash,
                array $scopes,
                ?array $allowedSchools,
                int $serviceUserId,
                DateTimeImmutable $now,
            ): int {
                $id = $this->nextClientId++;
                $summary = new ApiClientSummary(
                    id: $id,
                    clientId: $clientId,
                    name: $name,
                    scopes: $scopes,
                    allowedSchools: $allowedSchools,
                    serviceUserId: $serviceUserId,
                    serviceUsername: $this->state['users'][$serviceUserId]['username'],
                    active: true,
                    createdAt: $now,
                    lastUsedAt: null,
                );
                $this->state['clients'][$clientId] = [
                    'summary' => $summary,
                    'secretHash' => $secretHash,
                    'active' => true,
                ];

                return $id;
            }

            public function findAll(): array
            {
                $list = [];
                foreach ($this->state['clients'] as $entry) {
                    $list[] = $entry['summary'];
                }

                return $list;
            }

            public function findByClientId(string $clientId): ?ApiClientSummary
            {
                return $this->state['clients'][$clientId]['summary'] ?? null;
            }

            public function findCredentialsByClientId(string $clientId): ?ApiClientCredentials
            {
                $entry = $this->state['clients'][$clientId] ?? null;
                if ($entry === null) {
                    return null;
                }
                $summary = $entry['summary'];
                $user = $this->state['users'][$summary->serviceUserId];

                return new ApiClientCredentials(
                    id: $summary->id,
                    clientId: $summary->clientId,
                    name: $summary->name,
                    secretHash: $entry['secretHash'],
                    scopes: $summary->scopes,
                    allowedSchools: $summary->allowedSchools,
                    serviceUserId: $summary->serviceUserId,
                    serviceUsername: $summary->serviceUsername,
                    active: $entry['active'],
                    serviceUserActive: $user['active'],
                );
            }

            public function touchLastUsedAt(int $id, DateTimeImmutable $usedAt): void
            {
            }

            public function deactivateClientAndServiceUser(string $clientId, int $serviceUserId): void
            {
                $entry = $this->state['clients'][$clientId];
                $old = $entry['summary'];
                $this->state['clients'][$clientId]['active'] = false;
                $this->state['clients'][$clientId]['summary'] = new ApiClientSummary(
                    id: $old->id,
                    clientId: $old->clientId,
                    name: $old->name,
                    scopes: $old->scopes,
                    allowedSchools: $old->allowedSchools,
                    serviceUserId: $old->serviceUserId,
                    serviceUsername: $old->serviceUsername,
                    active: false,
                    createdAt: $old->createdAt,
                    lastUsedAt: $old->lastUsedAt,
                );
                $this->state['users'][$serviceUserId]['active'] = false;
            }
        };
    }
}
