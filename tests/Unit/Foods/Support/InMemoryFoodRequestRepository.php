<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Foods\Support;

use Tag\Foods\Domain\FoodRequestData;
use Tag\Foods\Domain\FoodRequestStatus;
use Tag\Foods\Infrastructure\Yii\FoodRequestRepository;

final class InMemoryFoodRequestRepository extends FoodRequestRepository
{
    public function __construct(private readonly FoodsStore $store)
    {
    }

    public function findByReferenceId(string $referenceId): ?FoodRequestData
    {
        return $this->store->requests[$referenceId] ?? null;
    }

    public function findSchoolIneps(int $requestId): array
    {
        return $this->store->requestSchools[$requestId] ?? [];
    }

    public function updateStatus(int $requestId, FoodRequestStatus $status): array
    {
        if ($this->store->statusErrors !== []) {
            return $this->store->statusErrors;
        }

        foreach ($this->store->requests as $reference => $request) {
            if ($request->id === $requestId) {
                $this->store->requests[$reference] = new FoodRequestData($request->id, $request->referenceId, $status->value);
                $this->store->log[] = 'status:' . $status->value;
            }
        }

        return [];
    }
}
