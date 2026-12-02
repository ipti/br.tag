<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\ApiClient;

/**
 * Retorno único da criação de um cliente M2M: `$rawSecret` só existe aqui e nunca é gravado em claro.
 */
final readonly class CreatedApiClient
{
    public function __construct(
        public ApiClientSummary $client,
        public string $rawSecret,
    ) {
    }
}
