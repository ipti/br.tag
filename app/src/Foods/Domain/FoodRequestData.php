<?php

declare(strict_types=1);

namespace Tag\Foods\Domain;

/**
 * A solicitação de alimentos (`food_request`) como o service a enxerga: sem ActiveRecord.
 */
final readonly class FoodRequestData
{
    public function __construct(
        public int $id,
        public string $referenceId,
        public string $status,
    ) {
    }
}
