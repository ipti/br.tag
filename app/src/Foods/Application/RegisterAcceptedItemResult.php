<?php

declare(strict_types=1);

namespace Tag\Foods\Application;

use Tag\Foods\Domain\FoodRequestStatus;

/**
 * Resultado do aceite: se um item novo foi gravado (`false` no reenvio do mesmo aceite) e o status em que a
 * solicitação ficou.
 */
final readonly class RegisterAcceptedItemResult
{
    public function __construct(
        public bool $itemRecorded,
        public FoodRequestStatus $requestStatus,
        public int $itemId = 0,
    ) {
    }
}
