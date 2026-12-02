<?php

declare(strict_types=1);

namespace Tag\Foods\Application;

/**
 * Entrada de `AuthorizeFoodRequestAccessService`.
 */
final readonly class AuthorizeFoodRequestAccessInput
{
    /**
     * @param list<string>|null $allowedSchools `null` = todas as escolas do tenant; lista = postura fail-closed
     */
    public function __construct(
        public string $requestReferenceId,
        public ?array $allowedSchools,
    ) {
    }
}
