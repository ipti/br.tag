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
use Tag\Shared\Auth\ApiClient\ApiClientManager;
use Tag\Shared\Auth\ApiClient\Infrastructure\Yii\YiiApiClientRepository;
use Tag\Shared\Auth\SystemUtcClock;
use Tag\Shared\Infrastructure\Yii\YiiTransactionManager;
use Tag\Tests\Api\ApiTestServer;
use Tag\Tests\Integration\Foods\GoldenMaster\FoodsHttpServer;
use Tag\Tests\Integration\Foods\GoldenMaster\FoodsStateReader;
use Tag\Tests\Support\Builders\FoodsGoldenMasterDataset;
use Tag\Tests\Support\Builders\FoodsGoldenMasterDatasetBuilder;
use Yii;

use function base64_encode;
use function dirname;
use function is_array;
use function json_decode;

use const JSON_THROW_ON_ERROR;

/**
 * Teste de paridade entre os endpoints legados (`FoodrequestController::actionUpdateAcceptedFoods` e
 * `actionUpdateReceivedFoods`) e a API v1 (`POST /api/v1/food-requests/{id}/accepted-items` e `/received-items`).
 *
 * Executa o mesmo fluxo completo sobre o dataset do golden master (R3-FOODS-01) e comprova que as tabelas
 * `food_request`, `food_request_item_accepted` e `food_request_item_received` terminam idênticas (com timestamps mascarados).
 */
final class FoodRequestsParityTest extends TestCase
{
    private static ?FoodsHttpServer $legacyServer = null;

    private static string $legacyToken = '';

    private static ?Client $apiHttp = null;

    private static ?ResponseValidator $validator = null;

    private static ?PDO $pdo = null;

