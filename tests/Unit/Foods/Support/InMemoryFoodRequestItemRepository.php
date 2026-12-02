<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Foods\Support;

use Tag\Foods\Domain\FoodQuantity;
use Tag\Foods\Infrastructure\Yii\FoodRequestItemRepository;

use function count;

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

    public function findAcceptedId(int $requestId, int $foodId, int $farmerId): ?int
    {
        foreach ($this->store->accepted as $index => $row) {
            if ($row['request'] === $requestId && $row['food'] === $foodId && $row['farmer'] === $farmerId) {
                return $index + 1;
            }
        }

        return null;
    }

    public function saveAcceptedReturningId(int $requestId, int $foodId, int $farmerId, float $amount, string $measurementUnit): ?int
    {
        if ($this->store->failAcceptedSave) {
            return null;
        }

        $this->store->accepted[] = [
            'request' => $requestId,
            'food' => $foodId,
            'farmer' => $farmerId,
            'amount' => $amount,
            'unit' => $measurementUnit,
        ];

        return count($this->store->accepted);
    }

    public function saveReceivedReturningId(int $requestId, int $foodId, int $farmerId, float $amount, string $measurementUnit): ?int
    {
        if ($this->store->failReceivedSave) {
            return null;
        }

        $this->store->received[] = [
            'request' => $requestId,
            'food' => $foodId,
            'farmer' => $farmerId,
            'amount' => $amount,
            'unit' => $measurementUnit,
        ];

        return count($this->store->received);
    }
}
