<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Foods\GoldenMaster;

use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\Tests\Support\Builders\FoodsGoldenMasterDataset;
use Tag\Tests\Support\Builders\FoodsGoldenMasterDatasetBuilder;

use function dirname;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function is_dir;
use function json_encode;
use function mkdir;
use function sprintf;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Golden master dos pedidos de alimentos do br-nham (R3-FOODS-01).
 *
 * Caracteriza `FoodrequestController::actionUpdateAcceptedFoods` e `actionUpdateReceivedFoods` por HTTP real
 * contra o `index.php` legado em `php -S` (ver README.md): resposta (status, content-type e corpo) e estado das
 * tabelas `food_request`, `food_request_item_accepted` e `food_request_item_received`. Registra o comportamento
 * ATUAL, defeitos incluidos; o comportamento esperado dos defeitos esta em `FoodsKnownBugsTest`.
 *
 * Regravar um snapshot exige `GM_UPDATE=1` e aprovacao humana registrada no card.
 */
final class FoodsGoldenMasterTest extends TestCase
{
    private const SNAPSHOT_DIRECTORY = 'tests/_data/foods/golden';

    private const AUTH_VALID = 'valid';
    private const AUTH_MISSING = 'missing';
    private const AUTH_EMPTY = 'empty';
    private const AUTH_WRONG = 'wrong_token';

    private static ?FoodsHttpServer $server = null;
    private static ?PDO $pdo = null;
    private static string $validToken = '';
    private static string $wrongToken = '';

    private FoodsGoldenMasterDatasetBuilder $builder;
    private FoodsGoldenMasterDataset $dataset;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::$pdo = FoodsHttpServer::connectPdo();
        (new FoodsGoldenMasterDatasetBuilder(self::$pdo))->alignSchemaWithProduction();

