<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\Domain;

/**
 * Projeção mínima de `users` lida pelo repositório para autenticação por senha (sem ActiveRecord).
 */
final readonly class UserPasswordRecord
{
    public function __construct(
        public int $id,
        public string $username,
        public string $name,
        public string $passwordHash,
        public bool $active,
    ) {
    }
}
