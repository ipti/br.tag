<?php

declare(strict_types=1);

namespace Tag\Foods\Application;

/**
 * Resultado do recebimento: se este item completou a solicitação (e ela foi finalizada).
 */
final readonly class RegisterReceivedItemResult
{
    public function __construct(
        public bool $requestFinished,
        public int $itemId = 0,
        public string $requestStatus = '',
    ) {
    }
}
