<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Auth;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\ApiClient\ApiClientCredentials;
use Tag\Shared\Auth\ApiClient\ApiClientRepository;
use Tag\Shared\Auth\ApiClient\ApiClientSummary;
use Tag\Shared\Auth\AuthAuditLogger;
use Tag\Shared\Auth\IssueClientCredentialsTokenInput;
use Tag\Shared\Auth\IssueClientCredentialsTokenService;
use Tag\Shared\Auth\Jwt\JwtIssuer;
use Tag\Shared\Auth\Jwt\JwtVerifier;
use Tag\Shared\Auth\Jwt\KeyRing;
use Tag\Shared\Auth\OAuthErrorException;
use Tag\Shared\Auth\RateLimit\AuthAttemptRepository;
use Tag\Shared\Auth\RateLimit\AuthRateLimiter;
use Tag\Shared\Auth\SubjectKind;
use Tag\Shared\Auth\UserContext;

use function base64_encode;
use function password_hash;
use function str_repeat;

use const PASSWORD_BCRYPT;

final class IssueClientCredentialsTokenServiceTest extends TestCase
{
    public function testIssuesJwtUpdatesLastUsedAndLogsAuditWithoutSecretOrToken(): void
    {
        $clock = new FixedClock('2026-12-02T12:00:00+00:00');
        $ring = new KeyRing(['k1' => str_repeat('a', 32)], 'k1');
        $secret = 'segredo-m2m-valido-123456';
        $credentials = new ApiClientCredentials(
            id: 7,
            clientId: 'client-uuid-1',
            name: 'br-nham',
            secretHash: password_hash($secret, PASSWORD_BCRYPT, ['cost' => 10]),
            scopes: ['foods.requests:write', 'ping:read'],
            allowedSchools: ['28000001'],
            serviceUserId: 901,
            serviceUsername: 'api-client-1234',
            active: true,
            serviceUserActive: true,
        );

        $state = ['clients' => ['client-uuid-1' => $credentials], 'touched' => [], 'logs' => []];
        $service = $this->makeService($state, $ring, $clock);

        $result = $service->handle(
            new IssueClientCredentialsTokenInput(
                authorizationHeader: 'Basic ' . base64_encode('client-uuid-1:' . $secret),
                grantType: 'client_credentials',
                scope: 'foods.requests:write',
                clientIp: '203.0.113.1',
                issuerHost: 'demo.tag.ong.br',
                tenant: 'DEMO',
            ),
            $this->machineActor(),
        );

        self::assertSame('Bearer', $result->tokenType);
        self::assertSame(900, $result->expiresIn);
        self::assertSame('foods.requests:write', $result->scope);
        self::assertSame([7 => '2026-12-02T12:00:00+00:00'], $state['touched']);

        $claims = (new JwtVerifier($ring, $clock))->verify($result->accessToken, 'demo.tag.ong.br', 'DEMO');
        self::assertSame('client:client-uuid-1', $claims->subject);
        self::assertSame(SubjectKind::Client, $claims->kind);
        self::assertSame(['foods.requests:write'], $claims->scopes);
        self::assertNull($claims->school);
        self::assertNull($claims->year);

        self::assertCount(1, $state['logs']);
        self::assertSame('client-uuid-1', $state['logs'][0]['clientId']);
        self::assertSame(901, $state['logs'][0]['serviceUserId']);
        self::assertNotSame($result->accessToken, $state['logs'][0]['jti']);
    }

    public function testMissingClientAndWrongSecretProduceIndistinguishable401(): void
    {
        $clock = new FixedClock('2026-12-02T12:00:00+00:00');
        $ring = new KeyRing(['k1' => str_repeat('b', 32)], 'k1');
        $credentials = new ApiClientCredentials(
            id: 7,
            clientId: 'existing-client',
            name: 'Cliente',
            secretHash: password_hash('segredo-correto', PASSWORD_BCRYPT, ['cost' => 10]),
            scopes: ['foods.requests:write'],
            allowedSchools: null,
            serviceUserId: 901,
            serviceUsername: 'api-client-existing',
            active: true,
            serviceUserActive: true,
        );

        $state = ['clients' => ['existing-client' => $credentials], 'touched' => [], 'logs' => []];
        $service = $this->makeService($state, $ring, $clock);

        $wrongSecretError = $this->captureOAuthError(fn () => $service->handle(
            new IssueClientCredentialsTokenInput(
                authorizationHeader: 'Basic ' . base64_encode('existing-client:segredo-errado'),
                grantType: 'client_credentials',
                scope: null,
                clientIp: '203.0.113.2',
                issuerHost: 'demo.tag.ong.br',
                tenant: 'DEMO',
            ),
            $this->machineActor(),
        ));

        $missingClientError = $this->captureOAuthError(fn () => $service->handle(
            new IssueClientCredentialsTokenInput(
                authorizationHeader: 'Basic ' . base64_encode('inexistente:qualquer-coisa'),
                grantType: 'client_credentials',
                scope: null,
                clientIp: '203.0.113.3',
                issuerHost: 'demo.tag.ong.br',
                tenant: 'DEMO',
            ),
            $this->machineActor(),
        ));

        self::assertSame(401, $wrongSecretError->statusCode);
        self::assertSame($wrongSecretError->statusCode, $missingClientError->statusCode);
        self::assertSame($wrongSecretError->toPayload(), $missingClientError->toPayload());
        self::assertSame($wrongSecretError->headers, $missingClientError->headers);
        self::assertSame('Basic realm="TAG API"', $wrongSecretError->headers['WWW-Authenticate'] ?? null);
    }

