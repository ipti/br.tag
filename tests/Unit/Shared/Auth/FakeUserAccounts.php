<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Auth;

use Tag\Shared\Auth\Application\UserAccountRepository;
use Tag\Shared\Auth\Domain\UserPasswordRecord;
use Tag\Shared\Auth\SchoolRef;

final class FakeUserAccounts implements UserAccountRepository
{
    public int $updates = 0;

    /** @var array<int, list<string>> */
    public array $roles = [];

    /** @var array<int, list<SchoolRef>> */
    public array $schoolsByUser = [];

    /** @var list<SchoolRef> */
    public array $activeSchools = [];

    /** @var array<int, UserPasswordRecord> */
    private array $users = [];

    public function addUser(UserPasswordRecord $record): void
    {
        $this->users[$record->id] = $record;
    }

    public function hashOf(int $userId): string
    {
        return $this->users[$userId]->passwordHash;
    }

    public function findByUsername(string $username): ?UserPasswordRecord
    {
        foreach ($this->users as $user) {
            if ($user->username === $username) {
                return $user;
            }
        }

        return null;
    }

    public function findById(int $userId): ?UserPasswordRecord
    {
        return $this->users[$userId] ?? null;
    }

    public function updatePasswordHash(int $userId, string $bcryptHash): void
    {
        $old = $this->users[$userId];
        $this->users[$userId] = new UserPasswordRecord($old->id, $old->username, $old->name, $bcryptHash, $old->active);
        ++$this->updates;
    }

    public function findRoles(int $userId): array
    {
        return $this->roles[$userId] ?? [];
    }

    public function findActiveSchools(): array
    {
        return $this->activeSchools;
    }

    public function findUserSchools(int $userId): array
    {
        return $this->schoolsByUser[$userId] ?? [];
    }
}
