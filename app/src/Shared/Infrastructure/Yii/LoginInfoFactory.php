<?php

declare(strict_types=1);

namespace Tag\Shared\Infrastructure\Yii;

use Tag\Shared\Auth\LoginInfo;
use Users;

use function is_string;

/**
 * Monta o `LoginInfo` a partir do registro `Users` (ActiveRecord legado).
 *
 * Fica aqui, e não no `LoginInfo`, para o pacote `Shared/Auth` não depender do ActiveRecord.
 */
final class LoginInfoFactory
{
    public static function fromRecord(Users $record): LoginInfo
    {
        /** @var int|string $id */
        $id = $record->getAttribute('id');
        $username = $record->getAttribute('username');
        $name = $record->getAttribute('name');

        return new LoginInfo(
            $id,
            is_string($username) ? $username : '',
            is_string($name) ? $name : '',
        );
    }
}
