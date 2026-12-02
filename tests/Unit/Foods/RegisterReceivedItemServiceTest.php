<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Foods;

use PHPUnit\Framework\TestCase;
use Tag\Foods\Application\RegisterReceivedItemInput;
use Tag\Foods\Application\RegisterReceivedItemService;
use Tag\Foods\Domain\FoodRequestStatus;
use Tag\Foods\Domain\ReceivedItemsCompletionPolicy;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\BusinessRuleException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Tests\Unit\Foods\Support\FoodsStore;
use Tag\Tests\Unit\Foods\Support\FoodsStoreTransactionManager;
use Tag\Tests\Unit\Foods\Support\InMemoryFarmerRegisterRepository;
use Tag\Tests\Unit\Foods\Support\InMemoryFoodCatalogRepository;
use Tag\Tests\Unit\Foods\Support\InMemoryFoodRequestItemRepository;
use Tag\Tests\Unit\Foods\Support\InMemoryFoodRequestRepository;

use function array_keys;

final class RegisterReceivedItemServiceTest extends TestCase
{
    private FoodsStore $store;
    private FoodsStoreTransactionManager $transactions;
    private RegisterReceivedItemService $service;
    private UserContext $machine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = FoodsStore::withRequest();
        $this->transactions = new FoodsStoreTransactionManager($this->store);
        $this->service = new RegisterReceivedItemService(
            new InMemoryFoodRequestRepository($this->store),
            new InMemoryFarmerRegisterRepository($this->store),
            new InMemoryFoodCatalogRepository($this->store),
            new InMemoryFoodRequestItemRepository($this->store),
            new ReceivedItemsCompletionPolicy(),
            $this->transactions,
        );
        $this->machine = new UserContext(0, true, null, null, [], []);
    }

    private function input(int $food, float $amount, string $unit, string $cpf = FoodsStore::CPF_1, string $reference = FoodsStore::REFERENCE_ID): RegisterReceivedItemInput
    {
        return new RegisterReceivedItemInput($reference, $food, $cpf, $amount, $unit);
    }

    private function receiveFoodAInFull(): void
    {
        $this->store->received[] = ['request' => FoodsStore::REQUEST_ID, 'food' => FoodsStore::FOOD_A, 'farmer' => FoodsStore::FARMER_1, 'amount' => 10.0, 'unit' => 'Kg'];
    }

    public function testAPartialDeliveryIsRecordedAndKeepsTheRequestOpen(): void
    {
        $result = $this->service->handle($this->input(FoodsStore::FOOD_A, 10.0, 'Kg'), $this->machine);

        self::assertFalse($result->requestFinished);
        self::assertSame(1, $result->itemId);
        self::assertSame(FoodRequestStatus::Sent->value, $result->requestStatus);
        self::assertCount(1, $this->store->received);
        self::assertSame(FoodRequestStatus::Sent->value, $this->store->status());
    }

    public function testTheLastItemFinishesTheRequest(): void
    {
        $this->receiveFoodAInFull();

        $result = $this->service->handle($this->input(FoodsStore::FOOD_B, 5.0, 'unidade', FoodsStore::CPF_2), $this->machine);

        self::assertTrue($result->requestFinished);
        self::assertSame(2, $result->itemId);
        self::assertSame(FoodRequestStatus::Finished->value, $result->requestStatus);
        self::assertSame(FoodRequestStatus::Finished->value, $this->store->status());
        self::assertCount(2, $this->store->received);
    }

    public function testASmallerAmountInTheSameUnitDoesNotFinishTheRequest(): void
    {
        // O defeito do legado (golden master received_03): finalizava com 2 de 5.
        $this->receiveFoodAInFull();

        $result = $this->service->handle($this->input(FoodsStore::FOOD_B, 2.0, 'unidade', FoodsStore::CPF_2), $this->machine);

        self::assertFalse($result->requestFinished);
        self::assertSame(FoodRequestStatus::Sent->value, $this->store->status());
    }

    public function testDeliveriesAreSummedUntilTheRequestedAmountIsReached(): void
    {
        $this->receiveFoodAInFull();

        $first = $this->service->handle($this->input(FoodsStore::FOOD_B, 2.0, 'unidade', FoodsStore::CPF_2), $this->machine);
        $second = $this->service->handle($this->input(FoodsStore::FOOD_B, 3.0, 'unidade', FoodsStore::CPF_1), $this->machine);

        self::assertFalse($first->requestFinished);
        self::assertTrue($second->requestFinished);
        self::assertSame(FoodRequestStatus::Finished->value, $this->store->status());
    }

    public function testAnotherUnitDoesNotCountTowardTheRequestedOne(): void
    {
        $this->receiveFoodAInFull();

        $result = $this->service->handle($this->input(FoodsStore::FOOD_B, 5.0, 'Kg', FoodsStore::CPF_2), $this->machine);

        self::assertFalse($result->requestFinished);
        self::assertSame(FoodRequestStatus::Sent->value, $this->store->status());
    }

    public function testReceivingMoreThanRequestedFinishesTheRequest(): void
    {
        $this->receiveFoodAInFull();

        $result = $this->service->handle($this->input(FoodsStore::FOOD_B, 8.0, 'unidade', FoodsStore::CPF_2), $this->machine);

        self::assertTrue($result->requestFinished);
    }

    public function testAnUnknownRequestIsNotFoundAndNothingIsWritten(): void
    {
        try {
            $this->service->handle($this->input(FoodsStore::FOOD_A, 10.0, 'Kg', reference: 'nao-existe'), $this->machine);
            self::fail('Era esperado NotFoundException.');
        } catch (NotFoundException $exception) {
            self::assertSame('Nao foi possivel encontrar uma solicitacao com esse id', $exception->getMessage());
        }

        self::assertSame([], $this->store->received);
        self::assertSame(0, $this->transactions->calls);
    }

    public function testAnUnknownFarmerCpfIsRejectedWithoutWritingOrChangingTheStatus(): void
    {
        // O defeito do legado (golden master received_04): gravava `farmer_fk` NULL e respondia sucesso.
        try {
            $this->service->handle($this->input(FoodsStore::FOOD_A, 10.0, 'Kg', cpf: '99999999999'), $this->machine);
            self::fail('Era esperado ValidationFailedException.');
        } catch (ValidationFailedException $exception) {
            self::assertSame('Nao foi possivel encontrar um agricultor com esse CPF', $exception->getMessage());
            self::assertSame(['farmerCpf'], array_keys($exception->errors()));
        }

        self::assertSame([], $this->store->received);
        self::assertSame(FoodRequestStatus::Sent->value, $this->store->status());
        self::assertSame(0, $this->transactions->calls);
    }

    public function testAnUnknownFoodIsRejectedWithoutWritingOrChangingTheStatus(): void
    {
        try {
            $this->service->handle($this->input(999999, 10.0, 'Kg'), $this->machine);
            self::fail('Era esperado ValidationFailedException.');
        } catch (ValidationFailedException $exception) {
            self::assertSame('Nao foi possivel encontrar um alimento com esse id', $exception->getMessage());
            self::assertSame(['foodId'], array_keys($exception->errors()));
        }

        self::assertSame([], $this->store->received);
        self::assertSame(FoodRequestStatus::Sent->value, $this->store->status());
        self::assertSame(0, $this->transactions->calls);
    }

    public function testAFailureToSaveTheItemAbortsTheFinishingEvenIfTheRequestWasAlreadyComplete(): void
    {
        // O defeito do legado: o resultado de `saveItemReceived` era ignorado quando `checkItemsReceived` fechava a conta.
        $this->receiveFoodAInFull();
        $this->store->received[] = ['request' => FoodsStore::REQUEST_ID, 'food' => FoodsStore::FOOD_B, 'farmer' => FoodsStore::FARMER_2, 'amount' => 5.0, 'unit' => 'unidade'];
        $this->store->failReceivedSave = true;

        try {
            $this->service->handle($this->input(FoodsStore::FOOD_A, 1.0, 'Kg'), $this->machine);
            self::fail('Era esperado BusinessRuleException.');
        } catch (BusinessRuleException $exception) {
            self::assertSame('Não foi possível registrar o alimento', $exception->getMessage());
        }

        self::assertSame(FoodRequestStatus::Sent->value, $this->store->status(), 'A falha ao gravar o item não pode finalizar a solicitação.');
        self::assertCount(2, $this->store->received);
        self::assertSame(1, $this->transactions->rolledBack);
    }

    public function testAFailureToSaveTheStatusRollsTheReceivedItemBack(): void
    {
        $this->receiveFoodAInFull();
        $this->store->statusErrors = ['status' => ['Status inválido.']];

        try {
            $this->service->handle($this->input(FoodsStore::FOOD_B, 5.0, 'unidade', FoodsStore::CPF_2), $this->machine);
            self::fail('Era esperado ValidationFailedException.');
        } catch (ValidationFailedException $exception) {
            self::assertSame('Não foi possível modificar o status da solicitação', $exception->getMessage());
            self::assertSame(['status' => ['Status inválido.']], $exception->errors());
        }

        self::assertCount(1, $this->store->received, 'O item recebido não pode ficar gravado sem a finalização.');
        self::assertSame(FoodRequestStatus::Sent->value, $this->store->status());
        self::assertSame(1, $this->transactions->rolledBack);
    }
}