    /** @var list<int> */
    private array $createdServiceUserIds = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$pdo = FoodsHttpServer::connectPdo();
        self::$legacyToken = FoodsHttpServer::generateToken();
        self::$legacyServer = FoodsHttpServer::start(dirname(__DIR__, 3), self::$legacyToken);
        self::$apiHttp = new Client([
            'base_uri' => ApiTestServer::baseUrl(),
            'http_errors' => false,
            'allow_redirects' => false,
            'timeout' => 5.0,
        ]);
        self::$validator = (new ValidatorBuilder())
            ->fromYamlFile(dirname(__DIR__, 3) . '/app/modules/api/openapi/v1.yaml')
            ->getResponseValidator();
    }

    public static function tearDownAfterClass(): void
    {
        self::$legacyServer?->stop();
        self::$legacyServer = null;
        if (self::$pdo instanceof PDO) {
            (new FoodsGoldenMasterDatasetBuilder(self::$pdo))->cleanup();
        }
        self::$pdo = null;
        parent::tearDownAfterClass();
    }

    protected function tearDown(): void
    {
        $db = $this->db();
        (new FoodsGoldenMasterDatasetBuilder(self::pdo()))->cleanup();
        foreach ($this->createdServiceUserIds as $userId) {
            $db->createCommand()->delete('api_client', 'service_user_fk = :id', [':id' => $userId]);
            $db->createCommand()->delete('users', 'id = :id', [':id' => $userId]);
        }
        $this->createdServiceUserIds = [];
        $db->createCommand()->delete('api_auth_attempt');

        parent::tearDown();
    }

    public function testApiEndpointsProduceIdenticalDatabaseStateAsLegacyEndpoints(): void
    {
        $builder = new FoodsGoldenMasterDatasetBuilder(self::pdo());

        // 1) Executa o fluxo completo (aceite A, aceite B, recebimento parcial A, recebimento final B) no endpoint LEGADO.
        $legacyDataset = $builder->seed();
        $legacyEvents = $this->workflowEvents($legacyDataset);
        $legacyServer = self::legacyServer();

        foreach ($legacyEvents as $event) {
            $action = $event['type'] === 'accepted' ? 'updateAcceptedFoods' : 'updateReceivedFoods';
            $response = $legacyServer->post(
                $action,
                ['requestId' => $legacyDataset->requestReferenceId] + $event['body'],
                'Bearer ' . self::$legacyToken,
            );
            self::assertSame(200, $response['status'], 'Endpoint legado deveria responder 200.');
        }

        $legacyState = (new FoodsStateReader(self::pdo(), $legacyDataset))->read();

        // 2) Recria o mesmo dataset e executa exatamente os mesmos eventos pela API v1 com token OAuth M2M.
        $apiDataset = $builder->seed();
        $apiEvents = $this->workflowEvents($apiDataset);
        $token = $this->issueM2mToken();

        $acceptedOp = new OperationAddress('/food-requests/{id}/accepted-items', 'post');
        $receivedOp = new OperationAddress('/food-requests/{id}/received-items', 'post');

        foreach ($apiEvents as $event) {
            $isAccepted = $event['type'] === 'accepted';
            $suffix = $isAccepted ? 'accepted-items' : 'received-items';
            $op = $isAccepted ? $acceptedOp : $receivedOp;

            $response = self::apiHttp()->request(
                'POST',
                "/api/v1/food-requests/{$apiDataset->requestReferenceId}/{$suffix}",
                [
                    'headers' => ['Authorization' => 'Bearer ' . $token],
                    'json' => $event['body'],
                ],
            );
            self::assertSame(201, $response->getStatusCode(), 'Endpoint API v1 deveria responder 201.');
            self::validator()->validate($op, $response);
        }

        $apiState = (new FoodsStateReader(self::pdo(), $apiDataset))->read();

        // 3) As três tabelas (`food_request`, `food_request_item_accepted`, `food_request_item_received`) ficam idênticas.
        self::assertSame($legacyState, $apiState);
        self::assertSame('Finalizada', $apiState['food_request'][0]['status'] ?? null);
        self::assertCount(2, $apiState['food_request_item_accepted']);
        self::assertCount(2, $apiState['food_request_item_received']);
    }

    /**
     * @return list<array{type: 'accepted'|'received', body: array{foodId: int, farmerCpf: string, amount: float, measurementUnit: string}}>
     */
    private function workflowEvents(FoodsGoldenMasterDataset $dataset): array
    {
        return [
            [
                'type' => 'accepted',
                'body' => [
                    'foodId' => FoodsGoldenMasterDataset::FOOD_A_ID,
                    'farmerCpf' => $dataset->farmer1Cpf,
                    'amount' => FoodsGoldenMasterDataset::ITEM_A_AMOUNT,
                    'measurementUnit' => FoodsGoldenMasterDataset::ITEM_A_UNIT,
                ],
            ],
            [
                'type' => 'accepted',
                'body' => [
                    'foodId' => FoodsGoldenMasterDataset::FOOD_B_ID,
                    'farmerCpf' => $dataset->farmer2Cpf,
                    'amount' => FoodsGoldenMasterDataset::ITEM_B_AMOUNT,
                    'measurementUnit' => FoodsGoldenMasterDataset::ITEM_B_UNIT,
                ],
            ],
            [
                'type' => 'received',
                'body' => [
                    'foodId' => FoodsGoldenMasterDataset::FOOD_A_ID,
                    'farmerCpf' => $dataset->farmer1Cpf,
                    'amount' => FoodsGoldenMasterDataset::ITEM_A_AMOUNT,
                    'measurementUnit' => FoodsGoldenMasterDataset::ITEM_A_UNIT,
                ],
            ],
            [
                'type' => 'received',
                'body' => [
                    'foodId' => FoodsGoldenMasterDataset::FOOD_B_ID,
                    'farmerCpf' => $dataset->farmer2Cpf,
                    'amount' => FoodsGoldenMasterDataset::ITEM_B_AMOUNT,
                    'measurementUnit' => FoodsGoldenMasterDataset::ITEM_B_UNIT,
                ],
            ],
        ];
    }

    private function issueM2mToken(): string
    {
        $manager = new ApiClientManager(
            new YiiApiClientRepository($this->db()),
            new YiiTransactionManager($this->db()),
            new SystemUtcClock(),
        );
        $created = $manager->create('Paridade br-nham', ['foods.requests:write'], null);
        $this->createdServiceUserIds[] = $created->client->serviceUserId;

        $response = self::apiHttp()->request('POST', '/api/v1/oauth/token', [
            'headers' => [
                'Authorization' => 'Basic ' . base64_encode($created->client->clientId . ':' . $created->rawSecret),
                'X-Forwarded-For' => '203.0.113.250',
            ],
            'form_params' => ['grant_type' => 'client_credentials'],
        ]);
        self::assertSame(200, $response->getStatusCode());

        $decoded = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertIsString($decoded['access_token'] ?? null);

        return $decoded['access_token'];
    }

    private function db(): CDbConnection
    {
        return Yii::app()->getDb();
    }

    private static function pdo(): PDO
    {
        self::assertNotNull(self::$pdo);

        return self::$pdo;
    }

    private static function legacyServer(): FoodsHttpServer
    {
        self::assertNotNull(self::$legacyServer);

        return self::$legacyServer;
    }

    private static function apiHttp(): Client
    {
        self::assertNotNull(self::$apiHttp);

        return self::$apiHttp;
    }

    private static function validator(): ResponseValidator
    {
        self::assertNotNull(self::$validator);

        return self::$validator;
    }
}
