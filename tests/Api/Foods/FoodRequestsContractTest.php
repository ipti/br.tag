<?php

declare(strict_types=1);

namespace Tag\Tests\Api\Foods;

use CDbConnection;
use GuzzleHttp\Client;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\ResponseValidator;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Tag\Shared\Auth\ApiClient\ApiClientManager;
use Tag\Shared\Auth\ApiClient\Infrastructure\Yii\YiiApiClientRepository;
use Tag\Shared\Auth\SystemUtcClock;
use Tag\Shared\Infrastructure\Yii\YiiTransactionManager;
use Tag\Tests\Api\ApiTestServer;
use Tag\Tests\Integration\Foods\GoldenMaster\FoodsStateReader;
use Tag\Tests\Support\Builders\FoodsGoldenMasterDataset;
use Tag\Tests\Support\Builders\FoodsGoldenMasterDatasetBuilder;
use Yii;

use function base64_encode;
use function dirname;
use function getenv;
use function is_array;
use function json_decode;
use function sprintf;

use const JSON_THROW_ON_ERROR;

/**
 * Testes de contrato HTTP de `POST /api/v1/food-requests/{id}/accepted-items` e `/received-items`
 * contra `app/modules/api/openapi/v1.yaml` (R3-API-05).
 */
final class FoodRequestsContractTest extends TestCase
{
    private const string SCHOOL_A = '28990001';

    private const string SCHOOL_B = '28990002';

    private static ?ResponseValidator $responseValidator = null;

    private static ?Client $http = null;

    private static ?PDO $pdo = null;

    private static int $ipSequence = 100;

    private FoodsGoldenMasterDatasetBuilder $builder;

    private FoodsGoldenMasterDataset $dataset;

    /** @var list<int> */
    private array $createdServiceUserIds = [];

    /** @var list<string> */
    private array $createdSchoolIneps = [];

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

