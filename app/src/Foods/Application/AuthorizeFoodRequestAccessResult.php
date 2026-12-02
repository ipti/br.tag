<?php

declare(strict_types=1);

namespace Tag\Foods\Application;

use Tag\Foods\Domain\FoodRequestData;

/**
 * Saída de `AuthorizeFoodRequestAccessService`: confirma o acesso e devolve o snapshot da solicitação.
 */
final readonly class AuthorizeFoodRequestAccessResult
{
    public function __construct(
        public FoodRequestData $request,
    ) {
    }
}