    public function testRejectsInactiveClientGrantErrorsInvalidScopeAndRateLimit(): void
    {
        $clock = new FixedClock('2026-12-02T12:00:00+00:00');
        $ring = new KeyRing(['k1' => str_repeat('c', 32)], 'k1');
        $secret = 'segredo-ok';
        $activeClient = new ApiClientCredentials(
            id: 1,
            clientId: 'active-client',
            name: 'Ativo',
            secretHash: password_hash($secret, PASSWORD_BCRYPT, ['cost' => 10]),
            scopes: ['foods.requests:write'],
            allowedSchools: null,
            serviceUserId: 10,
            serviceUsername: 'api-client-1',
            active: true,
            serviceUserActive: true,
        );
        $inactiveClient = new ApiClientCredentials(
            id: 2,
            clientId: 'inactive-client',
            name: 'Inativo',
            secretHash: password_hash($secret, PASSWORD_BCRYPT, ['cost' => 10]),
            scopes: ['foods.requests:write'],
            allowedSchools: null,
            serviceUserId: 11,
            serviceUsername: 'api-client-2',
            active: false,
            serviceUserActive: true,
        );

        $inactiveServiceUserClient = new ApiClientCredentials(
            id: 3,
            clientId: 'inactive-user-client',
            name: 'Usuario Servico Inativo',
            secretHash: password_hash($secret, PASSWORD_BCRYPT, ['cost' => 10]),
            scopes: ['foods.requests:write'],
            allowedSchools: null,
            serviceUserId: 12,
            serviceUsername: 'api-client-3',
            active: true,
            serviceUserActive: false,
        );

        $state = [
            'clients' => [
                'active-client' => $activeClient,
                'inactive-client' => $inactiveClient,
                'inactive-user-client' => $inactiveServiceUserClient,
            ],
            'touched' => [],
            'logs' => [],
        ];
        $service = $this->makeService($state, $ring, $clock, clientLimit: 2);

        $inactiveErr = $this->captureOAuthError(fn () => $service->handle(
            new IssueClientCredentialsTokenInput('Basic ' . base64_encode('inactive-client:' . $secret), 'client_credentials', null, '203.0.113.5', 'demo.tag.ong.br', 'DEMO'),
            $this->machineActor(),
        ));
        self::assertSame(401, $inactiveErr->statusCode);
        self::assertSame('invalid_client', $inactiveErr->oauthError);

        $inactiveUserErr = $this->captureOAuthError(fn () => $service->handle(
            new IssueClientCredentialsTokenInput('Basic ' . base64_encode('inactive-user-client:' . $secret), 'client_credentials', null, '203.0.113.4', 'demo.tag.ong.br', 'DEMO'),
            $this->machineActor(),
        ));
        self::assertSame(401, $inactiveUserErr->statusCode);
        self::assertSame('invalid_client', $inactiveUserErr->oauthError);

        $missingGrantErr = $this->captureOAuthError(fn () => $service->handle(
            new IssueClientCredentialsTokenInput('Basic ' . base64_encode('active-client:' . $secret), null, null, '203.0.113.6', 'demo.tag.ong.br', 'DEMO'),
            $this->machineActor(),
        ));
        self::assertSame(400, $missingGrantErr->statusCode);
        self::assertSame('invalid_request', $missingGrantErr->oauthError);

        $unsupportedGrantErr = $this->captureOAuthError(fn () => $service->handle(
            new IssueClientCredentialsTokenInput('Basic ' . base64_encode('active-client:' . $secret), 'password', null, '203.0.113.7', 'demo.tag.ong.br', 'DEMO'),
            $this->machineActor(),
        ));
        self::assertSame(400, $unsupportedGrantErr->statusCode);
        self::assertSame('unsupported_grant_type', $unsupportedGrantErr->oauthError);

        $invalidScopeErr = $this->captureOAuthError(fn () => $service->handle(
            new IssueClientCredentialsTokenInput('Basic ' . base64_encode('active-client:' . $secret), 'client_credentials', 'admin:all', '203.0.113.8', 'demo.tag.ong.br', 'DEMO'),
            $this->machineActor(),
        ));
        self::assertSame(400, $invalidScopeErr->statusCode);
        self::assertSame('invalid_scope', $invalidScopeErr->oauthError);

        // Limite configurado em 2 tentativas/min no mesmo IP + client_id → 3ª devolve 429.
        $service->handle(
            new IssueClientCredentialsTokenInput('Basic ' . base64_encode('active-client:' . $secret), 'client_credentials', null, '203.0.113.9', 'demo.tag.ong.br', 'DEMO'),
            $this->machineActor(),
        );
        $service->handle(
            new IssueClientCredentialsTokenInput('Basic ' . base64_encode('active-client:' . $secret), 'client_credentials', null, '203.0.113.9', 'demo.tag.ong.br', 'DEMO'),
            $this->machineActor(),
        );
        $rateLimited = $this->captureOAuthError(fn () => $service->handle(
            new IssueClientCredentialsTokenInput('Basic ' . base64_encode('active-client:' . $secret), 'client_credentials', null, '203.0.113.9', 'demo.tag.ong.br', 'DEMO'),
            $this->machineActor(),
        ));
        self::assertSame(429, $rateLimited->statusCode);
        self::assertSame('rate_limit_exceeded', $rateLimited->oauthError);
        self::assertSame('60', $rateLimited->headers['Retry-After'] ?? null);
    }

