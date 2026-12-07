<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\Application;

use function password_hash;

use const PASSWORD_BCRYPT;

/**
 * Implementação padrão de hash bcrypt (custo 10, compatível com `PasswordHasher::bcriptHash`).
 */
final class BcryptPasswordHashGenerator implements PasswordHashGenerator
{
    private const int BCRYPT_COST = 10;

    public function hash(string $plainPassword): string
    {
        return password_hash($plainPassword, PASSWORD_BCRYPT, ['cost' => self::BCRYPT_COST]);
    }
}
