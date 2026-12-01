<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Foods\GoldenMaster;

use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\Foods\Application\RegisterAcceptedItemInput;
use Tag\Foods\Application\RegisterAcceptedItemService;
use Tag\Foods\Application\RegisterReceivedItemInput;
use Tag\Foods\Application\RegisterReceivedItemService;
use Tag\Foods\Domain\FoodRequestStatus;
use Tag\Foods\Domain\ReceivedItemsCompletionPolicy;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\BusinessRuleException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Tests\Support\Builders\FoodsGoldenMasterDataset;
use Tag\Tests\Support\Builders\FoodsGoldenMasterDatasetBuilder;
use Tag\Tests\Unit\Foods\Support\FoodsStore;
use Tag\Tests\Unit\Foods\Support\FoodsStoreTransactionManager;
use Tag\Tests\Unit\Foods\Support\InMemoryFarmerRegisterRepository;
use Tag\Tests\Unit\Foods\Support\InMemoryFoodCatalogRepository;
use Tag\Tests\Unit\Foods\Support\InMemoryFoodRequestItemRepository;
use Tag\Tests\Unit\Foods\Support\InMemoryFoodRequestRepository;

use function dirname;
use function is_array;
use function is_string;

/**
 * Os cinco defeitos que o golden master (R3-FOODS-01) registrou, agora como testes do comportamento decidido no
 * R3-FOODS-03 e aplicado no R3-FOODS-02. Antes eram `markTestIncomplete`.
 *
 * Os defeitos 1, 2 e 3 (CPF inexistente, recebimento parcial e status HTTP) são exercitados por HTTP real contra o
 * `index.php` legado, como o golden master. Os defeitos 4 e 5 (transação do aceite e falha ao gravar o item recebido)
 * pedem uma falha de gravação que nenhum dado do dataset provoca; por isso usam os services com repositórios em
 * memória e uma transação que desfaz de verdade (`FoodsStoreTransactionManager`).
 */
final class FoodsKnownBugsTest extends TestCase
{
    private static ?FoodsHttpServer $server = null;
    private static ?PDO $pdo = null;
    private static string $token = '';

    private FoodsGoldenMasterDatasetBuilder $builder;
    private FoodsGoldenMasterDataset $dataset;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::$pdo = FoodsHttpServer::connectPdo();
        self::$token = FoodsHttpServer::generateToken();
        self::$server = FoodsHttpServer::start(dirname(__DIR__, 4), self::$token);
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

    // --- 1. CPF de agricultor inexistente -----------------------------------------------------------------

    public function testUnknownFarmerCpfIsRejectedInsteadOfReadingNull(): void
    {
        foreach (['updateAcceptedFoods', 'updateReceivedFoods'] as $action) {
            $response = $this->post($action, ['farmerCpf' => $this->dataset->unknownCpf] + $this->foodA());

            self::assertSame(422, $response['status'], $action . ' ' . $response['body']);
            $body = $this->body($response);
            self::assertSame('Nao foi possivel encontrar um agricultor com esse CPF', $body['error'], $action);
            self::assertArrayHasKey('farmerCpf', $this->details($body), $action);
            self::assertSame(0, $this->rowCount('food_request_item_accepted'), $action . ': nada pode ser gravado.');
            self::assertSame(0, $this->rowCount('food_request_item_received'), $action . ': nada pode ser gravado.');
            self::assertSame(FoodRequestStatus::Sent->value, $this->requestStatus(), $action . ': o status não pode mudar.');
        }
    }

    // --- 2. Recebimento parcial não finaliza ------------------------------------------------------------