    /**
     * @param array{
     *     clients: array<string, ApiClientCredentials>,
     *     touched: array<int, string>,
     *     logs: list<array{clientId: string, serviceUserId: int, scopes: list<string>, jti: string, tenant: string}>
     * } $state
     */
    private function makeService(array &$state, KeyRing $ring, FixedClock $clock, int $clientLimit = 10): IssueClientCredentialsTokenService
    {
        $repo = new class ($state) implements ApiClientRepository {
            /**
             * @param array{
             *     clients: array<string, ApiClientCredentials>,
             *     touched: array<int, string>,
             *     logs: list<array{clientId: string, serviceUserId: int, scopes: list<string>, jti: string, tenant: string}>
             * } $state
             */
            public function __construct(private array &$state)
            {
            }

            public function createServiceUser(string $name, string $username, string $unusablePassword, DateTimeImmutable $now): int
            {
                return 0;
            }

            public function insertClient(string $clientId, string $name, string $secretHash, array $scopes, ?array $allowedSchools, int $serviceUserId, DateTimeImmutable $now): int
            {
                return 0;
            }

            public function findAll(): array
            {
                return [];
            }

            public function findByClientId(string $clientId): ?ApiClientSummary
            {
                return null;
            }

            public function findCredentialsByClientId(string $clientId): ?ApiClientCredentials
            {
                return $this->state['clients'][$clientId] ?? null;
            }

            public function touchLastUsedAt(int $id, DateTimeImmutable $usedAt): void
            {
                $this->state['touched'][$id] = $usedAt->format('c');
            }

            public function deactivateClientAndServiceUser(string $clientId, int $serviceUserId): void
            {
            }
        };

        $attempts = new class () implements AuthAttemptRepository {
            /** @var array<string, int> */
            private array $counts = [];

            public function incrementBucket(string $bucketHash, DateTimeImmutable $windowStart): int
            {
                $key = $bucketHash . '|' . $windowStart->format('Y-m-d H:i:s');
                $this->counts[$key] = ($this->counts[$key] ?? 0) + 1;

                return $this->counts[$key];
            }

            public function pruneOlderThan(DateTimeImmutable $cutoff): int
            {
                return 0;
            }
        };

        $auditLogger = new class ($state) implements AuthAuditLogger {
            /**
             * @param array{
             *     clients: array<string, ApiClientCredentials>,
             *     touched: array<int, string>,
             *     logs: list<array{clientId: string, serviceUserId: int, scopes: list<string>, jti: string, tenant: string}>
             * } $state
             */
            public function __construct(private array &$state)
            {
            }

            public function logTokenIssued(string $clientId, int $serviceUserId, array $scopes, string $jti, string $tenant): void
            {
                $this->state['logs'][] = [
                    'clientId' => $clientId,
                    'serviceUserId' => $serviceUserId,
                    'scopes' => $scopes,
                    'jti' => $jti,
                    'tenant' => $tenant,
                ];
            }
        };

        return new IssueClientCredentialsTokenService(
            clients: $repo,
            rateLimiter: new AuthRateLimiter($attempts, $clock, clientLimitPerMinute: $clientLimit),
            jwtIssuer: new JwtIssuer($ring, $clock),
            auditLogger: $auditLogger,
        );
    }

    private function captureOAuthError(callable $fn): OAuthErrorException
    {
        try {
            $fn();
            self::fail('Esperava OAuthErrorException.');
        } catch (OAuthErrorException $exception) {
            return $exception;
        }
    }

    private function machineActor(): UserContext
    {
        return new UserContext(0, true, null, null, [], []);
    }
}
