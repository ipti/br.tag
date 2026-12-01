<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Foods\Support;

use Tag\Foods\Infrastructure\Yii\FarmerRegisterRepository;

final class InMemoryFarmerRegisterRepository extends FarmerRegisterRepository
{
    public function __construct(private readonly FoodsStore $store)
    {
    }

    public function findIdByCpf(string $cpf): ?int
    {
        return $this->store->farmers[$cpf] ?? null;
    }
}