    public function testReceivedAmountBelowTheRequestedOneKeepsTheRequestOpenUntilTheSumIsReached(): void
    {
        $this->builder->insertReceived(
            FoodsGoldenMasterDataset::FOOD_A_ID,
            FoodsGoldenMasterDataset::FARMER_1_ID,
            FoodsGoldenMasterDataset::ITEM_A_AMOUNT,
            FoodsGoldenMasterDataset::ITEM_A_UNIT,
        );

        // 2 de 5 `unidade`, a mesma unidade: o `&&` do legado finalizava aqui.
        $partial = $this->post('updateReceivedFoods', ['amount' => '2'] + $this->foodB());
        self::assertSame(200, $partial['status']);
        self::assertSame(['success' => 'Alimento registrado com sucesso'], $this->body($partial));
        self::assertSame(FoodRequestStatus::Sent->value, $this->requestStatus());

        // Mais 3 completam as 5 pedidas: a soma é que fecha a solicitação.
        $rest = $this->post('updateReceivedFoods', ['amount' => '3'] + $this->foodB());
        self::assertSame(200, $rest['status']);
        self::assertSame(['success' => 'Status da solicitacao modificado com sucesso'], $this->body($rest));
        self::assertSame(FoodRequestStatus::Finished->value, $this->requestStatus());
    }

    // --- 3. Erros não respondem HTTP 200 ----------------------------------------------------------------

    public function testBusinessErrorsRespondWithTheDecidedHttpStatusAsJson(): void
    {
        $server = self::$server;
        if (!$server instanceof FoodsHttpServer) {
            throw new RuntimeException('Servidor HTTP não iniciado.');
        }

        $noHeader = $server->post('updateAcceptedFoods', $this->foodA(), null);
        $wrongToken = $server->post('updateReceivedFoods', $this->foodA(), 'Bearer ' . FoodsHttpServer::generateToken());
        $unknownRequest = $this->post('updateAcceptedFoods', ['requestId' => $this->dataset->unknownReferenceId] + $this->foodA());
        $invalid = $this->post('updateReceivedFoods', ['amount' => 'dez'] + $this->foodA());
        // Antes o banco lançava uma exceção (ENUM da unidade e FK do alimento) e a resposta era 500.
        $invalidUnit = $this->post('updateAcceptedFoods', ['measurementUnit' => 'litro'] + $this->foodA());
        $unknownFood = $this->post('updateReceivedFoods', ['foodId' => '999999'] + $this->foodA());
        $zeroAmount = $this->post('updateAcceptedFoods', ['amount' => '0'] + $this->foodA());

        $expected = [
            'sem token' => [$noHeader, 401, 'token nao informado'],
            'token errado' => [$wrongToken, 401, 'token nao autorizado'],
            'solicitação inexistente' => [$unknownRequest, 404, 'Nao foi possivel encontrar uma solicitacao com esse id'],
            'dados inválidos' => [$invalid, 422, 'Os dados enviados são inválidos.'],
            'unidade fora do ENUM' => [$invalidUnit, 422, 'Os dados enviados são inválidos.'],
            'quantidade zero' => [$zeroAmount, 422, 'Os dados enviados são inválidos.'],
            'alimento inexistente' => [$unknownFood, 422, 'Nao foi possivel encontrar um alimento com esse id'],
        ];

        foreach ($expected as $case => [$response, $status, $message]) {
            self::assertSame($status, $response['status'], $case);
            self::assertStringStartsWith('application/json', (string) $response['contentType'], $case);
            self::assertSame($message, $this->body($response)['error'], $case);
        }

        self::assertSame(0, $this->rowCount('food_request_item_accepted'));
        self::assertSame(0, $this->rowCount('food_request_item_received'));
    }

    // --- 4. Aceite e status numa transação ---------------------------------------------------------------

    public function testAcceptedItemAndRequestStatusAreSavedInOneTransaction(): void
    {
        $store = FoodsStore::withRequest();
        $store->statusErrors = ['status' => ['Status inválido.']];
        $transactions = new FoodsStoreTransactionManager($store);
        $service = new RegisterAcceptedItemService(
            new InMemoryFoodRequestRepository($store),
            new InMemoryFarmerRegisterRepository($store),
            new InMemoryFoodCatalogRepository($store),
            new InMemoryFoodRequestItemRepository($store),
            $transactions,
        );

        try {
            $service->handle(
                new RegisterAcceptedItemInput(FoodsStore::REFERENCE_ID, FoodsStore::FOOD_A, FoodsStore::CPF_1, 10.0, 'Kg'),
                new UserContext(0, true, null, null, [], []),
            );
            self::fail('Era esperado ValidationFailedException.');
        } catch (ValidationFailedException) {
            // esperado: a mudança de status falhou
        }

        self::assertSame([], $store->accepted, 'O item aceito não pode ficar gravado quando o status falha.');
        self::assertSame(FoodRequestStatus::Sent->value, $store->status());
        self::assertSame(1, $transactions->rolledBack);
    }

