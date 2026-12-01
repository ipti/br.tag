<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Foods\Infrastructure;

use Tag\Foods\Domain\FoodQuantity;
use Tag\Foods\Domain\FoodRequestData;
use Tag\Foods\Domain\FoodRequestStatus;
use Tag\Foods\Infrastructure\Yii\FarmerRegisterRepository;
use Tag\Foods\Infrastructure\Yii\FoodCatalogRepository;
use Tag\Foods\Infrastructure\Yii\FoodRequestItemRepository;
use Tag\Foods\Infrastructure\Yii\FoodRequestRepository;
use Tag\Tests\Support\IntegrationTestCase;

use function array_keys;
use function array_map;

/**
 * Repositórios Yii de pedidos de alimentos contra o MySQL de teste (cada teste roda numa transação desfeita no fim).
 *
 * Ids numa faixa própria (`995xxx`), longe da do golden master (`990xxx`).
 */
final class FoodsRepositoriesTest extends IntegrationTestCase
{
    private const int FOOD_A = 995001;
    private const int FOOD_B = 995002;
    private const int NOTICE = 995001;
    private const int FARMER_1 = 995001;
    private const int FARMER_2 = 995002;
    private const int REQUEST = 995001;
    private const string REFERENCE = '99500000-0000-4000-8000-000000000001';
    private const string CPF_1 = '99500000001';
    private const string CPF_2 = '99500000002';

    // Sem import dos models aqui de propósito: os repositórios importam os que usam (`FoodsModels`), porque fora do
    // `FoodsModule` (API, console, testes) ninguém mais o faz. Se um repositório deixar de fazer isso, estes testes
    // falham com "classe não encontrada".

    protected function setUp(): void
    {
        parent::setUp();

        $this->insert('food', ['id' => self::FOOD_A, 'description' => 'Alimento A', 'category' => 'Teste', 'measurementUnit' => 'g']);
        $this->insert('food', ['id' => self::FOOD_B, 'description' => 'Alimento B', 'category' => 'Teste', 'measurementUnit' => 'u']);
        $this->insert('food_notice', ['id' => self::NOTICE, 'name' => 'Edital teste', 'date' => '2026-01-15', 'status' => 'Ativo']);
        $this->insert('farmer_register', ['id' => self::FARMER_1, 'name' => 'Agricultor 1', 'cpf' => self::CPF_1, 'group_type' => 'Fornecedor Individual', 'status' => 'Ativo']);
        $this->insert('farmer_register', ['id' => self::FARMER_2, 'name' => 'Agricultor 2', 'cpf' => self::CPF_2, 'group_type' => 'Fornecedor Individual', 'status' => 'Ativo']);
        $this->insert('food_request', ['id' => self::REQUEST, 'date' => '2026-01-15 08:00:00', 'status' => FoodRequestStatus::Sent->value, 'notice_fk' => self::NOTICE, 'reference_id' => self::REFERENCE]);
        $this->insert('food_request_item', ['food_fk' => self::FOOD_A, 'amount' => 10, 'measurementUnit' => 'Kg', 'food_request_fk' => self::REQUEST]);
        $this->insert('food_request_item', ['food_fk' => self::FOOD_B, 'amount' => 5, 'measurementUnit' => 'unidade', 'food_request_fk' => self::REQUEST]);
    }

    // --- FoodRequestRepository --------------------------------------------------------------------------

    public function testFindsTheRequestByTheReferenceIdTheBrNhamKnows(): void
    {
        $request = (new FoodRequestRepository())->findByReferenceId(self::REFERENCE);

        self::assertEquals(new FoodRequestData(self::REQUEST, self::REFERENCE, FoodRequestStatus::Sent->value), $request);
    }

    public function testAnUnknownReferenceIdIsNull(): void
    {
        self::assertNull((new FoodRequestRepository())->findByReferenceId('00000000-0000-4000-8000-00000000dead'));
    }

