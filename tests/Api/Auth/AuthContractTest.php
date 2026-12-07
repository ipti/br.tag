<?php

declare(strict_types=1);

namespace Tag\Tests\Api\Auth;

use CDbConnection;
use GuzzleHttp\Client;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Token\Parser;
use Lcobucci\JWT\Token\Plain;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\ResponseValidator;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Tag\Shared\Auth\ApiClient\ApiClientManager;
use Tag\Shared\Auth\ApiClient\Infrastructure\Yii\YiiApiClientRepository;
use Tag\Shared\Auth\Jwt\JwtVerifier;
use Tag\Shared\Auth\SubjectKind;
use Tag\Shared\Auth\SystemUtcClock;
use Tag\Shared\Infrastructure\Yii\YiiTransactionManager;
use Tag\Tests\Api\ApiTestServer;
use Yii;

use function base64_encode;
use function dirname;
use function gmdate;
use function hash;
use function intdiv;
use function json_decode;
use function password_hash;
use function password_verify;
use function preg_match;
use function sprintf;
use function str_starts_with;
use function time;

use const JSON_THROW_ON_ERROR;
use const PASSWORD_BCRYPT;

/**
 * Testes de contrato HTTP de `POST /api/v1/auth/{login,refresh,logout,context}` contra `v1.yaml` (R4-API-01).
 */
final class AuthContractTest extends TestCase
{
    private const string SCHOOL_A = '28991201';

    private const string SCHOOL_B = '28991202';

    private const string SCHOOL_OTHER = '28991203';

    private const string LEGACY_MD5_ANTIGA = '62e7fe3ef11ff30de5be9c4081a393db';

    private static ?ResponseValidator $responseValidator = null;

    private static ?Client $http = null;

    private static int $ipSequence = 10;

    /** @var list<int> */
    private array $userIds = [];

    /** @var list<string> */
    private array $schoolIneps = [];

    /** @var list<string> */
    private array $insertedRoles = [];

    /** @var list<int> */
    private array $serviceUserIds = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$responseValidator = (new ValidatorBuilder())
            ->fromYamlFile(dirname(__DIR__, 3) . '/app/modules/api/openapi/v1.yaml')
            ->getResponseValidator();