        self::$validToken = FoodsHttpServer::generateToken();
        self::$wrongToken = FoodsHttpServer::generateToken();
        self::$server = FoodsHttpServer::start(self::rootDir(), self::$validToken);
    }

    public static function tearDownAfterClass(): void
    {
        self::$server?->stop();
        self::$server = null;

        if (self::$pdo instanceof PDO) {
            (new FoodsGoldenMasterDatasetBuilder(self::$pdo))->cleanup();
        }
        self::$pdo = null;

        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->builder = new FoodsGoldenMasterDatasetBuilder($this->pdo());
        $this->dataset = $this->builder->seed();
    }

    protected function tearDown(): void
    {
        try {
            $this->builder->cleanup();
        } finally {
            parent::tearDown();
        }
    }

    // --- Aceitos (actionUpdateAcceptedFoods) -------------------------------------------------------------

    public function testAcceptedHappyPath(): void
    {
        $this->assertCaseMatchesSnapshot('accepted_01_happy_path', 'updateAcceptedFoods', self::AUTH_VALID, $this->foodAPayload());
    }

    public function testAcceptedWithoutAuthorizationHeader(): void
    {
        $this->assertCaseMatchesSnapshot('accepted_02_header_missing', 'updateAcceptedFoods', self::AUTH_MISSING, $this->foodAPayload());
    }

    public function testAcceptedWithEmptyAuthorizationHeader(): void
    {
        $this->assertCaseMatchesSnapshot('accepted_03_header_empty', 'updateAcceptedFoods', self::AUTH_EMPTY, $this->foodAPayload());
    }

    public function testAcceptedWithWrongToken(): void
    {
        $this->assertCaseMatchesSnapshot('accepted_04_wrong_token', 'updateAcceptedFoods', self::AUTH_WRONG, $this->foodAPayload());
    }

    public function testAcceptedWithUnknownRequestId(): void
    {
        $payload = ['requestId' => $this->dataset->unknownReferenceId] + $this->foodAPayload();

        $this->assertCaseMatchesSnapshot('accepted_05_request_not_found', 'updateAcceptedFoods', self::AUTH_VALID, $payload);
    }

    /**
     * Comportamento ATUAL com defeito: o CPF nao existe, `$farmer` e null e o codigo le `$farmer->id` de null.
     * Registra exatamente o que a resposta HTTP e o banco mostram (ver snapshot e README).
     */
    public function testAcceptedWithUnknownFarmerCpf(): void
    {
        $payload = ['farmerCpf' => $this->dataset->unknownCpf] + $this->foodAPayload();

        $this->assertCaseMatchesSnapshot('accepted_06_farmer_cpf_not_found', 'updateAcceptedFoods', self::AUTH_VALID, $payload);
    }

    // --- Recebidos (actionUpdateReceivedFoods) -----------------------------------------------------------

    public function testReceivedPartialItemKeepsRequestStatus(): void
    {
        // So o alimento A chega (completo): falta o B, a solicitacao nao fecha.
        $this->assertCaseMatchesSnapshot('received_01_partial_item', 'updateReceivedFoods', self::AUTH_VALID, $this->foodAPayload());
    }

    public function testReceivedAllItemsFinishesRequest(): void
    {
        // O alimento A ja foi recebido por inteiro; chega o B por inteiro: fecha como "Finalizada".
        $this->receiveFoodAInFull();

        $this->assertCaseMatchesSnapshot('received_02_all_items_finalized', 'updateReceivedFoods', self::AUTH_VALID, $this->foodBPayload());
    }

    /**
     * Comportamento ATUAL com defeito: o `&&` entre quantidade e unidade faz uma quantidade menor, com a mesma
     * unidade, contar como completa e finalizar a solicitacao.
     */
    public function testReceivedDifferentAmountWithSameUnitStillFinishesRequest(): void
    {
        $this->receiveFoodAInFull();
        $payload = ['amount' => '2'] + $this->foodBPayload();

        $this->assertCaseMatchesSnapshot('received_03_different_amount_same_unit', 'updateReceivedFoods', self::AUTH_VALID, $payload);
    }

    /**
     * Comportamento ATUAL com defeito: o CPF nao existe e o codigo le `$farmer->id` de null.
     */
    public function testReceivedWithUnknownFarmerCpf(): void
    {
        $payload = ['farmerCpf' => $this->dataset->unknownCpf] + $this->foodAPayload();

        $this->assertCaseMatchesSnapshot('received_04_farmer_cpf_not_found', 'updateReceivedFoods', self::AUTH_VALID, $payload);
    }

    public function testReceivedWithUnknownRequestId(): void
    {
        $payload = ['requestId' => $this->dataset->unknownReferenceId] + $this->foodAPayload();

        $this->assertCaseMatchesSnapshot('received_05_request_not_found', 'updateReceivedFoods', self::AUTH_VALID, $payload);
    }

    // --- Autenticacao da action de recebidos (mesmo requireNhamToken) ------------------------------------

    public function testReceivedWithoutAuthorizationHeader(): void
    {
        $this->assertCaseMatchesSnapshot('received_06_header_missing', 'updateReceivedFoods', self::AUTH_MISSING, $this->foodAPayload());
    }

    public function testReceivedWithWrongToken(): void
    {
        $this->assertCaseMatchesSnapshot('received_07_wrong_token', 'updateReceivedFoods', self::AUTH_WRONG, $this->foodAPayload());
    }

    // --- Infraestrutura do caso --------------------------------------------------------------------------

    /**
     * @return array<string, string>
     */
    private function foodAPayload(): array
    {
        return [
            'requestId' => $this->dataset->requestReferenceId,
            'foodId' => (string) FoodsGoldenMasterDataset::FOOD_A_ID,
            'amount' => '10',
            'measurementUnit' => FoodsGoldenMasterDataset::ITEM_A_UNIT,
            'farmerCpf' => $this->dataset->farmer1Cpf,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function foodBPayload(): array
    {
        return [
            'requestId' => $this->dataset->requestReferenceId,
            'foodId' => (string) FoodsGoldenMasterDataset::FOOD_B_ID,
            'amount' => '5',
            'measurementUnit' => FoodsGoldenMasterDataset::ITEM_B_UNIT,
            'farmerCpf' => $this->dataset->farmer2Cpf,
        ];
    }

    private function receiveFoodAInFull(): void
    {
        $this->builder->insertReceived(
            FoodsGoldenMasterDataset::FOOD_A_ID,
            FoodsGoldenMasterDataset::FARMER_1_ID,
            FoodsGoldenMasterDataset::ITEM_A_AMOUNT,
            FoodsGoldenMasterDataset::ITEM_A_UNIT
        );
    }

    /**
     * @param array<string, string> $payload
     */
    private function assertCaseMatchesSnapshot(string $case, string $action, string $authMode, array $payload): void
    {
        $authorization = match ($authMode) {
            self::AUTH_VALID => 'Bearer ' . self::$validToken,
            self::AUTH_WRONG => 'Bearer ' . self::$wrongToken,
            self::AUTH_EMPTY => '',
            default => null,
        };

        $response = $this->server()->post($action, $payload, $authorization);

        $symbolicPayload = [];
        foreach ($payload as $field => $value) {
            $symbolicPayload[$field] = $this->dataset->symbolize($value);
        }
        // Ids do dataset aparecem como rotulo estavel no corpo da requisicao descrita no snapshot.
        foreach (['foodId'] as $idField) {
            if (isset($symbolicPayload[$idField])) {
                $symbolicPayload[$idField] = $this->dataset->symbolForId((int) $symbolicPayload[$idField], 'food');
            }
        }

        $actual = [
            'case' => $case,
            'request' => [
                'method' => 'POST',
                'route' => 'foods/foodrequest/' . $action,
                'authorization' => $authMode,
                'post' => $symbolicPayload,
            ],
            'response' => [
                'status' => $response['status'],
                'content_type' => $response['contentType'],
                'body' => FoodsHttpServer::decodeBody($response['body']),
            ],
            'database' => (new FoodsStateReader($this->pdo(), $this->dataset))->read(),
        ];

        $actualJson = json_encode(
            $actual,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ) . "\n";

        $snapshotPath = self::rootDir() . '/' . self::SNAPSHOT_DIRECTORY . '/' . $case . '.json';

        if (getenv('GM_UPDATE') === '1') {
            $directory = dirname($snapshotPath);
            if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
                throw new RuntimeException(sprintf('Nao foi possivel criar o diretorio de snapshot: %s', $directory));
            }
            file_put_contents($snapshotPath, $actualJson);
        }

        self::assertFileExists(
            $snapshotPath,
            sprintf('Snapshot ausente em %s. Gere com GM_UPDATE=1 apos aprovacao humana.', $snapshotPath)
        );

        $expectedJson = file_get_contents($snapshotPath);
        self::assertIsString($expectedJson);
        self::assertSame(
            $expectedJson,
            $actualJson,
            sprintf('Divergencia no golden master de pedidos de alimentos (%s)! Nao regrave o snapshot sem aprovacao humana no card.', $case)
        );
    }

    private function server(): FoodsHttpServer
    {
        if (!self::$server instanceof FoodsHttpServer) {
            throw new RuntimeException('Servidor HTTP do golden master nao iniciado.');
        }

        return self::$server;
    }

    private function pdo(): PDO
    {
        if (!self::$pdo instanceof PDO) {
            throw new RuntimeException('Conexao PDO do golden master nao iniciada.');
        }

        return self::$pdo;
    }

    private static function rootDir(): string
    {
        return dirname(__DIR__, 4);
    }
}
