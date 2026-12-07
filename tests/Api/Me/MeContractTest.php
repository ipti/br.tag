<?php

declare(strict_types=1);

namespace Tag\Tests\Api\Me;

use CDbConnection;
use GuzzleHttp\Client;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\ResponseValidator;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Tag\Shared\Auth\ApiClient\ApiClientManager;
use Tag\Shared\Auth\ApiClient\Infrastructure\Yii\YiiApiClientRepository;
use Tag\Shared\Auth\SystemUtcClock;
use Tag\Shared\Infrastructure\Yii\YiiTransactionManager;
use Tag\Tests\Api\ApiTestServer;
use Yii;

use function array_column;
use function base64_encode;
use function dirname;
use function gmdate;
use function is_array;
use function json_decode;
use function password_hash;
use function sprintf;

use const JSON_THROW_ON_ERROR;
use const PASSWORD_BCRYPT;

/**
 * Testes de contrato HTTP de `GET /api/v1/me` e `GET /api/v1/me/classrooms` contra `v1.yaml` (R4-API-02).
 */
final class MeContractTest extends TestCase
{
    private const string SCHOOL_A = '28992201';

    private const string SCHOOL_B = '28992202';

    private static ?ResponseValidator $responseValidator = null;

    private static ?Client $http = null;

    private static int $ipSequence = 20;

    /** @var list<int> */
    private array $userIds = [];

    /** @var list<int> */
    private array $instructorIds = [];

    /** @var list<int> */
    private array $classroomIds = [];

    /** @var list<string> */
    private array $schoolIneps = [];

    /** @var list<string> */
    private array $insertedRoles = [];

    /** @var list<int> */
    private array $serviceUserIds = [];

    private bool $createdClassroomStatus = false;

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
        foreach ($this->instructorIds as $instructorId) {
            $db->createCommand()->delete('instructor_teaching_data', 'instructor_fk = :id', [':id' => $instructorId]);
            $db->createCommand()->delete('instructor_identification', 'id = :id', [':id' => $instructorId]);
        }
        foreach ($this->classroomIds as $classroomId) {
            $db->createCommand()->delete('classroom', 'id = :id', [':id' => $classroomId]);
        }
        if ($this->createdClassroomStatus) {
            $db->createCommand()->delete('classroom_status', 'id = 2');
            $this->createdClassroomStatus = false;
        }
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

        $this->instructorIds = [];
        $this->classroomIds = [];
        $this->userIds = [];
        $this->serviceUserIds = [];
        $this->schoolIneps = [];
        $this->insertedRoles = [];