    public function testUpdatesTheRequestStatus(): void
    {
        $repository = new FoodRequestRepository();

        self::assertSame([], $repository->updateStatus(self::REQUEST, FoodRequestStatus::Accepted));
        self::assertSame(FoodRequestStatus::Accepted->value, $repository->findByReferenceId(self::REFERENCE)?->status);

        self::assertSame([], $repository->updateStatus(self::REQUEST, FoodRequestStatus::Finished));
        self::assertSame(FoodRequestStatus::Finished->value, $repository->findByReferenceId(self::REFERENCE)?->status);
    }

    public function testUpdatingAMissingRequestReportsAnError(): void
    {
        $errors = (new FoodRequestRepository())->updateStatus(999999999, FoodRequestStatus::Accepted);

        self::assertSame(['id'], array_map('strval', array_keys($errors)));
    }

    // --- FarmerRegisterRepository -----------------------------------------------------------------------

    public function testFindsTheFarmerIdByCpf(): void
    {
        $repository = new FarmerRegisterRepository();

        self::assertSame(self::FARMER_1, $repository->findIdByCpf(self::CPF_1));
        self::assertSame(self::FARMER_2, $repository->findIdByCpf(self::CPF_2));
    }

    public function testAnUnknownCpfIsNull(): void
    {
        self::assertNull((new FarmerRegisterRepository())->findIdByCpf('00000000000'));
    }

    // --- FoodCatalogRepository --------------------------------------------------------------------------

    public function testTheCatalogKnowsOnlyTheFoodsThatExist(): void
    {
        $repository = new FoodCatalogRepository();

        self::assertTrue($repository->exists(self::FOOD_A));
        self::assertTrue($repository->exists(self::FOOD_B));
        self::assertFalse($repository->exists(999999999));
    }

    // --- FoodRequestItemRepository ----------------------------------------------------------------------

    public function testFindsTheRequestedItemsWithTypedValues(): void
    {
        $requested = (new FoodRequestItemRepository())->findRequested(self::REQUEST);

        self::assertEquals(
            [new FoodQuantity(self::FOOD_A, 'Kg', 10.0), new FoodQuantity(self::FOOD_B, 'unidade', 5.0)],
            $requested,
        );
    }

    public function testRecordsAndFindsAcceptedItemsAndReportsTheDuplicate(): void
    {
        $repository = new FoodRequestItemRepository();

        self::assertFalse($repository->acceptedExists(self::REQUEST, self::FOOD_A, self::FARMER_1));
        self::assertTrue($repository->saveAccepted(self::REQUEST, self::FOOD_A, self::FARMER_1, 10.0, 'Kg'));
        self::assertTrue($repository->acceptedExists(self::REQUEST, self::FOOD_A, self::FARMER_1));

        // Outro agricultor, outro alimento e outra solicitação não contam como o mesmo aceite.
        self::assertFalse($repository->acceptedExists(self::REQUEST, self::FOOD_A, self::FARMER_2));
        self::assertFalse($repository->acceptedExists(self::REQUEST, self::FOOD_B, self::FARMER_1));
        self::assertFalse($repository->acceptedExists(self::REQUEST + 1, self::FOOD_A, self::FARMER_1));
    }

    public function testRecordsAndFindsReceivedItems(): void
    {
        $repository = new FoodRequestItemRepository();

        self::assertSame([], $repository->findReceived(self::REQUEST));
        self::assertTrue($repository->saveReceived(self::REQUEST, self::FOOD_A, self::FARMER_1, 4.0, 'Kg'));
        self::assertTrue($repository->saveReceived(self::REQUEST, self::FOOD_A, self::FARMER_2, 6.5, 'Kg'));

        $received = $repository->findReceived(self::REQUEST);

        self::assertCount(2, $received);
        self::assertEquals(new FoodQuantity(self::FOOD_A, 'Kg', 4.0), $received[0]);
        self::assertEquals(new FoodQuantity(self::FOOD_A, 'Kg', 6.5), $received[1]);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function insert(string $table, array $values): void
    {
        $this->db()->createCommand()->insert($table, $values);
    }
}
