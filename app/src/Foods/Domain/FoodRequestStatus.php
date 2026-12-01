<?php

declare(strict_types=1);

namespace Tag\Foods\Domain;

/**
 * Os valores de `food_request.status` que o fluxo do br-nham (agricultor) usa.
 */
enum FoodRequestStatus: string
{
    case Sent = 'Enviada para agricultores';
    case Accepted = 'Aceita por agricultor';
    case Finished = 'Finalizada';
}
