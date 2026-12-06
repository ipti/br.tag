<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Shared\Auth;

use Tag\Shared\Auth\LoginInfo;
use Tag\Shared\Auth\SchoolRef;
use Tag\Tests\Support\IntegrationTestCase;
use UserIdentity;

use function array_map;
use function gmdate;
use function password_verify;
use function sprintf;
use function str_starts_with;

/**
 * Login web (`UserIdentity`) delegando ao `PasswordAuthenticator` (R4-API-01): mesmos estados de sessão de antes,
 * upgrade MD5 para bcrypt só para usuário ativo e herança de papéis irrestritos. Tudo dentro de transação desfeita.
 */
final class UserIdentityPasswordTest extends IntegrationTestCase
{
    private const string SCHOOL_A = '28991101';

    private const string SCHOOL_B = '28991102';

    private const string LEGACY_MD5_SENHA_ANTIGA = '8a80103544e66e814f32b67e51fa23a9';

    private const string LEGACY_MD5_SENHA = 'e8d95a51f3af4a3b134bf6bb680a213a';

    private const string LEGACY_MD5_CERTA = 'a03912654768070eaa91cc52656a8c3e';

    public function testActiveUserWithMd5HashLogsInAndTheHashIsUpgradedToBcrypt(): void
    {
        $userId = $this->createUser('r4_md5_ativo', self::LEGACY_MD5_SENHA_ANTIGA, true);
        $this->linkSchool($userId, self::SCHOOL_B, 'Escola B');
        $this->linkSchool($userId, self::SCHOOL_A, 'Escola A');

        $identity = new UserIdentity('r4_md5_ativo', 'senha-antiga');

        self::assertTrue($identity->authenticate());
        self::assertSame(UserIdentity::ERROR_NONE, $identity->errorCode);

        $stored = $this->storedHash($userId);
        self::assertFalse(str_starts_with($stored, self::LEGACY_MD5_SENHA_ANTIGA));
        self::assertTrue(password_verify('senha-antiga', $stored));
        self::assertTrue(str_starts_with($stored, '$2y$10$'));

        $login = $identity->getState('loginInfos');
        self::assertInstanceOf(LoginInfo::class, $login);
        self::assertSame($userId, $login->id);
        self::assertSame('r4_md5_ativo', $login->username);
        self::assertTrue($identity->getState('hardfoot'));
        self::assertSame('2.10.1', $identity->getState('version'));

        $schools = $identity->getState('usersSchools');
        self::assertIsArray($schools);
        self::assertSame(
            [self::SCHOOL_B, self::SCHOOL_A],
            array_map(static fn (SchoolRef $school): string => $school->inep, $schools),
            'A ordem das escolas segue o vínculo (a primeira é a escola inicial), como antes.',
        );
        self::assertSame(self::SCHOOL_B, $identity->getState('school'));
    }

    public function testInactiveUserNeverLogsInAndTheMd5HashIsNotRewritten(): void
    {
        $userId = $this->createUser('r4_md5_inativo', self::LEGACY_MD5_SENHA, false);

        $identity = new UserIdentity('r4_md5_inativo', 'senha');

        self::assertFalse($identity->authenticate());
        self::assertSame(self::LEGACY_MD5_SENHA, $this->storedHash($userId));
    }

    public function testWrongPasswordFailsForMd5AndBcryptWithoutTouchingTheHash(): void
    {
        $md5UserId = $this->createUser('r4_md5_errada', self::LEGACY_MD5_CERTA, true);
        $bcrypt = password_hash('certa', PASSWORD_BCRYPT, ['cost' => 4]);
        $bcryptUserId = $this->createUser('r4_bcrypt_errada', $bcrypt, true);

        self::assertFalse((new UserIdentity('r4_md5_errada', 'errada'))->authenticate());
        self::assertFalse((new UserIdentity('r4_bcrypt_errada', 'errada'))->authenticate());

        self::assertSame(self::LEGACY_MD5_CERTA, $this->storedHash($md5UserId));
        self::assertSame($bcrypt, $this->storedHash($bcryptUserId));
    }

