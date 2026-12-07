<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Auth;

use Tag\Shared\Auth\Application\PasswordHashGenerator;

use function password_hash;

use const PASSWORD_BCRYPT;

final class FakeHasher implements PasswordHashGenerator
{
    public function hash(string $plainPassword): string
    {
        return password_hash($plainPassword, PASSWORD_BCRYPT, ['cost' => 4]);
    }
}
