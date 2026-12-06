<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\Domain;

use Tag\Shared\Auth\SchoolRef;

/**
 * Resultado da autenticação de um usuário ativo pelo `PasswordAuthenticator`.
 *
 * `$passwordHash` é usado apenas internamente em `Application` para calcular o `credential_fingerprint`
 * do refresh token; nunca é exposto no JWT, em JSON nem na sessão web.
 */
final readonly class AuthenticatedUser
{
    /**
     * @param list<string>    $roles
     * @param list<SchoolRef> $allowedSchools
     */
    public function __construct(
        public int $id,
        public string $username,
        public string $name,
        public array $roles,
        public array $allowedSchools,
        public ?string $initialSchool,
        public bool $hardfoot,
        public string $passwordHash,
    ) {
    }

    public function allowsSchool(string $inep): bool
    {
        foreach ($this->allowedSchools as $school) {
            if ($school->inep === $inep) {
                return true;
            }
        }

        return false;
    }
}