    public function testUnrestrictedRoleSeesEveryActiveSchoolOrderedByName(): void
    {
        $this->ensureSchool(self::SCHOOL_B, 'AAA Escola Ativa B');
        $this->ensureSchool(self::SCHOOL_A, 'AAA Escola Ativa A');
        $this->ensureRole('admin');
        $userId = $this->createUser('r4_admin', password_hash('adm', PASSWORD_BCRYPT, ['cost' => 4]), true);
        $this->assignRole($userId, 'admin');

        $identity = new UserIdentity('r4_admin', 'adm');

        self::assertTrue($identity->authenticate());
        self::assertFalse($identity->getState('hardfoot'));

        $expected = $this->db()
            ->createCommand("SELECT inep_id FROM school_identification WHERE situation = '1' ORDER BY name")
            ->queryColumn();
        $schools = $identity->getState('usersSchools');
        self::assertIsArray($schools);
        self::assertSame(
            $expected,
            array_map(static fn (SchoolRef $school): string => $school->inep, $schools),
        );
        self::assertSame($expected[0], $identity->getState('school'));
    }

    public function testAnUnrestrictedRoleInheritedThroughTheRbacHierarchyAlsoCounts(): void
    {
        $this->ensureRole('admin');
        $this->ensureRole('r4_papel_pai');
        $this->db()->createCommand()->insert('auth_item_child', ['parent' => 'r4_papel_pai', 'child' => 'admin']);
        $userId = $this->createUser('r4_herdeiro', password_hash('h', PASSWORD_BCRYPT, ['cost' => 4]), true);
        $this->assignRole($userId, 'r4_papel_pai');

        $identity = new UserIdentity('r4_herdeiro', 'h');

        self::assertTrue($identity->authenticate());
        self::assertFalse($identity->getState('hardfoot'));
    }

    public function testRestrictedUserWithoutSchoolsKeepsANullSchool(): void
    {
        $this->createUser('r4_sem_escola', password_hash('s', PASSWORD_BCRYPT, ['cost' => 4]), true);

        $identity = new UserIdentity('r4_sem_escola', 's');

        self::assertTrue($identity->authenticate());
        self::assertTrue($identity->getState('hardfoot'));
        self::assertNull($identity->getState('school'));
        self::assertSame([], $identity->getState('usersSchools'));
    }

    private function createUser(string $username, string $passwordHash, bool $active): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $db = $this->db();
        $db->createCommand()->insert('users', [
            'name' => 'Teste ' . $username,
            'username' => $username,
            'password' => $passwordHash,
            'active' => $active ? 1 : 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $db->getLastInsertID();
    }

    private function storedHash(int $userId): string
    {
        return (string) $this->db()->createCommand('SELECT password FROM users WHERE id = :id')->queryScalar([':id' => $userId]);
    }

    private function linkSchool(int $userId, string $inep, string $name): void
    {
        $this->ensureSchool($inep, $name);
        $this->db()->createCommand()->insert('users_school', ['user_fk' => $userId, 'school_fk' => $inep]);
    }

    private function ensureRole(string $name): void
    {
        $db = $this->db();
        $exists = $db->createCommand('SELECT 1 FROM auth_item WHERE name = :name')->queryScalar([':name' => $name]);
        if ($exists === false) {
            $db->createCommand()->insert('auth_item', ['name' => $name, 'type' => 2]);
        }
    }

    private function assignRole(int $userId, string $role): void
    {
        $this->db()->createCommand()->insert('auth_assignment', ['itemname' => $role, 'userid' => (string) $userId]);
    }

    private function ensureSchool(string $inep, string $name): void
    {
        $db = $this->db();
        $exists = $db->createCommand('SELECT 1 FROM school_identification WHERE inep_id = :inep')->queryScalar([':inep' => $inep]);
        if ($exists !== false) {
            return;
        }

        $district = $db->createCommand('SELECT id, edcenso_city_fk FROM edcenso_district LIMIT 1')->queryRow();
        self::assertIsArray($district, sprintf('Sem distrito no banco de teste para criar a escola %s.', $inep));
        $ufId = $db->createCommand('SELECT edcenso_uf_fk FROM edcenso_city WHERE id = :id')->queryScalar([':id' => $district['edcenso_city_fk']]);

        $db->createCommand()->insert('school_identification', [
            'inep_id' => $inep,
            'name' => $name,
            'cep' => '49000000',
            'address' => 'Rua Auth Teste, 10',
            'edcenso_uf_fk' => (int) $ufId,
            'edcenso_city_fk' => (int) $district['edcenso_city_fk'],
            'edcenso_district_fk' => (int) $district['id'],
            'administrative_dependence' => 3,
            'location' => 1,
            'situation' => '1',
        ]);
    }
}
