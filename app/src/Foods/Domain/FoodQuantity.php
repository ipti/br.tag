<?php

declare(strict_types=1);

namespace Tag\Foods\Domain;

/**
 * Uma quantidade de um alimento numa unidade de medida: o que a solicitação pede (`food_request_item`) ou o que o
 * agricultor entregou (`food_request_item_received`).
 */
final readonly class FoodQuantity
{
    public function __construct(
        public int $foodId,
        public string $measurementUnit,
        public float $amount,
    ) {
    }
}
