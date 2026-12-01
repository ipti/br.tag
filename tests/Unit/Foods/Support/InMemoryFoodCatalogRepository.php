<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Foods\Support;

use Tag\Foods\Infrastructure\Yii\FoodCatalogRepository;

use function in_array;

final class InMemoryFoodCatalogRepository extends FoodCatalogRepository
{
    public function __construct(private readonly FoodsStore $store)
    {
    }

    public function exists(int $foodId): bool
    {
        return in_array($foodId, $this->store->foods, true);
    }
}
