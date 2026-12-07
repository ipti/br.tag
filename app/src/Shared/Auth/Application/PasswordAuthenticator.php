<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\Application;

use Tag\Shared\Auth\Domain\AuthenticatedUser;
use Tag\Shared\Auth\Domain\UserPasswordRecord;

use function hash_equals;
use function in_array;
use function md5;
use function password_verify;
use function preg_match;
use function strtolower;

/**
 * Autenticador de credenciais por usuário/senha compartilhado pelo login web (`UserIdentity`) e pela API v1 (`auth/login`).
 *
 * Regras (R4-API-01):
 * - guarda explícita para usuário inexistente (`null`) e inativo (`!$record->active`) antes de ler/regravar hash;
 * - upgrade transparente de MD5 legado para bcrypt apenas para usuário ativo após conferência em tempo constante;
 * - mesmo critério de escolas permitidas e `hardfoot` (irrestritos: `admin`, `nutritionist`, `reader`, `guardian`, `superuser`).
 */
final class PasswordAuthenticator
{
    /** @var list<string> */
    public const array UNRESTRICTED_ROLES = [
        'admin',
        'nutritionist',
        'reader',
        'guardian',
        'superuser',
    ];

    private readonly PasswordHashGenerator $hasher;

    public function __construct(
        private readonly UserAccountRepository $accounts,
        ?PasswordHashGenerator $hasher = null,
    ) {
        $this->hasher = $hasher ?? new BcryptPasswordHashGenerator();
    }

    public static function isMd5Hash(string $hash): bool
    {
        return preg_match('/^[a-fA-F0-9]{32}$/', $hash) === 1;
    }

    public function authenticate(string $username, string $password): ?AuthenticatedUser
    {
        $record = $username !== '' ? $this->accounts->findByUsername($username) : null;
        if ($record === null || !$record->active) {
            return null;
        }

        $effectiveHash = $this->verifyAndUpgradePassword($record, $password);
        if ($effectiveHash === null) {
            return null;
        }

        return $this->buildAuthenticatedUser($record, $effectiveHash);
    }

    /**
     * Resolve o conjunto atual de papéis e escolas permitidas para um usuário ativo (usado em `auth/refresh` e `auth/context`).
     */
    public function resolveActiveUser(int $userId): ?AuthenticatedUser
    {
        if ($userId <= 0) {
            return null;
        }

        $record = $this->accounts->findById($userId);
        if ($record === null || !$record->active) {
            return null;
        }

        return $this->buildAuthenticatedUser($record, $record->passwordHash);
    }

    private function verifyAndUpgradePassword(UserPasswordRecord $record, string $password): ?string
    {
        if (self::isMd5Hash($record->passwordHash)) {
            // Verificação única de hash MD5 legado apenas para upgrade transparente para bcrypt (R4-API-01).
            $legacyDigest = md5($password); // NOSONAR
            if (!hash_equals(strtolower($record->passwordHash), $legacyDigest)) {
                return null;
            }

            $upgradedHash = $this->hasher->hash($password);
            $this->accounts->updatePasswordHash($record->id, $upgradedHash);

            return $upgradedHash;
        }

        return password_verify($password, $record->passwordHash) ? $record->passwordHash : null;
    }

    private function buildAuthenticatedUser(UserPasswordRecord $record, string $effectiveHash): AuthenticatedUser
    {
        $roles = $this->accounts->findRoles($record->id);
        $unrestricted = self::hasUnrestrictedRole($roles);
        $allowedSchools = $unrestricted
            ? $this->accounts->findActiveSchools()
            : $this->accounts->findUserSchools($record->id);
        $initialSchool = $allowedSchools !== [] ? $allowedSchools[0]->inep : null;

        return new AuthenticatedUser(
            id: $record->id,
            username: $record->username,
            name: $record->name,
            roles: $roles,
            allowedSchools: $allowedSchools,
            initialSchool: $initialSchool,
            hardfoot: !$unrestricted,
            passwordHash: $effectiveHash,
        );
    }

    /**
     * @param list<string> $roles
     */
    private static function hasUnrestrictedRole(array $roles): bool
    {
        foreach ($roles as $role) {
            if (in_array($role, self::UNRESTRICTED_ROLES, true)) {
                return true;
            }
        }

        return false;
    }
}
