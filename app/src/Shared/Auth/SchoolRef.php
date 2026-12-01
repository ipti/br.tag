<?php

declare(strict_types=1);

namespace Tag\Shared\Auth;

/**
 * Uma escola a que o usuário da sessão tem acesso (estado `usersSchools` do `user`).
 *
 * Substitui os registros do ActiveRecord (`SchoolIdentification` e `UsersSchool`) que ficavam serializados na
 * sessão: eles carregavam todos os atributos do registro, ficavam desatualizados até o próximo login e prendiam a
 * sessão aos nomes de classe do legado. O código só lê o INEP e o nome.
 *
 * Imutável: as propriedades são `readonly`. Ninguém passa estes valores por referência, ao contrário do `LoginInfo`.
 */
final class SchoolRef
{
    /**
     * @param string $inep `school_identification.inep_id`, sempre como texto: o `ChangeSchool` compara com `===` o que
     *                     veio do POST
     * @param string $name `school_identification.name`
     */
    public function __construct(
        public readonly string $inep,
        public readonly string $name,
    ) {
    }
}
