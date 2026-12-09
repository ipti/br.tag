<?php

declare(strict_types=1);

namespace Tag\Shared\Auth\Infrastructure\Yii;

use CDbConnection;
use IAuthManager;
use Tag\Shared\Auth\Application\UserAccountRepository;
use Tag\Shared\Auth\Domain\UserPasswordRecord;
use Tag\Shared\Auth\SchoolRef;
use Tag\Shared\Auth\SqlRowMapper;
use Yii;

use function in_array;
use function is_array;

/**
 * Repositório Yii (`CDbConnection`) para leitura de contas `users`, papéis `auth_assignment` e escolas permitidas.
 */
final class YiiUserAccountRepository implements UserAccountRepository
{
    public function __construct(private readonly ?CDbConnection $connection = null)
    {
    }

    public function findByUsername(string $username): ?UserPasswordRecord
    {
        $row = $this->db()
            ->createCommand('SELECT id, username, name, password, active FROM users WHERE username = :username LIMIT 1')
            ->queryRow(true, [':username' => $username]);

        return is_array($row) ? self::hydrateUser($row) : null;
    }

    public function findById(int $userId): ?UserPasswordRecord
    {
        $row = $this->db()
            ->createCommand('SELECT id, username, name, password, active FROM users WHERE id = :id LIMIT 1')
            ->queryRow(true, [':id' => $userId]);

        return is_array($row) ? self::hydrateUser($row) : null;
    }

    public function updatePasswordHash(int $userId, string $bcryptHash): void
    {
        $this->db()->createCommand()->update(
            'users',
            ['password' => $bcryptHash],
            'id = :id',
            [':id' => $userId],
        );
    }

    public function findRoles(int $userId): array
    {
        $rows = $this->db()
            ->createCommand('SELECT itemname FROM auth_assignment WHERE userid = :uid ORDER BY itemname ASC')
            ->queryAll(true, [':uid' => (string) $userId]);

        $roles = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $name = SqlRowMapper::asString($row['itemname'] ?? '');
                if ($name !== '') {
                    $roles[] = $name;
                }
            }
        }

        // Consulta também a hierarquia de `auth_item_child` via `authManager->checkAccess` para os papéis do TAG.
        $knownRoles = [
            'superuser',
            'admin',
            'manager',
            'reader',
            'coordinator',
            'instructor',
            'guardian',
            'nutritionist',
            'foodServiceWorker',
        ];
        $authManager = Yii::app()->getComponent('authManager');
        if ($authManager instanceof IAuthManager) {
            foreach ($knownRoles as $role) {
                if (!in_array($role, $roles, true) && $authManager->checkAccess($role, $userId)) {
                    $roles[] = $role;
                }
            }
        }

        return $roles;
    }

    public function findActiveSchools(): array
    {
        $rows = $this->db()
            ->createCommand("SELECT inep_id, name FROM school_identification WHERE situation = '1' ORDER BY name ASC")
            ->queryAll(true);

        return self::hydrateSchools($rows);
    }

    public function findUserSchools(int $userId): array
    {
        $rows = $this->db()
            ->createCommand(
                'SELECT s.inep_id, s.name '
                . 'FROM users_school us '
                . 'INNER JOIN school_identification s ON s.inep_id = us.school_fk '
                . 'WHERE us.user_fk = :uid '
                . 'ORDER BY us.id ASC',
            )
            ->queryAll(true, [':uid' => $userId]);

        return self::hydrateSchools($rows);
    }

    /**
     * @param array<mixed, mixed> $row
     */
    private static function hydrateUser(array $row): UserPasswordRecord
    {
        return new UserPasswordRecord(
            id: SqlRowMapper::asInt($row['id'] ?? null),
            username: SqlRowMapper::asString($row['username'] ?? null),
            name: SqlRowMapper::asString($row['name'] ?? null),
            passwordHash: SqlRowMapper::asString($row['password'] ?? null),
            active: SqlRowMapper::asInt($row['active'] ?? 0) === 1,
        );
    }

    /**
     * @param array<mixed> $rows
     *
     * @return list<SchoolRef>
     */
    private static function hydrateSchools(array $rows): array
    {
        $schools = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $schools[] = new SchoolRef(
                    inep: SqlRowMapper::asString($row['inep_id'] ?? null),
                    name: SqlRowMapper::asString($row['name'] ?? null),
                );
            }
        }

        return $schools;
    }

    private function db(): CDbConnection
    {
        return $this->connection ?? Yii::app()->getDb();
    }
}