    // --- 5. Falha ao gravar o item recebido aborta a finalização -----------------------------------------

    public function testReceivedItemSaveFailureAbortsTheFinishing(): void
    {
        $store = FoodsStore::withRequest();
        // Tudo já recebido: o legado finalizava mesmo com a gravação do item atual falhando.
        $store->received[] = ['request' => FoodsStore::REQUEST_ID, 'food' => FoodsStore::FOOD_A, 'farmer' => FoodsStore::FARMER_1, 'amount' => 10.0, 'unit' => 'Kg'];
        $store->received[] = ['request' => FoodsStore::REQUEST_ID, 'food' => FoodsStore::FOOD_B, 'farmer' => FoodsStore::FARMER_2, 'amount' => 5.0, 'unit' => 'unidade'];
        $store->failReceivedSave = true;
        $service = new RegisterReceivedItemService(
            new InMemoryFoodRequestRepository($store),
            new InMemoryFarmerRegisterRepository($store),
            new InMemoryFoodCatalogRepository($store),
            new InMemoryFoodRequestItemRepository($store),
            new ReceivedItemsCompletionPolicy(),
            new FoodsStoreTransactionManager($store),
        );

        try {
            $service->handle(
                new RegisterReceivedItemInput(FoodsStore::REFERENCE_ID, FoodsStore::FOOD_A, FoodsStore::CPF_1, 1.0, 'Kg'),
                new UserContext(0, true, null, null, [], []),
            );
            self::fail('Era esperado BusinessRuleException.');
        } catch (BusinessRuleException $exception) {
            self::assertSame('Não foi possível registrar o alimento', $exception->getMessage());
        }

        self::assertSame(FoodRequestStatus::Sent->value, $store->status(), 'A falha ao gravar o item não pode finalizar a solicitação.');
    }

    // --- infraestrutura -------------------------------------------------------------------------------------

    /**
     * @param array<string, string> $fields
     *
     * @return array{status: int, contentType: ?string, body: string}
     */
    private function post(string $action, array $fields): array
    {
        $server = self::$server;
        if (!$server instanceof FoodsHttpServer) {
            throw new RuntimeException('Servidor HTTP não iniciado.');
        }

        return $server->post($action, $fields, 'Bearer ' . self::$token);
    }

    /**
     * @param array{status: int, contentType: ?string, body: string} $response
     *
     * @return array<array-key, mixed>
     */
    private function body(array $response): array
    {
        $body = FoodsHttpServer::decodeBody($response['body']);

        return is_array($body) ? $body : [];
    }

    /**
     * @param array<array-key, mixed> $body
     *
     * @return array<array-key, mixed>
     */
    private function details(array $body): array
    {
        $details = $body['details'] ?? [];

        return is_array($details) ? $details : [];
    }

    /**
     * @return array<string, string>
     */
    private function foodA(): array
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
    private function foodB(): array
    {
        return [
            'requestId' => $this->dataset->requestReferenceId,
            'foodId' => (string) FoodsGoldenMasterDataset::FOOD_B_ID,
            'amount' => '5',
            'measurementUnit' => FoodsGoldenMasterDataset::ITEM_B_UNIT,
            'farmerCpf' => $this->dataset->farmer2Cpf,
        ];
    }

    private function rowCount(string $table): int
    {
        $statement = $this->pdo()->query('SELECT COUNT(*) FROM ' . $table . ' WHERE food_request_fk = ' . FoodsGoldenMasterDataset::REQUEST_ID);

        return $statement === false ? 0 : (int) $statement->fetchColumn();
    }

    private function requestStatus(): string
    {
        $statement = $this->pdo()->query('SELECT status FROM food_request WHERE id = ' . FoodsGoldenMasterDataset::REQUEST_ID);
        $status = $statement === false ? false : $statement->fetchColumn();

        return is_string($status) ? $status : '';
    }

    private function pdo(): PDO
    {
        if (!self::$pdo instanceof PDO) {
            throw new RuntimeException('Conexão PDO não iniciada.');
        }

        return self::$pdo;
    }
}
