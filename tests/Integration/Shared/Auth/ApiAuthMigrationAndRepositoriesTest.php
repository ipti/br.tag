<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Shared\Auth;

use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\Shared\Auth\ApiClient\ApiClientManager;
use Tag\Shared\Auth\ApiClient\Infrastructure\PdoApiClientRepository;
use Tag\Shared\Auth\Jwt\KeyRing;
use Tag\Shared\Auth\RefreshToken\Infrastructure\PdoRefreshTokenRepository;
use Tag\Shared\Auth\RefreshToken\Infrastructure\PdoTransactionManager;
use Tag\Shared\Auth\RefreshToken\RefreshTokenService;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Tests\Unit\Shared\Auth\FixedClock;

use function dirname;
use function file_get_contents;
use function getenv;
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

final class ApiAuthMigrationAndRepositoriesTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @var list<int> */
    private array $createdUserIds = [];

    public static function setUpBeforeClass(): void
    {
        $host = self::envOrDefault('TEST_DB_HOST', 'mysql-test');
        $port = self::envOrDefault('TEST_DB_PORT', '3306');
        $name = self::envOrDefault('TEST_DB_NAME', 'test.tag.ong.br');
        $user = self::envOrDefault('TEST_DB_USER', 'root');
        $pass = self::envOrDefault('TEST_DB_PASSWORD', 'root');

        self::$pdo = new PDO(
            "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
            $user,
            $pass,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }

    protected function tearDown(): void
    {
        $pdo = self::pdo();
        foreach ($this->createdUserIds as $userId) {
            $pdo->prepare('DELETE FROM api_refresh_token WHERE user_fk = :id')->execute([':id' => $userId]);
            $pdo->prepare('DELETE FROM api_client WHERE service_user_fk = :id')->execute([':id' => $userId]);
            $pdo->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $userId]);
        }
        $this->createdUserIds = [];
    }

    public function testMigrationRunsTwiceIdempotentlyAndCreatesAllThreeTables(): void
    {
        $sqlPath = dirname(__DIR__, 4) . '/app/migrations/3.15.6/v3.15.6_api_auth_tables.sql';
        $sqlContent = file_get_contents($sqlPath);
        self::assertIsString($sqlContent);

        // Executa duas vezes usando exatamente o mesmo divisor do SqlMigrationCommand.
        $this->executeMigration($sqlContent);
        $this->executeMigration($sqlContent);

        $pdo = self::pdo();
        foreach (['api_client', 'api_refresh_token', 'api_auth_attempt'] as $table) {
            $stmt = $pdo->prepare('SHOW TABLES LIKE :t');
            $stmt->execute([':t' => $table]);
            self::assertSame($table, $stmt->fetchColumn(), 'Tabela esperada ausente: ' . $table);
        }
    }

    public function testPdoRefreshTokenRotationAndPersistedFamilyRevocationOnReuse(): void
    {
        $this->ensureMigrationApplied();
        $pdo = self::pdo();

        $passwordHash = password_hash('senha-teste-123', PASSWORD_BCRYPT, ['cost' => 10]);
        $userId = $this->insertUser('Usuario Refresh Teste', 'refresh_test_u1', $passwordHash, 1);

        $clock = new FixedClock('2026-12-01T10:00:00+00:00');
        $ring = new KeyRing(['k1' => str_repeat('a', 32)], 'k1');
        $service = new RefreshTokenService(
            new PdoRefreshTokenRepository($pdo),
            new PdoTransactionManager($pdo),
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

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM api_refresh_token WHERE family_id = :fid AND revoked_at IS NULL');
        $stmt->execute([':fid' => $first->record->familyId]);
        self::assertSame(0, (int) $stmt->fetchColumn(), 'Todos os tokens da família precisam estar revogados no banco.');

        // O segundo token também é rejeitado porque a revogação foi comitada.
        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionCode(401);
        $service->rotate($second->rawToken, 'TEST');
    }

    public function testApiClientManagerCreatesListsAndRevokesClientAndServiceUser(): void
    {
        $this->ensureMigrationApplied();
        $pdo = self::pdo();

        $clock = new FixedClock('2026-12-01T11:00:00+00:00');
        $manager = new ApiClientManager(
            new PdoApiClientRepository($pdo),
            new PdoTransactionManager($pdo),
            $clock,
        );

        $created = $manager->create('Integracao br-nham', ['foods.requests:write'], ['28000001']);
        $this->createdUserIds[] = $created->client->serviceUserId;

        self::assertSame(64, strlen($created->rawSecret));
        self::assertTrue(str_starts_with($created->client->serviceUsername, 'api-client-'));
        self::assertLessThanOrEqual(32, strlen($created->client->serviceUsername));

        // No banco fica apenas password_hash, nunca o segredo em claro.
        $clientRowStmt = $pdo->prepare('SELECT secret_hash, active FROM api_client WHERE client_id = :cid');
        $clientRowStmt->execute([':cid' => $created->client->clientId]);
        $clientRow = $clientRowStmt->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($clientRow);
        self::assertIsString($clientRow['secret_hash']);
        self::assertNotSame($created->rawSecret, $clientRow['secret_hash']);
        self::assertTrue(password_verify($created->rawSecret, $clientRow['secret_hash']));
        self::assertSame(1, self::asInt($clientRow['active'] ?? null));

        // Usuário de serviço tem senha inutilizável (nem bcrypt válido, nem MD5 de 32 hex) e nenhum papel/escola.
        $userRowStmt = $pdo->prepare('SELECT password, active FROM users WHERE id = :id');
        $userRowStmt->execute([':id' => $created->client->serviceUserId]);
        $userRow = $userRowStmt->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($userRow);
        self::assertIsString($userRow['password']);
        self::assertTrue(str_starts_with($userRow['password'], '!'));
        self::assertNotSame(1, preg_match('/^[a-fA-F0-9]{32}$/', $userRow['password']));
        self::assertSame(1, self::asInt($userRow['active'] ?? null));

        $rolesStmt = $pdo->prepare('SELECT COUNT(*) FROM auth_assignment WHERE userid = :uid');
        $rolesStmt->execute([':uid' => (string) $created->client->serviceUserId]);
        self::assertSame(0, (int) $rolesStmt->fetchColumn());

        $schoolsStmt = $pdo->prepare('SELECT COUNT(*) FROM users_school WHERE user_fk = :uid');
        $schoolsStmt->execute([':uid' => $created->client->serviceUserId]);
        self::assertSame(0, (int) $schoolsStmt->fetchColumn());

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

        $clientRowStmt->execute([':cid' => $created->client->clientId]);
        $afterClient = $clientRowStmt->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($afterClient);
        self::assertSame(0, self::asInt($afterClient['active'] ?? null));

        $userRowStmt->execute([':id' => $created->client->serviceUserId]);
        $afterUser = $userRowStmt->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($afterUser);
        self::assertSame(0, self::asInt($afterUser['active'] ?? null));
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
        $pdo = self::pdo();
        $statements = preg_split('/;(?=(?:[^\'"]*([\'"])[^\'"]*\1)*[^\'"]*$)/', $sqlContent);
        self::assertIsArray($statements);

        foreach ($statements as $statement) {
            $trimmed = trim($statement);
            if ($trimmed !== '') {
                $pdo->exec($trimmed);
            }
        }
    }

    private function insertUser(string $name, string $username, string $passwordHash, int $active): int
    {
        $pdo = self::pdo();
        $stmt = $pdo->prepare('INSERT INTO users (name, username, password, active) VALUES (:name, :username, :password, :active)');
        $stmt->execute([
            ':name' => $name,
            ':username' => $username,
            ':password' => $passwordHash,
            ':active' => $active,
        ]);

        $id = (int) $pdo->lastInsertId();
        $this->createdUserIds[] = $id;

        return $id;
    }

    private static function pdo(): PDO
    {
        if (self::$pdo === null) {
            throw new RuntimeException('Conexão PDO de teste não inicializada.');
        }

        return self::$pdo;
    }

    private static function asInt(mixed $value): int
    {
        self::assertTrue(is_int($value) || is_string($value));

        return (int) $value;
    }

    private static function envOrDefault(string $name, string $default): string
    {
        $value = getenv($name);

        return is_string($value) && $value !== '' ? $value : $default;
    }
}
