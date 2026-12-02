<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Foods;

use PHPUnit\Framework\TestCase;
use Tag\Foods\Application\RegisterAcceptedItemInput;
use Tag\Foods\Application\RegisterAcceptedItemService;
use Tag\Foods\Domain\FoodRequestData;
use Tag\Foods\Domain\FoodRequestStatus;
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

final class RegisterAcceptedItemServiceTest extends TestCase
{
    private FoodsStore $store;
    private FoodsStoreTransactionManager $transactions;
    private RegisterAcceptedItemService $service;
    private UserContext $machine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = FoodsStore::withRequest();
        $this->transactions = new FoodsStoreTransactionManager($this->store);
        $this->service = new RegisterAcceptedItemService(
            new InMemoryFoodRequestRepository($this->store),
            new InMemoryFarmerRegisterRepository($this->store),
            new InMemoryFoodCatalogRepository($this->store),
            new InMemoryFoodRequestItemRepository($this->store),
            $this->transactions,
        );
        $this->machine = new UserContext(0, true, null, null, [], []);
    }

    private function input(string $cpf = FoodsStore::CPF_1, int $food = FoodsStore::FOOD_A, string $reference = FoodsStore::REFERENCE_ID): RegisterAcceptedItemInput
    {
        return new RegisterAcceptedItemInput($reference, $food, $cpf, 10.0, 'Kg');
    }

    public function testRecordsTheAcceptedItemAndMovesTheRequestToAccepted(): void
    {
        $result = $this->service->handle($this->input(), $this->machine);

        self::assertTrue($result->itemRecorded);
        self::assertSame(1, $result->itemId);
        self::assertSame(FoodRequestStatus::Accepted, $result->requestStatus);
        self::assertSame(FoodRequestStatus::Accepted->value, $this->store->status());
        self::assertSame(
            [['request' => FoodsStore::REQUEST_ID, 'food' => FoodsStore::FOOD_A, 'farmer' => FoodsStore::FARMER_1, 'amount' => 10.0, 'unit' => 'Kg']],
            $this->store->accepted,
        );
        self::assertSame(1, $this->transactions->calls);
    }

    public function testAnUnknownRequestIsNotFoundAndNothingIsWritten(): void
    {
        try {
            $this->service->handle($this->input(reference: 'nao-existe'), $this->machine);
            self::fail('Era esperado NotFoundException.');
        } catch (NotFoundException $exception) {
            self::assertSame('Nao foi possivel encontrar uma solicitacao com esse id', $exception->getMessage());
        }

        self::assertSame([], $this->store->accepted);
        self::assertSame(FoodRequestStatus::Sent->value, $this->store->status());
        self::assertSame(0, $this->transactions->calls);
    }

    public function testAnUnknownFarmerCpfIsRejectedWithoutWritingOrChangingTheStatus(): void
    {
        // O defeito do legado (golden master accepted_06): gravava `farmer_fk` NULL e mudava o status.
        try {
            $this->service->handle($this->input(cpf: '99999999999'), $this->machine);
            self::fail('Era esperado ValidationFailedException.');
        } catch (ValidationFailedException $exception) {
            self::assertSame('Nao foi possivel encontrar um agricultor com esse CPF', $exception->getMessage());
            self::assertSame(['farmerCpf'], array_keys($exception->errors()));
        }

        self::assertSame([], $this->store->accepted);
        self::assertSame(FoodRequestStatus::Sent->value, $this->store->status());
        self::assertSame(0, $this->transactions->calls);
    }

    public function testAnUnknownFoodIsRejectedWithoutWritingOrChangingTheStatus(): void
    {
        // Antes o banco lançava uma exceção (FK de `food_fk`) e a resposta era 500.
        try {
            $this->service->handle($this->input(food: 999999), $this->machine);
            self::fail('Era esperado ValidationFailedException.');
        } catch (ValidationFailedException $exception) {
            self::assertSame('Nao foi possivel encontrar um alimento com esse id', $exception->getMessage());
            self::assertSame(['foodId'], array_keys($exception->errors()));
        }

        self::assertSame([], $this->store->accepted);
        self::assertSame(FoodRequestStatus::Sent->value, $this->store->status());
        self::assertSame(0, $this->transactions->calls);
    }

    public function testResendingTheSameAcceptanceIsIdempotent(): void
    {
        $first = $this->service->handle($this->input(), $this->machine);
        $second = $this->service->handle($this->input(), $this->machine);

        self::assertTrue($first->itemRecorded);
        self::assertFalse($second->itemRecorded);
        self::assertSame(1, $first->itemId);
        self::assertSame($first->itemId, $second->itemId);
        self::assertSame(FoodRequestStatus::Accepted, $second->requestStatus);
        self::assertCount(1, $this->store->accepted);
        self::assertSame(FoodRequestStatus::Accepted->value, $this->store->status());
    }

    public function testResendingAnAcceptanceDoesNotMoveAFinishedRequestBackToAccepted(): void
    {
        $this->service->handle($this->input(), $this->machine);
        $this->store->requests[FoodsStore::REFERENCE_ID] = new FoodRequestData(FoodsStore::REQUEST_ID, FoodsStore::REFERENCE_ID, FoodRequestStatus::Finished->value);

        $resend = $this->service->handle($this->input(), $this->machine);

        self::assertFalse($resend->itemRecorded);
        self::assertSame(FoodRequestStatus::Finished, $resend->requestStatus);
        self::assertSame(FoodRequestStatus::Finished->value, $this->store->status());
        self::assertCount(1, $this->store->accepted);
    }

    public function testResendingAnAcceptanceKeepsTheFirstAmount(): void
    {
        $this->service->handle($this->input(), $this->machine);
        $this->service->handle(new RegisterAcceptedItemInput(FoodsStore::REFERENCE_ID, FoodsStore::FOOD_A, FoodsStore::CPF_1, 99.0, 'Kg'), $this->machine);

        self::assertCount(1, $this->store->accepted);
        self::assertSame(10.0, $this->store->accepted[0]['amount']);
    }

    public function testResendingRepairsARequestThatStillHasTheInitialStatus(): void
    {
        // Item gravado mas status não (o legado, sem transação, podia deixar isso): o reenvio completa o aceite.
        $this->store->accepted[] = ['request' => FoodsStore::REQUEST_ID, 'food' => FoodsStore::FOOD_A, 'farmer' => FoodsStore::FARMER_1, 'amount' => 10.0, 'unit' => 'Kg'];

        $result = $this->service->handle($this->input(), $this->machine);

        self::assertFalse($result->itemRecorded);
        self::assertSame(FoodRequestStatus::Accepted->value, $this->store->status());
        self::assertCount(1, $this->store->accepted);
    }

    public function testAnotherFarmerOrAnotherFoodIsANewAcceptance(): void
    {
        $this->service->handle($this->input(), $this->machine);
        $otherFarmer = $this->service->handle($this->input(cpf: FoodsStore::CPF_2), $this->machine);
        $otherFood = $this->service->handle($this->input(food: FoodsStore::FOOD_B), $this->machine);

        self::assertTrue($otherFarmer->itemRecorded);
        self::assertTrue($otherFood->itemRecorded);
        self::assertCount(3, $this->store->accepted);
    }

    public function testAFailureToSaveTheItemIsABusinessErrorAndLeavesTheStatusAlone(): void
    {
        $this->store->failAcceptedSave = true;

        try {
            $this->service->handle($this->input(), $this->machine);
            self::fail('Era esperado BusinessRuleException.');
        } catch (BusinessRuleException $exception) {
            self::assertSame('Não foi possível registrar que o alimento foi aceito', $exception->getMessage());
        }

        self::assertSame([], $this->store->accepted);
        self::assertSame(FoodRequestStatus::Sent->value, $this->store->status());
        self::assertSame(1, $this->transactions->rolledBack);
    }

    public function testAFailureToSaveTheStatusRollsTheAcceptedItemBack(): void
    {
        // Antes o item ficava gravado e a resposta era de erro (estado parcial): agora é tudo ou nada.
        $this->store->statusErrors = ['status' => ['Status inválido.']];

        try {
            $this->service->handle($this->input(), $this->machine);
            self::fail('Era esperado ValidationFailedException.');
        } catch (ValidationFailedException $exception) {
            self::assertSame('Não foi possível modificar o status da solicitação', $exception->getMessage());
            self::assertSame(['status' => ['Status inválido.']], $exception->errors());
        }

        self::assertSame([], $this->store->accepted, 'O item aceito não pode ficar gravado sem o status.');
        self::assertSame(FoodRequestStatus::Sent->value, $this->store->status());
        self::assertSame(1, $this->transactions->rolledBack);
    }
}
