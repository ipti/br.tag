<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Foods\Support;

use Tag\Foods\Domain\FoodQuantity;
use Tag\Foods\Infrastructure\Yii\FoodRequestItemRepository;

final class InMemoryFoodRequestItemRepository extends FoodRequestItemRepository
{
    public function __construct(private readonly FoodsStore $store)
    {
    }

    public function findRequested(int $requestId): array
    {
        return $this->store->requested[$requestId] ?? [];
    }

    public function findReceived(int $requestId): array
    {
        $quantities = [];
        foreach ($this->store->received as $row) {
            if ($row['request'] === $requestId) {
                $quantities[] = new FoodQuantity($row['food'], $row['unit'], $row['amount']);
            }
        }

        return $quantities;
    }

    public function acceptedExists(int $requestId, int $foodId, int $farmerId): bool
    {
        foreach ($this->store->accepted as $row) {
            if ($row['request'] === $requestId && $row['food'] === $foodId && $row['farmer'] === $farmerId) {
                return true;
            }
        }

        return false;
    }

    public function saveAccepted(int $requestId, int $foodId, int $farmerId, float $amount, string $measurementUnit): bool
    {
        if ($this->store->failAcceptedSave) {
            return false;
        }

        $this->store->accepted[] = ['request' => $requestId, 'food' => $foodId, 'farmer' => $farmerId, 'amount' => $amount, 'unit' => $measurementUnit];

        return true;
    }

    public function saveReceived(int $requestId, int $foodId, int $farmerId, float $amount, string $measurementUnit): bool
    {
        if ($this->store->failReceivedSave) {
            return false;
        }

        $this->store->received[] = ['request' => $requestId, 'food' => $foodId, 'farmer' => $farmerId, 'amount' => $amount, 'unit' => $measurementUnit];

        return true;
    }
}
