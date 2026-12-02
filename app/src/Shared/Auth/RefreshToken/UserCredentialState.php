<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\RefreshToken;

/**
 * Estado atual das credenciais do usuário em `users`, usado para detectar troca de senha ou desativação.
 */
final readonly class UserCredentialState
{
    public function __construct(
        public int $userId,
        public bool $active,
        public string $passwordHash,
    ) {
    }
}