        self::$pdo = self::connectTestPdo();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->builder = new FoodsGoldenMasterDatasetBuilder(self::pdo());
        $this->cleanupSchoolLinks();
        $this->dataset = $this->builder->seed();
    }

    protected function tearDown(): void
    {
        $db = $this->db();
        $this->cleanupSchoolLinks();
        $this->builder->cleanup();

        foreach ($this->createdSchoolIneps as $inep) {
            $db->createCommand()->delete('school_identification', 'inep_id = :inep', [':inep' => $inep]);
        }
        $this->createdSchoolIneps = [];

        foreach ($this->createdServiceUserIds as $userId) {
            $db->createCommand()->delete('api_client', 'service_user_fk = :id', [':id' => $userId]);
            $db->createCommand()->delete('users', 'id = :id', [':id' => $userId]);
        }
        $this->createdServiceUserIds = [];
        $db->createCommand()->delete('api_auth_attempt');

        parent::tearDown();
    }

    public function testAcceptAndReceiveHappyPathIncludingIdempotencyAndCompletion(): void
    {
        $token = $this->issueToken(['foods.requests:write'], null);
        $acceptedOp = new OperationAddress('/food-requests/{id}/accepted-items', 'post');
        $receivedOp = new OperationAddress('/food-requests/{id}/received-items', 'post');
        $refId = $this->dataset->requestReferenceId;

        // 1) Aceite do alimento A → 201 com requestId, status e itemId positivo.
        $accepted = $this->sendAndValidate('POST', "/api/v1/food-requests/{$refId}/accepted-items", $acceptedOp, [
            'headers' => ['Authorization' => 'Bearer ' . $token],
            'json' => [
                'foodId' => FoodsGoldenMasterDataset::FOOD_A_ID,
                'farmerCpf' => $this->dataset->farmer1Cpf,
                'amount' => FoodsGoldenMasterDataset::ITEM_A_AMOUNT,
                'measurementUnit' => 'kg',
            ],
        ]);
        self::assertSame(201, $accepted->getStatusCode());
        $acceptedBody = self::decodeJson($accepted);
        self::assertSame($refId, $acceptedBody['requestId'] ?? null);
        self::assertSame('Aceita por agricultor', $acceptedBody['status'] ?? null);
        self::assertIsInt($acceptedBody['itemId'] ?? null);
        self::assertGreaterThan(0, $acceptedBody['itemId']);

        // Reenvio idempotente devolve 201 com o mesmo itemId e não duplica linha.
        $acceptedRetry = $this->sendAndValidate('POST', "/api/v1/food-requests/{$refId}/accepted-items", $acceptedOp, [
            'headers' => ['Authorization' => 'Bearer ' . $token],
            'json' => [
                'foodId' => FoodsGoldenMasterDataset::FOOD_A_ID,
                'farmerCpf' => $this->dataset->farmer1Cpf,
                'amount' => FoodsGoldenMasterDataset::ITEM_A_AMOUNT,
                'measurementUnit' => 'Kg',
            ],
        ]);
        self::assertSame(201, $acceptedRetry->getStatusCode());
        self::assertSame($acceptedBody['itemId'], self::decodeJson($acceptedRetry)['itemId'] ?? null);

        $acceptedCount = (int) $this->db()
            ->createCommand('SELECT COUNT(*) FROM food_request_item_accepted WHERE food_request_fk = :id')
            ->queryScalar([':id' => FoodsGoldenMasterDataset::REQUEST_ID]);
        self::assertSame(1, $acceptedCount);

        // 2) Recebimento parcial (somente item A) → 201 com completed=false.
        $partial = $this->sendAndValidate('POST', "/api/v1/food-requests/{$refId}/received-items", $receivedOp, [
            'headers' => ['Authorization' => 'Bearer ' . $token],
            'json' => [
                'foodId' => FoodsGoldenMasterDataset::FOOD_A_ID,
                'farmerCpf' => $this->dataset->farmer1Cpf,
                'amount' => FoodsGoldenMasterDataset::ITEM_A_AMOUNT,
                'measurementUnit' => FoodsGoldenMasterDataset::ITEM_A_UNIT,
            ],
        ]);
        self::assertSame(201, $partial->getStatusCode());
        $partialBody = self::decodeJson($partial);
        self::assertSame($refId, $partialBody['requestId'] ?? null);
        self::assertSame('Aceita por agricultor', $partialBody['status'] ?? null);
        self::assertFalse($partialBody['completed'] ?? null);
        self::assertIsInt($partialBody['itemId'] ?? null);
        self::assertGreaterThan(0, $partialBody['itemId']);

        // 3) Recebimento final (item B) → 201 com completed=true e status='Finalizada'.
        $final = $this->sendAndValidate('POST', "/api/v1/food-requests/{$refId}/received-items", $receivedOp, [
            'headers' => ['Authorization' => 'Bearer ' . $token],
            'json' => [
                'foodId' => FoodsGoldenMasterDataset::FOOD_B_ID,
                'farmerCpf' => $this->dataset->farmer2Cpf,
                'amount' => FoodsGoldenMasterDataset::ITEM_B_AMOUNT,
                'measurementUnit' => FoodsGoldenMasterDataset::ITEM_B_UNIT,
            ],
        ]);
        self::assertSame(201, $final->getStatusCode());
        $finalBody = self::decodeJson($final);
        self::assertSame($refId, $finalBody['requestId'] ?? null);
        self::assertSame('Finalizada', $finalBody['status'] ?? null);
        self::assertTrue($finalBody['completed'] ?? null);
        self::assertIsInt($finalBody['itemId'] ?? null);
        self::assertGreaterThan(0, $finalBody['itemId']);

        // 4) Estado persistido no banco (food_request, food_request_item_accepted, food_request_item_received)
        $state = (new FoodsStateReader(self::pdo(), $this->dataset))->read();
        self::assertSame('Finalizada', $state['food_request'][0]['status'] ?? null);
        self::assertCount(1, $state['food_request_item_accepted']);
        self::assertSame('food.A', $state['food_request_item_accepted'][0]['food'] ?? null);
        self::assertSame('farmer.1', $state['food_request_item_accepted'][0]['farmer'] ?? null);
        self::assertSame((float) FoodsGoldenMasterDataset::ITEM_A_AMOUNT, $state['food_request_item_accepted'][0]['amount'] ?? null);
        self::assertSame('Kg', $state['food_request_item_accepted'][0]['measurementUnit'] ?? null);
        self::assertCount(2, $state['food_request_item_received']);
        self::assertSame('food.A', $state['food_request_item_received'][0]['food'] ?? null);
        self::assertSame('farmer.1', $state['food_request_item_received'][0]['farmer'] ?? null);
        self::assertSame((float) FoodsGoldenMasterDataset::ITEM_A_AMOUNT, $state['food_request_item_received'][0]['amount'] ?? null);
        self::assertSame(FoodsGoldenMasterDataset::ITEM_A_UNIT, $state['food_request_item_received'][0]['measurementUnit'] ?? null);
        self::assertSame('food.B', $state['food_request_item_received'][1]['food'] ?? null);
        self::assertSame('farmer.2', $state['food_request_item_received'][1]['farmer'] ?? null);
        self::assertSame((float) FoodsGoldenMasterDataset::ITEM_B_AMOUNT, $state['food_request_item_received'][1]['amount'] ?? null);
        self::assertSame(FoodsGoldenMasterDataset::ITEM_B_UNIT, $state['food_request_item_received'][1]['measurementUnit'] ?? null);
    }

    public function testEnforcesAuthScopeAndAllowedSchoolsRestrictions(): void
    {
        $acceptedOp = new OperationAddress('/food-requests/{id}/accepted-items', 'post');
        $receivedOp = new OperationAddress('/food-requests/{id}/received-items', 'post');
        $refId = $this->dataset->requestReferenceId;
        $validPayload = [
            'foodId' => FoodsGoldenMasterDataset::FOOD_A_ID,
            'farmerCpf' => $this->dataset->farmer1Cpf,
            'amount' => 5,
            'measurementUnit' => 'Kg',
        ];

        // 1) Sem token → 401 application/problem+json
        $noToken = $this->sendAndValidate('POST', "/api/v1/food-requests/{$refId}/accepted-items", $acceptedOp, [
            'json' => $validPayload,
        ]);
        self::assertSame(401, $noToken->getStatusCode());
        self::assertStringContainsString('application/problem+json', $noToken->getHeaderLine('Content-Type'));

        // 1b) Token Bearer inválido/malformado → 401 application/problem+json
        $invalidToken = $this->sendAndValidate('POST', "/api/v1/food-requests/{$refId}/received-items", $receivedOp, [
            'headers' => ['Authorization' => 'Bearer token.invalido.assinatura'],
            'json' => $validPayload,
        ]);
        self::assertSame(401, $invalidToken->getStatusCode());
        self::assertStringContainsString('application/problem+json', $invalidToken->getHeaderLine('Content-Type'));

        // 2) Escopo errado (`ping:read` em vez de `foods.requests:write`) → 403 em ambos os endpoints
        $wrongScopeToken = $this->issueToken(['ping:read'], null);
        $wrongScope = $this->sendAndValidate('POST', "/api/v1/food-requests/{$refId}/accepted-items", $acceptedOp, [
            'headers' => ['Authorization' => 'Bearer ' . $wrongScopeToken],
            'json' => $validPayload,
        ]);
        self::assertSame(403, $wrongScope->getStatusCode());
        self::assertStringContainsString('application/problem+json', $wrongScope->getHeaderLine('Content-Type'));

        $wrongScopeReceived = $this->sendAndValidate('POST', "/api/v1/food-requests/{$refId}/received-items", $receivedOp, [
            'headers' => ['Authorization' => 'Bearer ' . $wrongScopeToken],
            'json' => $validPayload,
        ]);
        self::assertSame(403, $wrongScopeReceived->getStatusCode());

        // 3) Cliente restrito à SCHOOL_A tentando acessar solicitação sem escolas vinculadas → 403 (fail-closed)
        $restrictedToken = $this->issueToken(['foods.requests:write'], [self::SCHOOL_A]);
        $unlinkedRequest = $this->sendAndValidate('POST', "/api/v1/food-requests/{$refId}/accepted-items", $acceptedOp, [
            'headers' => ['Authorization' => 'Bearer ' . $restrictedToken],
            'json' => $validPayload,
        ]);
        self::assertSame(403, $unlinkedRequest->getStatusCode());

        // 4) Solicitação vinculada a SCHOOL_A + SCHOOL_B: cliente restrito apenas a SCHOOL_A → 403
        $this->ensureSchool(self::SCHOOL_A, 'Escola Teste A');
        $this->ensureSchool(self::SCHOOL_B, 'Escola Teste B');
        $this->linkRequestSchool(FoodsGoldenMasterDataset::REQUEST_ID, self::SCHOOL_A);
        $this->linkRequestSchool(FoodsGoldenMasterDataset::REQUEST_ID, self::SCHOOL_B);

        $partialSchoolDenied = $this->sendAndValidate('POST', "/api/v1/food-requests/{$refId}/accepted-items", $acceptedOp, [
            'headers' => ['Authorization' => 'Bearer ' . $restrictedToken],
            'json' => $validPayload,
        ]);
        self::assertSame(403, $partialSchoolDenied->getStatusCode());

        // 5) Cliente autorizado para SCHOOL_A e SCHOOL_B → 201
        $bothSchoolsToken = $this->issueToken(['foods.requests:write'], [self::SCHOOL_A, self::SCHOOL_B]);
        $allowed = $this->sendAndValidate('POST', "/api/v1/food-requests/{$refId}/accepted-items", $acceptedOp, [
            'headers' => ['Authorization' => 'Bearer ' . $bothSchoolsToken],
            'json' => $validPayload,
        ]);
        self::assertSame(201, $allowed->getStatusCode());
    }

    public function testReturns404ForUnknownRequest400ForInvalidJson415ForWrongMediaTypeAnd422ForInvalidFields(): void
    {
        $token = $this->issueToken(['foods.requests:write'], null);
        $acceptedOp = new OperationAddress('/food-requests/{id}/accepted-items', 'post');
        $receivedOp = new OperationAddress('/food-requests/{id}/received-items', 'post');
        $refId = $this->dataset->requestReferenceId;
        $unknownRefId = $this->dataset->unknownReferenceId;

        // 404 solicitação inexistente
        $notFound = $this->sendAndValidate('POST', "/api/v1/food-requests/{$unknownRefId}/accepted-items", $acceptedOp, [
            'headers' => ['Authorization' => 'Bearer ' . $token],
            'json' => [
                'foodId' => FoodsGoldenMasterDataset::FOOD_A_ID,
                'farmerCpf' => $this->dataset->farmer1Cpf,
                'amount' => 1,
                'measurementUnit' => 'Kg',
            ],
        ]);
        self::assertSame(404, $notFound->getStatusCode());

        // 415 Content-Type diferente de application/json
        $wrongType = $this->sendAndValidate('POST', "/api/v1/food-requests/{$refId}/accepted-items", $acceptedOp, [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'text/plain',
            ],
            'body' => '{"foodId":1}',
        ]);
        self::assertSame(415, $wrongType->getStatusCode());

        // 400 JSON inválido
        $badJson = $this->sendAndValidate('POST', "/api/v1/food-requests/{$refId}/accepted-items", $acceptedOp, [
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'Content-Type' => 'application/json',
            ],
            'body' => '{invalido',
        ]);
        self::assertSame(400, $badJson->getStatusCode());

        // 422 amount <= 0 e measurementUnit inválida
        $invalidFields = $this->sendAndValidate('POST', "/api/v1/food-requests/{$refId}/accepted-items", $acceptedOp, [
            'headers' => ['Authorization' => 'Bearer ' . $token],
            'json' => [
                'foodId' => FoodsGoldenMasterDataset::FOOD_A_ID,
                'farmerCpf' => $this->dataset->farmer1Cpf,
                'amount' => 0,
                'measurementUnit' => 'tonelada',
            ],
        ]);
        self::assertSame(422, $invalidFields->getStatusCode());
        $invalidBody = self::decodeJson($invalidFields);
        self::assertIsArray($invalidBody['errors'] ?? null);
        self::assertArrayHasKey('amount', $invalidBody['errors']);
        self::assertArrayHasKey('measurementUnit', $invalidBody['errors']);

        // 422 CPF de agricultor inexistente (recebido)
        $unknownFarmer = $this->sendAndValidate('POST', "/api/v1/food-requests/{$refId}/received-items", $receivedOp, [
            'headers' => ['Authorization' => 'Bearer ' . $token],
            'json' => [
                'foodId' => FoodsGoldenMasterDataset::FOOD_A_ID,
                'farmerCpf' => $this->dataset->unknownCpf,
                'amount' => 2,
                'measurementUnit' => 'Kg',
            ],
        ]);
        self::assertSame(422, $unknownFarmer->getStatusCode());
        $unknownFarmerBody = self::decodeJson($unknownFarmer);
        self::assertIsArray($unknownFarmerBody['errors'] ?? null);
        self::assertArrayHasKey('farmerCpf', $unknownFarmerBody['errors']);

        // 422 alimento inexistente e CPF em branco
        $unknownFood = $this->sendAndValidate('POST', "/api/v1/food-requests/{$refId}/accepted-items", $acceptedOp, [
            'headers' => ['Authorization' => 'Bearer ' . $token],
            'json' => [
                'foodId' => 999999,
                'farmerCpf' => $this->dataset->farmer1Cpf,
                'amount' => 2,
                'measurementUnit' => 'Kg',
            ],
        ]);
        self::assertSame(422, $unknownFood->getStatusCode());
        $unknownFoodBody = self::decodeJson($unknownFood);
        self::assertIsArray($unknownFoodBody['errors'] ?? null);
        self::assertArrayHasKey('foodId', $unknownFoodBody['errors']);

        $blankCpf = $this->sendAndValidate('POST', "/api/v1/food-requests/{$refId}/received-items", $receivedOp, [
            'headers' => ['Authorization' => 'Bearer ' . $token],
            'json' => [
                'foodId' => FoodsGoldenMasterDataset::FOOD_A_ID,
                'farmerCpf' => '   ',
                'amount' => 2,
                'measurementUnit' => 'Kg',
            ],
        ]);
        self::assertSame(422, $blankCpf->getStatusCode());
        $blankCpfBody = self::decodeJson($blankCpf);
        self::assertIsArray($blankCpfBody['errors'] ?? null);
        self::assertArrayHasKey('farmerCpf', $blankCpfBody['errors']);
    }

    /**
     * @param list<string>      $scopes
     * @param list<string>|null $allowedSchools
     */
    private function issueToken(array $scopes, ?array $allowedSchools): string
    {
        $manager = new ApiClientManager(
            new YiiApiClientRepository($this->db()),
            new YiiTransactionManager($this->db()),
            new SystemUtcClock(),
        );
        $created = $manager->create('Contrato Foods', $scopes, $allowedSchools);
        $this->createdServiceUserIds[] = $created->client->serviceUserId;

        $ip = sprintf('203.0.113.%d', self::$ipSequence++);
        $response = self::http()->request('POST', '/api/v1/oauth/token', [
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode($created->client->clientId . ':' . $created->rawSecret),
                'X-Forwarded-For' => $ip,
            ],
            'form_params' => ['grant_type' => 'client_credentials'],
        ]);
        self::assertSame(200, $response->getStatusCode());
        $payload = self::decodeJson($response);
        self::assertIsString($payload['access_token'] ?? null);

        return $payload['access_token'];
    }

    /**
     * @param array<string, mixed> $options
     */
    private function sendAndValidate(
        string $method,
        string $path,
        OperationAddress $operation,
        array $options = [],
    ): ResponseInterface {
        $response = self::http()->request($method, $path, $options);
        self::assertSame('', $response->getHeaderLine('Set-Cookie'), 'Endpoints da API nunca devem emitir PHPSESSID.');

        self::validator()->validate($operation, $response);
        $response->getBody()->rewind();

        return $response;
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
            'address' => 'Rua API Foods, 10',
            'edcenso_uf_fk' => (int) $ufId,
            'edcenso_city_fk' => (int) $district['edcenso_city_fk'],
            'edcenso_district_fk' => (int) $district['id'],
            'administrative_dependence' => 3,
            'location' => 1,
        ]);
        $this->createdSchoolIneps[] = $inep;
    }

    private function linkRequestSchool(int $requestId, string $schoolInep): void
    {
        $this->db()->createCommand()->insert('food_request_vs_school_identification', [
            'food_request_fk' => $requestId,
            'school_fk' => $schoolInep,
        ]);
    }

    private function cleanupSchoolLinks(): void
    {
        $this->db()->createCommand()->delete(
            'food_request_vs_school_identification',
            'food_request_fk = :id',
            [':id' => FoodsGoldenMasterDataset::REQUEST_ID],
        );
    }

    private function db(): CDbConnection
    {
        return Yii::app()->getDb();
    }

    private static function connectTestPdo(): PDO
    {
        $password = getenv('TEST_DB_PASSWORD');
        $host = getenv('TEST_DB_HOST') ?: 'mysql-test';
        $port = getenv('TEST_DB_PORT') ?: '3306';
        $name = getenv('TEST_DB_NAME') ?: 'test.tag.ong.br';
        $user = getenv('TEST_DB_USER') ?: 'root';

        return new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name),
            $user,
            $password === false ? 'root' : $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ],
        );
    }

    private static function pdo(): PDO
    {
        self::assertNotNull(self::$pdo);

        return self::$pdo;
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
