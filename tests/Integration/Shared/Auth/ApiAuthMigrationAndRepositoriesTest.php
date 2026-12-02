<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Shared\Auth;

use CDbConnection;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\Shared\Auth\ApiClient\ApiClientManager;
use Tag\Shared\Auth\ApiClient\Infrastructure\Yii\YiiApiClientRepository;
use Tag\Shared\Auth\AuthStorageException;
use Tag\Shared\Auth\Jwt\KeyRing;
use Tag\Shared\Auth\RefreshToken\Infrastructure\Yii\YiiRefreshTokenRepository;
use Tag\Shared\Auth\RefreshToken\RefreshTokenService;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Infrastructure\Yii\YiiTransactionManager;
use Tag\Tests\Support\YiiTestBootstrapper;
use Tag\Tests\Unit\Shared\Auth\FixedClock;
use Yii;

use function dirname;
use function file_get_contents;
use function is_int;
use function is_string;
use function password_hash;
use function password_verify;
use function preg_match;
use function preg_split;
use function str_repeat;
use function str_starts_with;
use function strlen;
use function trim;

use const PASSWORD_BCRYPT;

/**
 * Testa a migration idempotente e os repositórios Yii (`CDbConnection` + `YiiTransactionManager`).
 *
 * Não estende `IntegrationTestCase` porque DDL (`CREATE TABLE`) faz commit implícito no MySQL e porque o teste
 * de reuso de refresh valida que a revogação da família é efetivamente comitada fora da exceção 401.
 */
