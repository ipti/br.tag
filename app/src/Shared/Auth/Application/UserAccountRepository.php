<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\Application;

use Tag\Shared\Auth\Domain\UserPasswordRecord;
use Tag\Shared\Auth\SchoolRef;

/**
 * Contrato de leitura/atualização de contas de usuário e escolas permitidas para autenticação (sem ActiveRecord).
 */
interface UserAccountRepository
{
    public function findByUsername(string $username): ?UserPasswordRecord;

    public function findById(int $userId): ?UserPasswordRecord;

    public function updatePasswordHash(int $userId, string $bcryptHash): void;

    /**
     * @return list<string>
     */
    public function findRoles(int $userId): array;

    /**
     * @return list<SchoolRef>
     */
    public function findActiveSchools(): array;

    /**
     * @return list<SchoolRef>
     */
    public function findUserSchools(int $userId): array;
}
