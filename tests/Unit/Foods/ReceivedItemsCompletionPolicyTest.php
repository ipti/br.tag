<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Foods;

use PHPUnit\Framework\TestCase;
use Tag\Foods\Domain\FoodQuantity;
use Tag\Foods\Domain\ReceivedItemsCompletionPolicy;

final class ReceivedItemsCompletionPolicyTest extends TestCase
{
    private ReceivedItemsCompletionPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new ReceivedItemsCompletionPolicy();
    }

    public function testIsNeverCompleteWithoutRequestedItems(): void
    {
        self::assertFalse($this->policy->isComplete([], []));
        self::assertFalse($this->policy->isComplete([], [new FoodQuantity(1, 'Kg', 5.0)]));
    }

    public function testIsNotCompleteWhenNothingWasReceived(): void
    {
        self::assertFalse($this->policy->isComplete([new FoodQuantity(1, 'Kg', 10.0)], []));
    }

    public function testIsCompleteWhenEveryRequestedItemWasReceivedInFull(): void
    {
        $requested = [new FoodQuantity(1, 'Kg', 10.0), new FoodQuantity(2, 'unidade', 5.0)];
        $received = [new FoodQuantity(1, 'Kg', 10.0), new FoodQuantity(2, 'unidade', 5.0)];

        self::assertTrue($this->policy->isComplete($requested, $received));
    }

    public function testASmallerAmountInTheSameUnitKeepsTheRequestOpen(): void
    {
        // O defeito do legado: o `&&` entre quantidade e unidade finalizava aqui (golden master received_03).
        $requested = [new FoodQuantity(1, 'Kg', 10.0), new FoodQuantity(2, 'unidade', 5.0)];
        $received = [new FoodQuantity(1, 'Kg', 10.0), new FoodQuantity(2, 'unidade', 2.0)];

        self::assertFalse($this->policy->isComplete($requested, $received));
    }

    public function testSeveralDeliveriesOfTheSameFoodAreSummed(): void
    {
        $requested = [new FoodQuantity(1, 'Kg', 10.0)];

        self::assertFalse($this->policy->isComplete($requested, [new FoodQuantity(1, 'Kg', 4.0), new FoodQuantity(1, 'Kg', 5.0)]));
        self::assertTrue($this->policy->isComplete($requested, [new FoodQuantity(1, 'Kg', 4.0), new FoodQuantity(1, 'Kg', 6.0)]));
    }

    public function testReceivingMoreThanRequestedDoesNotBlock(): void
    {
        self::assertTrue($this->policy->isComplete([new FoodQuantity(1, 'Kg', 10.0)], [new FoodQuantity(1, 'Kg', 12.5)]));
    }

    public function testADifferentUnitDoesNotSumWithTheRequestedOne(): void
    {
        // 10 `g` não cobrem 10 `Kg` pedidos, nem em quantidade nem em unidade.
        self::assertFalse($this->policy->isComplete([new FoodQuantity(1, 'Kg', 10.0)], [new FoodQuantity(1, 'g', 10.0)]));
        self::assertFalse($this->policy->isComplete([new FoodQuantity(1, 'Kg', 10.0)], [new FoodQuantity(1, 'g', 20000.0)]));
    }

    public function testAFoodThatWasNotRequestedIsIgnored(): void
    {
        $requested = [new FoodQuantity(1, 'Kg', 10.0)];

        self::assertFalse($this->policy->isComplete($requested, [new FoodQuantity(99, 'Kg', 100.0)]));
        self::assertTrue($this->policy->isComplete($requested, [new FoodQuantity(99, 'Kg', 100.0), new FoodQuantity(1, 'Kg', 10.0)]));
    }

    public function testTheSameFoodRequestedTwiceInTheSameUnitIsSummed(): void
    {
        $requested = [new FoodQuantity(1, 'Kg', 6.0), new FoodQuantity(1, 'Kg', 4.0)];

        self::assertFalse($this->policy->isComplete($requested, [new FoodQuantity(1, 'Kg', 6.0)]));
        self::assertTrue($this->policy->isComplete($requested, [new FoodQuantity(1, 'Kg', 10.0)]));
    }

    public function testTheSameFoodRequestedInTwoUnitsNeedsBothUnits(): void
    {
        $requested = [new FoodQuantity(1, 'Kg', 2.0), new FoodQuantity(1, 'unidade', 3.0)];

        self::assertFalse($this->policy->isComplete($requested, [new FoodQuantity(1, 'Kg', 2.0)]));
        self::assertTrue($this->policy->isComplete($requested, [new FoodQuantity(1, 'Kg', 2.0), new FoodQuantity(1, 'unidade', 3.0)]));
    }

    public function testFloatingPointSumsWithinTheToleranceCount(): void
    {
        // 0.1 + 0.7 = 0.7999999999999999 em ponto flutuante, mas é 0.8.
        self::assertTrue($this->policy->isComplete([new FoodQuantity(1, 'Kg', 0.8)], [new FoodQuantity(1, 'Kg', 0.1), new FoodQuantity(1, 'Kg', 0.7)]));
        // Uma diferença real, acima da tolerância, mantém aberto.
        self::assertFalse($this->policy->isComplete([new FoodQuantity(1, 'Kg', 0.8)], [new FoodQuantity(1, 'Kg', 0.1), new FoodQuantity(1, 'Kg', 0.69)]));
    }
}
