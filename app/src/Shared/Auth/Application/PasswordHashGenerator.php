<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\Application;

/**
 * Gerador de hash bcrypt usado no upgrade transparente de hashes MD5 legados.
 */
interface PasswordHashGenerator
{
    public function hash(string $plainPassword): string;
}
