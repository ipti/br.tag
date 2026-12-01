<?php

declare(strict_types=1);

namespace Tag\Shared\Auth;

use Users;

use function is_string;

/**
 * O que a sessão web guarda sobre quem fez login (estado `loginInfos` do `user`).
 *
 * Substitui o registro `Users` inteiro, que levava o hash da senha para dentro da sessão serializada. Aqui só há o
 * que o sistema lê hoje de `Yii::app()->user->loginInfos`: `id`, `username` e `name`.
 *
 * **Não é `readonly` de propósito.** O código legado passa `Yii::app()->user->loginInfos->id` direto a
 * `CDbCommand::bindParam()`, que recebe o valor por referência; uma propriedade `readonly` não pode ser passada por
 * referência e o PHP lança `Error: Cannot modify readonly property`. Com o registro `Users` isso funcionava porque o
 * `id` vinha do `__get` do ActiveRecord. O objeto é tratado como imutável por convenção: ninguém escreve nele.
 */
final class LoginInfo
{
    /**
     * @param int|string $id       `users.id`, no mesmo tipo em que o registro devolve (o PDO pode entregar texto); o
     *                             tipo não é convertido para não mudar as comparações estritas do código legado
     * @param string     $username `users.username`
     * @param string     $name     `users.name`
     */
    public function __construct(
        public int|string $id,
        public string $username,
        public string $name,
    ) {
    }

    public static function fromRecord(Users $record): self
    {
        /** @var int|string $id */
        $id = $record->getAttribute('id');
        $username = $record->getAttribute('username');
        $name = $record->getAttribute('name');

        return new self(
            $id,
            is_string($username) ? $username : '',
            is_string($name) ? $name : '',
        );
    }
}