        parent::tearDown();
    }

    public function testGetMeAndClassroomsForInstructorWithDeduplicationAndForManager(): void
    {
        $db = $this->db();
        $year = (int) gmdate('Y');
        $stageId = (string) $db->createCommand('SELECT id FROM edcenso_stage_vs_modality LIMIT 1')->queryScalar();
        $nationId = (int) $db->createCommand('SELECT id FROM edcenso_nation LIMIT 1')->queryScalar();

        $this->ensureClassroomStatus();
        $this->ensureRole('instructor');
        $this->ensureRole('manager');
        $this->ensureSchool(self::SCHOOL_A, 'Escola Me A');
        $this->ensureSchool(self::SCHOOL_B, 'Escola Me B');

        $profUserId = $this->createUser('r4_me_prof', 'Professor Me', 'senha-prof');
        $this->assignRole($profUserId, 'instructor');
        $this->linkSchool($profUserId, self::SCHOOL_A);

        $managerUserId = $this->createUser('r4_me_gestor', 'Gestor Me', 'senha-gestor');
        $this->assignRole($managerUserId, 'manager');
        $this->linkSchool($managerUserId, self::SCHOOL_A);

        $instructorId = $this->createInstructor($profUserId, self::SCHOOL_A, 'Professor Me', $nationId);

        $c1 = $this->createClassroom(self::SCHOOL_A, $year, '1o Ano A', $stageId, 'M');
        $c2 = $this->createClassroom(self::SCHOOL_A, $year, '2o Ano A', $stageId, 'T');
        $otherSchool = $this->createClassroom(self::SCHOOL_B, $year, 'Outra Escola', $stageId, 'M');
        $otherYear = $this->createClassroom(self::SCHOOL_A, $year - 1, 'Outro Ano', $stageId, 'M');

        // Professor tem 2 vínculos de ensino na mesma turma `c1` (deve aparecer uma única vez) + outra escola/outro ano.
        $this->linkTeachingData($instructorId, $c1, self::SCHOOL_A, 1);
        $this->linkTeachingData($instructorId, $c1, self::SCHOOL_A, 2);
        $this->linkTeachingData($instructorId, $otherSchool, self::SCHOOL_B, 1);
        $this->linkTeachingData($instructorId, $otherYear, self::SCHOOL_A, 1);

        $profToken = $this->login('r4_me_prof', 'senha-prof', $year);
        $managerToken = $this->login('r4_me_gestor', 'senha-gestor', $year);

        // 1) GET /me para professor
        $me = $this->getAndValidate('/api/v1/me', '/me', $profToken);
        self::assertSame(200, $me->getStatusCode());
        $meBody = self::decodeJson($me);
        self::assertSame($profUserId, $meBody['id'] ?? null);
        self::assertSame('Professor Me', $meBody['name'] ?? null);
        self::assertSame('r4_me_prof', $meBody['username'] ?? null);
        self::assertSame(['instructor'], $meBody['roles'] ?? null);
        self::assertSame(['inep_id' => self::SCHOOL_A, 'name' => 'Escola Me A'], $meBody['school'] ?? null);
        self::assertSame($year, $meBody['year'] ?? null);
        self::assertSame([['inep_id' => self::SCHOOL_A, 'name' => 'Escola Me A']], $meBody['allowed_schools'] ?? null);
        self::assertArrayNotHasKey('password', $meBody);

        // 2) GET /me/classrooms para professor → só `c1`, sem duplicidade
        $profClassrooms = $this->getAndValidate('/api/v1/me/classrooms', '/me/classrooms', $profToken);
        self::assertSame(200, $profClassrooms->getStatusCode());
        $profItems = self::decodeJson($profClassrooms)['items'] ?? [];
        self::assertIsArray($profItems);
        self::assertSame([$c1], array_column($profItems, 'id'));
        self::assertSame('1o Ano A', $profItems[0]['name'] ?? null);
        self::assertSame(self::SCHOOL_A, $profItems[0]['school_inep_fk'] ?? null);
        self::assertSame($year, $profItems[0]['school_year'] ?? null);
        self::assertSame($stageId, $profItems[0]['edcenso_stage_vs_modality_fk'] ?? null);
        self::assertSame('M', $profItems[0]['turn'] ?? null);

        // 3) GET /me/classrooms para gestor → todas as turmas da escola A no ano (`c1` e `c2`)
        $managerClassrooms = $this->getAndValidate('/api/v1/me/classrooms', '/me/classrooms', $managerToken);
        self::assertSame(200, $managerClassrooms->getStatusCode());
        $managerItems = self::decodeJson($managerClassrooms)['items'] ?? [];
        self::assertIsArray($managerItems);
        self::assertSame([$c1, $c2], array_column($managerItems, 'id'));
    }

    public function testEnforcesAuthScopeAllowedSchoolRoleAndMethodNotAllowed(): void
    {
        $year = (int) gmdate('Y');
        $this->ensureClassroomStatus();
        $this->ensureRole('instructor');
        $this->ensureRole('guardian');
        $this->ensureSchool(self::SCHOOL_A, 'Escola Me A');

        // 1) Sem token e token inválido → 401
        foreach (['/api/v1/me' => '/me', '/api/v1/me/classrooms' => '/me/classrooms'] as $path => $specPath) {
            self::assertSame(401, $this->getAndValidate($path, $specPath, null)->getStatusCode());
            self::assertSame(401, $this->getAndValidate($path, $specPath, 'token.invalido.assinatura')->getStatusCode());
        }

        // 2) Token M2M → 403
        $m2mToken = $this->issueClientToken(['ping:read']);
        self::assertSame(403, $this->getAndValidate('/api/v1/me', '/me', $m2mToken)->getStatusCode());
        self::assertSame(403, $this->getAndValidate('/api/v1/me/classrooms', '/me/classrooms', $m2mToken)->getStatusCode());

        // 3) Escola removida do usuário após o login → 403 em ambos
        $userId = $this->createUser('r4_me_revogado', 'Revogado', 'senha');
        $this->assignRole($userId, 'instructor');
        $this->linkSchool($userId, self::SCHOOL_A);
        $token = $this->login('r4_me_revogado', 'senha', $year);

        $this->db()->createCommand()->delete('users_school', 'user_fk = :id', [':id' => $userId]);
        self::assertSame(403, $this->getAndValidate('/api/v1/me', '/me', $token)->getStatusCode());
        self::assertSame(403, $this->getAndValidate('/api/v1/me/classrooms', '/me/classrooms', $token)->getStatusCode());

        // 4) Perfil sem permissão para turmas (`guardian`) → 200 em `/me`, 403 em `/me/classrooms`
        $guardianId = $this->createUser('r4_me_guardian', 'Responsavel', 'senha');
        $this->assignRole($guardianId, 'guardian');
        $guardianToken = $this->login('r4_me_guardian', 'senha', $year);
        self::assertSame(200, $this->getAndValidate('/api/v1/me', '/me', $guardianToken)->getStatusCode());
        self::assertSame(403, $this->getAndValidate('/api/v1/me/classrooms', '/me/classrooms', $guardianToken)->getStatusCode());

        // 5) POST em /me e /me/classrooms → 405 com Allow: GET
        foreach (['/api/v1/me', '/api/v1/me/classrooms'] as $path) {
            $res = self::http()->request('POST', $path);
            self::assertSame(405, $res->getStatusCode(), $path);
            self::assertSame('GET', $res->getHeaderLine('Allow'), $path);
            self::assertStringContainsString('application/problem+json', $res->getHeaderLine('Content-Type'), $path);
        }
    }

    private function login(string $username, string $password, int $year): string
    {
        $response = self::http()->request('POST', '/api/v1/auth/login', [
            'headers' => ['X-Forwarded-For' => sprintf('198.51.100.%d', self::$ipSequence++)],
            'json' => ['username' => $username, 'password' => $password, 'year' => $year],
        ]);
        self::assertSame(200, $response->getStatusCode());
        $payload = self::decodeJson($response);
        self::assertIsString($payload['access_token'] ?? null);

        return $payload['access_token'];
    }

    private function getAndValidate(string $path, string $specPath, ?string $accessToken): ResponseInterface
    {
        $headers = [];
        if ($accessToken !== null) {
            $headers['Authorization'] = 'Bearer ' . $accessToken;
        }

        $response = self::http()->request('GET', $path, ['headers' => $headers]);
        self::assertSame('', $response->getHeaderLine('Set-Cookie'), 'Nenhuma rota da API pode emitir cookie de sessão.');

        self::validator()->validate(new OperationAddress($specPath, 'get'), $response);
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
        $created = $manager->create('Contrato Me M2M', $scopes, null);
        $this->serviceUserIds[] = $created->client->serviceUserId;

        $response = self::http()->request('POST', '/api/v1/oauth/token', [
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode($created->client->clientId . ':' . $created->rawSecret),
                'X-Forwarded-For' => sprintf('198.51.100.%d', self::$ipSequence++),
            ],
            'form_params' => ['grant_type' => 'client_credentials'],
        ]);
        self::assertSame(200, $response->getStatusCode());
        $payload = self::decodeJson($response);
        self::assertIsString($payload['access_token'] ?? null);

        return $payload['access_token'];
    }

    private function createUser(string $username, string $name, string $plainPassword): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $db = $this->db();
        $db->createCommand()->insert('users', [
            'name' => $name,
            'username' => $username,
            'password' => password_hash($plainPassword, PASSWORD_BCRYPT, ['cost' => 4]),
            'active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $userId = (int) $db->getLastInsertID();
        $this->userIds[] = $userId;

        return $userId;
    }

    private function createInstructor(int $userId, string $schoolInep, string $name, int $nationId): int
    {
        $db = $this->db();
        $db->createCommand()->insert('instructor_identification', [
            'school_inep_id_fk' => $schoolInep,
            'name' => $name,
            'birthday_date' => '01/01/1990',
            'sex' => 1,
            'color_race' => 1,
            'nationality' => 1,
            'edcenso_nation_fk' => $nationId,
            'deficiency' => 0,
            'users_fk' => $userId,
        ]);
        $id = (int) $db->getLastInsertID();
        $this->instructorIds[] = $id;

        return $id;
    }

    private function createClassroom(string $schoolInep, int $year, string $name, string $stageId, ?string $turn): int
    {
        $db = $this->db();
        $db->createCommand()->insert('classroom', [
            'school_inep_fk' => $schoolInep,
            'name' => $name,
            'initial_hour' => '07',
            'initial_minute' => '00',
            'final_hour' => '11',
            'final_minute' => '30',
            'week_days_sunday' => 0,
            'week_days_monday' => 1,
            'week_days_tuesday' => 1,
            'week_days_wednesday' => 1,
            'week_days_thursday' => 1,
            'week_days_friday' => 1,
            'week_days_saturday' => 0,
            'assistance_type' => 0,
            'edcenso_stage_vs_modality_fk' => $stageId,
            'school_year' => $year,
            'turn' => $turn,
        ]);
        $id = (int) $db->getLastInsertID();
        $this->classroomIds[] = $id;

        return $id;
    }

    private function linkTeachingData(int $instructorId, int $classroomId, string $schoolInep, int $role): void
    {
        $this->db()->createCommand()->insert('instructor_teaching_data', [
            'school_inep_id_fk' => $schoolInep,
            'instructor_fk' => $instructorId,
            'classroom_id_fk' => $classroomId,
            'role' => $role,
        ]);
    }

    private function linkSchool(int $userId, string $inep): void
    {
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

    private function ensureClassroomStatus(): void
    {
        $db = $this->db();
        $exists = $db->createCommand('SELECT 1 FROM classroom_status WHERE id = 2')->queryScalar();
        if ($exists === false) {
            $db->createCommand()->insert('classroom_status', ['id' => 2, 'name' => 'Ativa']);
            $this->createdClassroomStatus = true;
        }
    }

    private function ensureSchool(string $inep, string $name): void
    {
        $db = $this->db();
        $exists = $db->createCommand('SELECT 1 FROM school_identification WHERE inep_id = :inep')->queryScalar([':inep' => $inep]);
        if ($exists !== false) {
            return;
        }

        $district = $db->createCommand('SELECT id, edcenso_city_fk FROM edcenso_district LIMIT 1')->queryRow();
        self::assertIsArray($district);
        $ufId = $db->createCommand('SELECT edcenso_uf_fk FROM edcenso_city WHERE id = :id')->queryScalar([':id' => $district['edcenso_city_fk']]);

        $db->createCommand()->insert('school_identification', [
            'inep_id' => $inep,
            'name' => $name,
            'cep' => '49000000',
            'address' => 'Rua Me Teste, 10',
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