        self::$http = new Client([
            'base_uri' => ApiTestServer::baseUrl(),
            'http_errors' => false,
            'allow_redirects' => false,
            'timeout' => 5.0,
        ]);
    }

    protected function tearDown(): void
    {
        $db = $this->db();
        foreach ($this->userIds as $userId) {
            $db->createCommand()->delete('api_refresh_token', 'user_fk = :id', [':id' => $userId]);
            $db->createCommand()->delete('users_school', 'user_fk = :id', [':id' => $userId]);
            $db->createCommand()->delete('auth_assignment', 'userid = :id', [':id' => (string) $userId]);
            $db->createCommand()->delete('users', 'id = :id', [':id' => $userId]);
        }
        foreach ($this->serviceUserIds as $userId) {
            $db->createCommand()->delete('api_client', 'service_user_fk = :id', [':id' => $userId]);
            $db->createCommand()->delete('users', 'id = :id', [':id' => $userId]);
        }
        foreach ($this->schoolIneps as $inep) {
            $db->createCommand()->delete('school_identification', 'inep_id = :inep', [':inep' => $inep]);
        }
        foreach ($this->insertedRoles as $role) {
            $db->createCommand()->delete('auth_item', 'name = :name', [':name' => $role]);
        }
        $db->createCommand()->delete('api_auth_attempt');
        $this->userIds = [];
        $this->serviceUserIds = [];
        $this->schoolIneps = [];
        $this->insertedRoles = [];

        parent::tearDown();
    }

    public function testFullSessionLifecycleLoginContextRefreshReuseDetectionAndLogout(): void
    {
        $this->ensureRole('instructor');
        $userId = $this->createUser('r4_api_prof', password_hash('senha-forte', PASSWORD_BCRYPT, ['cost' => 4]), true);
        $this->assignRole($userId, 'instructor');
        $this->linkSchool($userId, self::SCHOOL_A, 'Escola Auth A');
        $this->linkSchool($userId, self::SCHOOL_B, 'Escola Auth B');
        $ip = self::nextTestIp();
        $year = (int) gmdate('Y');

        // 1) Login
        $login = $this->post('/api/v1/auth/login', 'login', [
            'username' => 'r4_api_prof',
            'password' => 'senha-forte',
            'year' => $year,
        ], null, $ip);
        self::assertSame(200, $login->getStatusCode());
        self::assertSame('no-store', $login->getHeaderLine('Cache-Control'));
        self::assertSame('no-cache', $login->getHeaderLine('Pragma'));
        $session = self::decodeJson($login);
        self::assertSame('Bearer', $session['token_type'] ?? null);
        self::assertSame(900, $session['expires_in'] ?? null);
        self::assertSame('app:user', $session['scope'] ?? null);
        self::assertSame(['school' => self::SCHOOL_A, 'year' => $year], $session['context'] ?? null);
        self::assertIsString($session['access_token'] ?? null);
        self::assertIsString($session['refresh_token'] ?? null);
        self::assertSame(1, preg_match('/^[0-9a-f]{64}$/', $session['refresh_token']));

        $accessToken = $session['access_token'];
        $refreshToken = $session['refresh_token'];

        $claims = (new JwtVerifier(ApiTestServer::keyRing(), new SystemUtcClock()))
            ->verify($accessToken, ApiTestServer::issuerHost(), ApiTestServer::tenant());
        self::assertSame('user:' . $userId, $claims->subject);
        self::assertSame(SubjectKind::User, $claims->kind);
        self::assertSame(['app:user'], $claims->scopes);
        self::assertSame(self::SCHOOL_A, $claims->school);
        self::assertSame($year, $claims->year);
        self::assertNotNull($claims->sessionId);

        // O JWT não carrega senha, hash nem papéis; o refresh token é guardado só como SHA-256.
        $parsed = (new Parser(new JoseEncoder()))->parse($accessToken);
        self::assertInstanceOf(Plain::class, $parsed);
        foreach (['roles', 'role', 'password', 'hash', 'username', 'name'] as $forbidden) {
            self::assertFalse($parsed->claims()->has($forbidden), "O JWT não pode carregar `{$forbidden}`.");
        }
        $storedHashes = $this->db()
            ->createCommand('SELECT token_hash FROM api_refresh_token WHERE user_fk = :id')
            ->queryColumn([':id' => $userId]);
        self::assertSame([hash('sha256', $refreshToken)], $storedHashes);

        // 2) O token de pessoa autentica o `GET /ping`.
        $ping = $this->get('/api/v1/ping', '/ping', $accessToken);
        self::assertSame(200, $ping->getStatusCode());
        $pingBody = self::decodeJson($ping);
        self::assertSame('user:' . $userId, $pingBody['subject'] ?? null);
        self::assertSame('user', $pingBody['kind'] ?? null);
        self::assertSame(self::SCHOOL_A, $pingBody['school'] ?? null);

        // 3) Troca de contexto: escola B e outro ano; mesmo sid e a família de refresh acompanha.
        $switched = $this->post('/api/v1/auth/context', 'context', ['school' => self::SCHOOL_B, 'year' => $year - 1], $accessToken);
        self::assertSame(200, $switched->getStatusCode());
        $switchedBody = self::decodeJson($switched);
        self::assertSame(['school' => self::SCHOOL_B, 'year' => $year - 1], $switchedBody['context'] ?? null);
        self::assertArrayNotHasKey('refresh_token', $switchedBody);
        $switchedClaims = (new JwtVerifier(ApiTestServer::keyRing(), new SystemUtcClock()))
            ->verify((string) $switchedBody['access_token'], ApiTestServer::issuerHost(), ApiTestServer::tenant());
        self::assertSame(self::SCHOOL_B, $switchedClaims->school);
        self::assertSame($year - 1, $switchedClaims->year);
        self::assertSame($claims->sessionId, $switchedClaims->sessionId);

        // Escola fora das permitidas → 403; ano fora da faixa → 422 (por campo); corpo incompleto → 422.
        $forbidden = $this->post('/api/v1/auth/context', 'context', ['school' => self::SCHOOL_OTHER, 'year' => $year], $accessToken);
        self::assertSame(403, $forbidden->getStatusCode());
        self::assertStringContainsString('application/problem+json', $forbidden->getHeaderLine('Content-Type'));

        $badYear = $this->post('/api/v1/auth/context', 'context', ['school' => self::SCHOOL_A, 'year' => 2010], $accessToken);
        self::assertSame(422, $badYear->getStatusCode());
        self::assertArrayHasKey('year', self::decodeJson($badYear)['errors'] ?? []);

        $incomplete = $this->post('/api/v1/auth/context', 'context', [], $accessToken);
        self::assertSame(422, $incomplete->getStatusCode());
        self::assertArrayHasKey('school', self::decodeJson($incomplete)['errors'] ?? []);

        // 4) Refresh: rotaciona e devolve o contexto atualizado da família.
        $refreshed = $this->post('/api/v1/auth/refresh', 'refresh', ['refresh_token' => $refreshToken], null, $ip);
        self::assertSame(200, $refreshed->getStatusCode());
        $refreshedBody = self::decodeJson($refreshed);
        self::assertNotSame($refreshToken, $refreshedBody['refresh_token'] ?? null);
        self::assertSame(['school' => self::SCHOOL_B, 'year' => $year - 1], $refreshedBody['context'] ?? null);
        $newRefreshToken = (string) $refreshedBody['refresh_token'];
        $refreshedClaims = (new JwtVerifier(ApiTestServer::keyRing(), new SystemUtcClock()))
            ->verify((string) $refreshedBody['access_token'], ApiTestServer::issuerHost(), ApiTestServer::tenant());
        self::assertSame($claims->sessionId, $refreshedClaims->sessionId);

        // 5) Reuso do refresh já trocado → 401 e a família inteira é revogada (o token novo também deixa de valer).
        $reuse = $this->post('/api/v1/auth/refresh', 'refresh', ['refresh_token' => $refreshToken], null, $ip);
        self::assertSame(401, $reuse->getStatusCode());
        self::assertStringContainsString('application/problem+json', $reuse->getHeaderLine('Content-Type'));

        $afterReuse = $this->post('/api/v1/auth/refresh', 'refresh', ['refresh_token' => $newRefreshToken], null, $ip);
        self::assertSame(401, $afterReuse->getStatusCode());

        // 6) Novo login e logout idempotente (204) que mata o refresh da sessão.
        $second = self::decodeJson($this->post('/api/v1/auth/login', 'login', [
            'username' => 'r4_api_prof',
            'password' => 'senha-forte',
            'year' => $year,
        ], null, $ip));
        $logout = $this->post('/api/v1/auth/logout', 'logout', null, (string) $second['access_token']);
        self::assertSame(204, $logout->getStatusCode());
        self::assertSame('', (string) $logout->getBody());
        $logoutAgain = $this->post('/api/v1/auth/logout', 'logout', null, (string) $second['access_token']);
        self::assertSame(204, $logoutAgain->getStatusCode());

        $afterLogout = $this->post('/api/v1/auth/refresh', 'refresh', ['refresh_token' => $second['refresh_token']], null, $ip);
        self::assertSame(401, $afterLogout->getStatusCode());
    }

    public function testUnrestrictedRoleLogsInWithEveryActiveSchoolAndMayChangeToAnyOfThem(): void
    {
        $this->ensureRole('admin');
        $this->ensureSchool(self::SCHOOL_A, 'Escola Auth A');
        $this->ensureSchool(self::SCHOOL_OTHER, 'Escola Auth Outra');
        $userId = $this->createUser('r4_api_admin', password_hash('admin-pass', PASSWORD_BCRYPT, ['cost' => 4]), true);
        $this->assignRole($userId, 'admin');
        $year = (int) gmdate('Y');

        $login = self::decodeJson($this->post('/api/v1/auth/login', 'login', [
            'username' => 'r4_api_admin',
            'password' => 'admin-pass',
            'year' => $year,
        ], null, self::nextTestIp()));

        $firstActive = (string) $this->db()
            ->createCommand("SELECT inep_id FROM school_identification WHERE situation = '1' ORDER BY name ASC LIMIT 1")
            ->queryScalar();
        self::assertSame($firstActive, $login['context']['school'] ?? null);

        $switched = $this->post('/api/v1/auth/context', 'context', ['school' => self::SCHOOL_OTHER, 'year' => $year], (string) $login['access_token']);
        self::assertSame(200, $switched->getStatusCode());
    }

    public function testMd5PasswordIsUpgradedToBcryptOnLoginOnlyForActiveUsers(): void
    {
        $activeId = $this->createUser('r4_api_md5', self::LEGACY_MD5_ANTIGA, true);
        $inactiveId = $this->createUser('r4_api_md5_off', self::LEGACY_MD5_ANTIGA, false);
        $year = (int) gmdate('Y');

        $ok = $this->post('/api/v1/auth/login', 'login', ['username' => 'r4_api_md5', 'password' => 'antiga', 'year' => $year], null, self::nextTestIp());
        self::assertSame(200, $ok->getStatusCode());
        self::assertSame(['school' => null, 'year' => $year], self::decodeJson($ok)['context'] ?? null);

        $stored = (string) $this->db()->createCommand('SELECT password FROM users WHERE id = :id')->queryScalar([':id' => $activeId]);
        self::assertTrue(str_starts_with($stored, '$2y$'));
        self::assertTrue(password_verify('antiga', $stored));

        $off = $this->post('/api/v1/auth/login', 'login', ['username' => 'r4_api_md5_off', 'password' => 'antiga', 'year' => $year], null, self::nextTestIp());
        self::assertSame(401, $off->getStatusCode());
        self::assertSame(self::LEGACY_MD5_ANTIGA, (string) $this->db()->createCommand('SELECT password FROM users WHERE id = :id')->queryScalar([':id' => $inactiveId]));
    }

    public function testLoginFailuresAreIndistinguishableAndValidationErrorsAreReportedPerField(): void
    {
        $this->createUser('r4_api_certo', password_hash('certa', PASSWORD_BCRYPT, ['cost' => 4]), true);
        $this->createUser('r4_api_off', password_hash('certa', PASSWORD_BCRYPT, ['cost' => 4]), false);
        $year = (int) gmdate('Y');

        $wrongPassword = $this->post('/api/v1/auth/login', 'login', ['username' => 'r4_api_certo', 'password' => 'errada', 'year' => $year], null, self::nextTestIp());
        $unknownUser = $this->post('/api/v1/auth/login', 'login', ['username' => 'r4_api_nao_existe', 'password' => 'qualquer', 'year' => $year], null, self::nextTestIp());
        $inactiveUser = $this->post('/api/v1/auth/login', 'login', ['username' => 'r4_api_off', 'password' => 'certa', 'year' => $year], null, self::nextTestIp());

        foreach ([$wrongPassword, $unknownUser, $inactiveUser] as $response) {
            self::assertSame(401, $response->getStatusCode());
            self::assertStringContainsString('application/problem+json', $response->getHeaderLine('Content-Type'));
        }
        self::assertSame((string) $wrongPassword->getBody(), (string) $unknownUser->getBody());
        self::assertSame((string) $wrongPassword->getBody(), (string) $inactiveUser->getBody());

        $missing = $this->post('/api/v1/auth/login', 'login', [], null, self::nextTestIp());
        self::assertSame(422, $missing->getStatusCode());
        $errors = self::decodeJson($missing)['errors'] ?? [];
        self::assertArrayHasKey('username', $errors);
        self::assertArrayHasKey('password', $errors);
        self::assertArrayHasKey('year', $errors);

        $badYear = $this->post('/api/v1/auth/login', 'login', ['username' => 'r4_api_certo', 'password' => 'certa', 'year' => 1999], null, self::nextTestIp());
        self::assertSame(422, $badYear->getStatusCode());

        $stringYear = $this->post('/api/v1/auth/login', 'login', ['username' => 'r4_api_certo', 'password' => 'certa', 'year' => (string) $year], null, self::nextTestIp());
        self::assertSame(422, $stringYear->getStatusCode(), 'O ano precisa ser inteiro.');

        $wrongType = $this->send('POST', '/api/v1/auth/login', 'login', [
            'headers' => ['Content-Type' => 'text/plain', 'X-Forwarded-For' => self::nextTestIp()],
            'body' => '{"username":"x"}',
        ]);
        self::assertSame(415, $wrongType->getStatusCode());

        $badJson = $this->send('POST', '/api/v1/auth/login', 'login', [
            'headers' => ['Content-Type' => 'application/json', 'X-Forwarded-For' => self::nextTestIp()],
            'body' => '{invalido',
        ]);
        self::assertSame(400, $badJson->getStatusCode());

        $emptyRefresh = $this->post('/api/v1/auth/refresh', 'refresh', [], null, self::nextTestIp());
        self::assertSame(422, $emptyRefresh->getStatusCode());
        self::assertArrayHasKey('refresh_token', self::decodeJson($emptyRefresh)['errors'] ?? []);

        $invalidRefresh = $this->post('/api/v1/auth/refresh', 'refresh', ['refresh_token' => 'nao-e-um-token'], null, self::nextTestIp());
        self::assertSame(401, $invalidRefresh->getStatusCode());
    }

    public function testEleventhLoginAttemptForTheSameIpAndUsernameReturns429WithRetryAfter(): void
    {
        $ip = self::nextTestIp();
        $year = (int) gmdate('Y');
        $limited = null;
        $windowBefore = intdiv(time(), 60);
        $attemptsInWindow = 0;

        for ($i = 1; $i <= 24; $i++) {
            $nowWindow = intdiv(time(), 60);
            if ($nowWindow !== $windowBefore) {
                $windowBefore = $nowWindow;
                $attemptsInWindow = 0;
            }

            $response = $this->post('/api/v1/auth/login', 'login', ['username' => 'r4_api_rate', 'password' => 'x', 'year' => $year], null, $ip);
            ++$attemptsInWindow;
            if ($response->getStatusCode() === 429) {
                $limited = $response;
                break;
            }
            self::assertSame(401, $response->getStatusCode());
        }

        self::assertNotNull($limited, 'Deveria receber 429 ao exceder a janela de tentativas.');
        self::assertLessThanOrEqual(11, $attemptsInWindow);
        self::assertGreaterThanOrEqual(1, (int) $limited->getHeaderLine('Retry-After'));
        self::assertLessThanOrEqual(60, (int) $limited->getHeaderLine('Retry-After'));
        self::assertSame('no-store', $limited->getHeaderLine('Cache-Control'));
        self::assertStringContainsString('application/problem+json', $limited->getHeaderLine('Content-Type'));
    }

    public function testLogoutAndContextRequireAPersonTokenAndMethodsOtherThanPostAreRejected(): void
    {
        $year = (int) gmdate('Y');

        $noTokenLogout = $this->post('/api/v1/auth/logout', 'logout', null, null);
        self::assertSame(401, $noTokenLogout->getStatusCode());
        $noTokenContext = $this->post('/api/v1/auth/context', 'context', ['school' => self::SCHOOL_A, 'year' => $year], null);
        self::assertSame(401, $noTokenContext->getStatusCode());
        $invalidToken = $this->post('/api/v1/auth/logout', 'logout', null, 'token.invalido.assinatura');
        self::assertSame(401, $invalidToken->getStatusCode());

        // Token M2M não é sessão de pessoa: sem o escopo `app:user` → 403 em ambos.
        $m2m = $this->issueClientToken(['ping:read']);
        $m2mLogout = $this->post('/api/v1/auth/logout', 'logout', null, $m2m);
        self::assertSame(403, $m2mLogout->getStatusCode());
        $m2mContext = $this->post('/api/v1/auth/context', 'context', ['school' => self::SCHOOL_A, 'year' => $year], $m2m);
        self::assertSame(403, $m2mContext->getStatusCode());

        foreach (['login', 'refresh', 'logout', 'context'] as $action) {
            $response = self::http()->request('GET', '/api/v1/auth/' . $action);
            self::assertSame(405, $response->getStatusCode(), $action);
            self::assertSame('POST', $response->getHeaderLine('Allow'), $action);
            self::assertStringContainsString('application/problem+json', $response->getHeaderLine('Content-Type'), $action);
        }
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function post(string $path, string $action, ?array $body, ?string $accessToken, ?string $ip = null): ResponseInterface
    {
        $headers = ['X-Forwarded-For' => $ip ?? self::nextTestIp()];
        if ($accessToken !== null) {
            $headers['Authorization'] = 'Bearer ' . $accessToken;
        }

        $options = ['headers' => $headers];
        if ($body !== null) {
            $options['json'] = $body === [] ? new \stdClass() : $body;
        }

        return $this->send('POST', $path, $action, $options);
    }

    private function get(string $path, string $specPath, string $accessToken): ResponseInterface
    {
        $response = self::http()->request('GET', $path, ['headers' => ['Authorization' => 'Bearer ' . $accessToken]]);
        self::validator()->validate(new OperationAddress($specPath, 'get'), $response);
        $response->getBody()->rewind();

        return $response;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function send(string $method, string $path, string $action, array $options): ResponseInterface
    {
        $response = self::http()->request($method, $path, $options);
        self::assertSame('', $response->getHeaderLine('Set-Cookie'), 'Nenhuma rota da API pode emitir cookie de sessão.');

        self::validator()->validate(new OperationAddress('/auth/' . $action, 'post'), $response);
        $response->getBody()->rewind();

        return $response;
    }

    /**
     * @param list<string> $scopes
     */
    private function issueClientToken(array $scopes): string
    {
        $manager = new ApiClientManager(
            new YiiApiClientRepository($this->db()),
            new YiiTransactionManager($this->db()),
            new SystemUtcClock(),
        );
        $created = $manager->create('Contrato Auth M2M', $scopes, null);
        $this->serviceUserIds[] = $created->client->serviceUserId;

        $response = self::http()->request('POST', '/api/v1/oauth/token', [
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode($created->client->clientId . ':' . $created->rawSecret),
                'X-Forwarded-For' => self::nextTestIp(),
            ],
            'form_params' => ['grant_type' => 'client_credentials'],
        ]);
        self::assertSame(200, $response->getStatusCode());
        $payload = self::decodeJson($response);
        self::assertIsString($payload['access_token'] ?? null);

        return $payload['access_token'];
    }

    private function createUser(string $username, string $passwordHash, bool $active): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $db = $this->db();
        $db->createCommand()->insert('users', [
            'name' => 'Teste ' . $username,
            'username' => $username,
            'password' => $passwordHash,
            'active' => $active ? 1 : 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $userId = (int) $db->getLastInsertID();
        $this->userIds[] = $userId;

        return $userId;
    }

    private function linkSchool(int $userId, string $inep, string $name): void
    {
        $this->ensureSchool($inep, $name);
        $this->db()->createCommand()->insert('users_school', ['user_fk' => $userId, 'school_fk' => $inep]);
    }

    private function ensureRole(string $name): void
    {
        $db = $this->db();
        $exists = $db->createCommand('SELECT 1 FROM auth_item WHERE name = :name')->queryScalar([':name' => $name]);
        if ($exists === false) {
            $db->createCommand()->insert('auth_item', ['name' => $name, 'type' => 2]);
            $this->insertedRoles[] = $name;
        }
    }

    private function assignRole(int $userId, string $role): void
    {
        $this->db()->createCommand()->insert('auth_assignment', ['itemname' => $role, 'userid' => (string) $userId]);
    }

    private function ensureSchool(string $inep, string $name): void
    {
        $db = $this->db();
        $exists = $db->createCommand('SELECT 1 FROM school_identification WHERE inep_id = :inep')->queryScalar([':inep' => $inep]);
        if ($exists !== false) {
            return;
        }

        $district = $db->createCommand('SELECT id, edcenso_city_fk FROM edcenso_district LIMIT 1')->queryRow();
        self::assertIsArray($district, sprintf('Sem distrito no banco de teste para criar a escola %s.', $inep));
        $ufId = $db->createCommand('SELECT edcenso_uf_fk FROM edcenso_city WHERE id = :id')->queryScalar([':id' => $district['edcenso_city_fk']]);

        $db->createCommand()->insert('school_identification', [
            'inep_id' => $inep,
            'name' => $name,
            'cep' => '49000000',
            'address' => 'Rua API Auth, 10',
            'edcenso_uf_fk' => (int) $ufId,
            'edcenso_city_fk' => (int) $district['edcenso_city_fk'],
            'edcenso_district_fk' => (int) $district['id'],
            'administrative_dependence' => 3,
            'location' => 1,
            'situation' => '1',
        ]);
        $this->schoolIneps[] = $inep;
    }

    private function db(): CDbConnection
    {
        return Yii::app()->getDb();
    }

    /**
     * @return array<string, mixed>
     */
    private static function decodeJson(ResponseInterface $response): array
    {
        $decoded = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private static function nextTestIp(): string
    {
        return sprintf('198.51.100.%d', self::$ipSequence++);
    }

    private static function http(): Client
    {
        self::assertNotNull(self::$http);

        return self::$http;
    }

    private static function validator(): ResponseValidator
    {
        self::assertNotNull(self::$responseValidator);

        return self::$responseValidator;
    }
}
