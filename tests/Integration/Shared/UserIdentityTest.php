<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Shared;

use Tag\Tests\Support\IntegrationTestCase;
use UserIdentity;

/**
 * Login com usuário que não existe (R2-SEC-04): antes, `authenticate()` lia `$record->password` com `$record` nulo e o
 * login dava erro do PHP em vez de "usuário inválido".
 */
final class UserIdentityTest extends IntegrationTestCase
{
    public function testAnUnknownUsernameIsInvalidAndNotAnError(): void
    {
        $identity = new UserIdentity('usuario_que_nao_existe_r2sec04', 'qualquer-senha');

        self::assertFalse($identity->authenticate());
        self::assertSame(UserIdentity::ERROR_USERNAME_INVALID, $identity->errorCode);
    }

    public function testAnEmptyUsernameIsAlsoInvalid(): void
    {
        $identity = new UserIdentity('', '');

        self::assertFalse($identity->authenticate());
        self::assertSame(UserIdentity::ERROR_USERNAME_INVALID, $identity->errorCode);
    }
}
