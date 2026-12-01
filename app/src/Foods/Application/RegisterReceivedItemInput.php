<?php

declare(strict_types=1);

namespace Tag\Foods\Application;

use Tag\Shared\Exception\ValidationFailedException;

/**
 * Entrada de `RegisterReceivedItemService`: o agricultor entregou uma quantidade de um alimento de uma solicitação.
 *
 * Os nomes dos campos do `fromArray()` são os do POST do br-nham (`requestId`, `foodId`, `farmerCpf`, `amount`,
 * `measurementUnit`).
 */
final readonly class RegisterReceivedItemInput
{
    public function __construct(
        public string $requestReferenceId,
        public int $foodId,
        public string $farmerCpf,
        public float $amount,
        public string $measurementUnit,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @throws ValidationFailedException
     */
    public static function fromArray(array $data): self
    {
        $payload = ItemPayloadParser::parse($data);

        return new self(
            $payload['requestReferenceId'],
            $payload['foodId'],
            $payload['farmerCpf'],
            $payload['amount'],
            $payload['measurementUnit'],
        );
    }
}