final class ApiAuthMigrationAndRepositoriesTest extends TestCase
{
    /** @var list<int> */
    private array $createdUserIds = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        YiiTestBootstrapper::boot();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->db()->setActive(true);
    }

    protected function tearDown(): void
    {
        $open = $this->db()->getCurrentTransaction();
        if ($open !== null) {
            $open->rollback();
        }

        $db = $this->db();
        foreach ($this->createdUserIds as $userId) {
            $db->createCommand()->delete('api_refresh_token', 'user_fk = :id', [':id' => $userId]);
            $db->createCommand()->delete('api_client', 'service_user_fk = :id', [':id' => $userId]);
            $db->createCommand()->delete('users', 'id = :id', [':id' => $userId]);
        }
        $this->createdUserIds = [];

        parent::tearDown();
    }

    public function testMigrationRunsTwiceIdempotentlyAndCreatesAllThreeTables(): void
    {
        $sqlPath = dirname(__DIR__, 4) . '/app/migrations/3.15.6/v3.15.6_api_auth_tables.sql';
        $sqlContent = file_get_contents($sqlPath);
        self::assertIsString($sqlContent);

        // Executa duas vezes usando exatamente o mesmo divisor do SqlMigrationCommand.
        $this->executeMigration($sqlContent);
        $this->executeMigration($sqlContent);

        $db = $this->db();
        foreach (['api_client', 'api_refresh_token', 'api_auth_attempt'] as $table) {
            $found = $db->createCommand('SHOW TABLES LIKE :t')->queryScalar([':t' => $table]);
            self::assertSame($table, $found, 'Tabela esperada ausente: ' . $table);
        }
    }

    public function testYiiRefreshTokenRotationAndPersistedFamilyRevocationOnReuse(): void
    {
        $this->ensureMigrationApplied();
        $db = $this->db();

        $passwordHash = password_hash('senha-teste-123', PASSWORD_BCRYPT, ['cost' => 10]);
        $userId = $this->insertUser('Usuario Refresh Teste', 'refresh_test_u1', $passwordHash, 1);

        $clock = new FixedClock('2026-12-01T10:00:00+00:00');
        $ring = new KeyRing(['k1' => str_repeat('a', 32)], 'k1');
        // Construtor sem argumentos deve resolver `Yii::app()->getDb()` automaticamente (autowiring PHP-DI).
        $service = new RefreshTokenService(
            new YiiRefreshTokenRepository(),
            new YiiTransactionManager(),
            $ring,
            $clock,
        );

        $first = $service->issue($userId, $passwordHash, 'TEST', '28000001', 2026);
        $clock->advance('+5 days');
        $second = $service->rotate($first->rawToken, 'TEST');

        // Reuso do primeiro token deve revogar TODA a família e CONFIRMAR (commit) no MySQL!
        try {
            $service->rotate($first->rawToken, 'TEST');
            self::fail('Reuso deveria falhar com 401.');
        } catch (AccessDeniedException $e) {
            self::assertSame(401, $e->getCode());
        }

        $activeCount = (int) $db
            ->createCommand('SELECT COUNT(*) FROM api_refresh_token WHERE family_id = :fid AND revoked_at IS NULL')
            ->queryScalar([':fid' => $first->record->familyId]);
        self::assertSame(0, $activeCount, 'Todos os tokens da família precisam estar revogados no banco.');

        // O segundo token também é rejeitado porque a revogação foi comitada.
        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionCode(401);
        $service->rotate($second->rawToken, 'TEST');
    }

    public function testYiiRefreshTokenRotateRefusesRunningInsideOuterTransaction(): void
    {
        $this->ensureMigrationApplied();
        $db = $this->db();

        $passwordHash = password_hash('senha-outer-tx', PASSWORD_BCRYPT, ['cost' => 10]);
        $userId = $this->insertUser('Usuario Outer Tx', 'refresh_outer_tx', $passwordHash, 1);

        $clock = new FixedClock('2026-12-01T10:30:00+00:00');
        $ring = new KeyRing(['k1' => str_repeat('b', 32)], 'k1');
        $service = new RefreshTokenService(
            new YiiRefreshTokenRepository(),
            new YiiTransactionManager(),
            $ring,
            $clock,
        );

        $issued = $service->issue($userId, $passwordHash, 'TEST');
        $outer = $db->beginTransaction();

        try {
            $this->expectException(AuthStorageException::class);
            $service->rotate($issued->rawToken, 'TEST');
        } finally {
            if ($outer->getActive()) {
                $outer->rollback();
            }
        }
    }

    public function testApiClientManagerCreatesListsAndRevokesClientAndServiceUser(): void
    {
        $this->ensureMigrationApplied();
        $db = $this->db();

        $clock = new FixedClock('2026-12-01T11:00:00+00:00');
        $manager = new ApiClientManager(
            new YiiApiClientRepository(),
            new YiiTransactionManager(),
            $clock,
        );

        $created = $manager->create('Integracao br-nham', ['foods.requests:write'], ['28000001']);
        $this->createdUserIds[] = $created->client->serviceUserId;

        self::assertSame(64, strlen($created->rawSecret));
        self::assertTrue(str_starts_with($created->client->serviceUsername, 'api-client-'));
        self::assertLessThanOrEqual(32, strlen($created->client->serviceUsername));

        // No banco fica apenas password_hash, nunca o segredo em claro.
        $clientRow = $db
            ->createCommand('SELECT secret_hash, active FROM api_client WHERE client_id = :cid')
            ->queryRow(true, [':cid' => $created->client->clientId]);
        self::assertIsArray($clientRow);
        self::assertIsString($clientRow['secret_hash']);
        self::assertNotSame($created->rawSecret, $clientRow['secret_hash']);
        self::assertTrue(password_verify($created->rawSecret, $clientRow['secret_hash']));
        self::assertSame(1, self::asInt($clientRow['active'] ?? null));

        // Usuário de serviço tem senha inutilizável (nem bcrypt válido, nem MD5 de 32 hex) e nenhum papel/escola.
        $userRow = $db
            ->createCommand('SELECT password, active FROM users WHERE id = :id')
            ->queryRow(true, [':id' => $created->client->serviceUserId]);
        self::assertIsArray($userRow);
        self::assertIsString($userRow['password']);
        self::assertTrue(str_starts_with($userRow['password'], '!'));
        self::assertNotSame(1, preg_match('/^[a-fA-F0-9]{32}$/', $userRow['password']));
        self::assertSame(1, self::asInt($userRow['active'] ?? null));

        $rolesCount = (int) $db
            ->createCommand('SELECT COUNT(*) FROM auth_assignment WHERE userid = :uid')
            ->queryScalar([':uid' => (string) $created->client->serviceUserId]);
        self::assertSame(0, $rolesCount);

        $schoolsCount = (int) $db
            ->createCommand('SELECT COUNT(*) FROM users_school WHERE user_fk = :uid')
            ->queryScalar([':uid' => $created->client->serviceUserId]);
        self::assertSame(0, $schoolsCount);

        // Listagem encontra o cliente ativo.
        $listed = $manager->list();
        $found = null;
        foreach ($listed as $item) {
            if ($item->clientId === $created->client->clientId) {
                $found = $item;
                break;
            }
        }
        self::assertNotNull($found);
        self::assertTrue($found->active);
        self::assertSame(['foods.requests:write'], $found->scopes);
        self::assertSame(['28000001'], $found->allowedSchools);

        // Revogação desativa tanto api_client quanto users.
        $revoked = $manager->revoke($created->client->clientId);
        self::assertFalse($revoked->active);

        $afterClient = $db
            ->createCommand('SELECT active FROM api_client WHERE client_id = :cid')
            ->queryRow(true, [':cid' => $created->client->clientId]);
        self::assertIsArray($afterClient);
        self::assertSame(0, self::asInt($afterClient['active'] ?? null));

        $afterUser = $db
            ->createCommand('SELECT active FROM users WHERE id = :id')
            ->queryRow(true, [':id' => $created->client->serviceUserId]);
        self::assertIsArray($afterUser);
        self::assertSame(0, self::asInt($afterUser['active'] ?? null));
    }

    private function db(): CDbConnection
    {
        return Yii::app()->getDb();
    }

    private function ensureMigrationApplied(): void
    {
        $sqlPath = dirname(__DIR__, 4) . '/app/migrations/3.15.6/v3.15.6_api_auth_tables.sql';
        $sqlContent = file_get_contents($sqlPath);
        if (!is_string($sqlContent)) {
            throw new RuntimeException('Não foi possível ler a migration SQL.');
        }

        $this->executeMigration($sqlContent);
    }

    private function executeMigration(string $sqlContent): void
    {
        $db = $this->db();
        $statements = preg_split('/;(?=(?:[^\'"]*([\'"])[^\'"]*\1)*[^\'"]*$)/', $sqlContent);
        self::assertIsArray($statements);

        foreach ($statements as $statement) {
            $trimmed = trim($statement);
            if ($trimmed !== '') {
                $db->createCommand($trimmed)->execute();
            }
        }
    }

    private function insertUser(string $name, string $username, string $passwordHash, int $active): int
    {
        $db = $this->db();
        $db->createCommand()->insert('users', [
            'name' => $name,
            'username' => $username,
            'password' => $passwordHash,
            'active' => $active,
        ]);

        $id = (int) $db->getLastInsertID();
        $this->createdUserIds[] = $id;

        return $id;
    }

    private static function asInt(mixed $value): int
    {
        self::assertTrue(is_int($value) || is_string($value));

        return (int) $value;
    }
}
