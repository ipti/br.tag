<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Shared;

use CAuthItem;
use IAuthManager;
use RuntimeException;
use SchoolIdentification;
use Tag\Shared\Auth\LoginInfo;
use Tag\Shared\Auth\SchoolRef;
use Tag\Shared\Infrastructure\Yii\WebUser;
use Tag\Tests\Support\IntegrationTestCase;
use Users;
use Yii;

use function array_map;

final class WebUserTest extends IntegrationTestCase
{
    private const USER_ID = 987002;
    private const SCHOOL_NAME = 'Escola B';

    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        parent::tearDown();
    }

    public function testTwoTenantsDoNotShareTheStatePrefix(): void
    {
        $a = new TenantWebUser('tenant-a');
        $b = new TenantWebUser('tenant-b');

        self::assertNotSame($a->getStateKeyPrefix(), $b->getStateKeyPrefix());
        self::assertSame($a->getStateKeyPrefix(), (new TenantWebUser('tenant-a'))->getStateKeyPrefix());
    }

    public function testTheDefaultTenantIsTheInstanceConstant(): void
    {
        $user = new class () extends WebUser {
            public function currentTenant(): string
            {
                return $this->tenantId();
            }
        };

        self::assertSame(INSTANCE, $user->currentTenant());
    }

    public function testASessionOpenedInOneTenantIsAGuestInTheOther(): void
    {
        $a = new TenantWebUser('tenant-a');
        $a->setState('__id', 'maria');
        $a->setState('school', '35000001');

        $b = new TenantWebUser('tenant-b');

        self::assertFalse($a->getIsGuest());
        self::assertTrue($b->getIsGuest());
        self::assertNull($b->getState('school'));
    }

    public function testACustomStatePrefixStillCarriesTheTenant(): void
    {
        $a = new TenantWebUser('tenant-a');
        $a->setStateKeyPrefix('_schoolreport');
        $b = new TenantWebUser('tenant-b');
        $b->setStateKeyPrefix('_schoolreport');

        self::assertNotSame($a->getStateKeyPrefix(), $b->getStateKeyPrefix());
    }

    public function testLoginRecordsTheTenantAndTheSessionBelongsToIt(): void
    {
        $user = new TenantWebUser('tenant-a');
        $user->setState('__id', 'maria');

        self::assertFalse($user->belongsToCurrentTenant());

        $user->fireAfterLogin();

        self::assertSame('tenant-a', $user->getState(WebUser::TENANT_STATE));
        self::assertTrue($user->belongsToCurrentTenant());
    }

    public function testATenantStateFromAnotherTenantDoesNotBelong(): void
    {
        $user = new TenantWebUser('tenant-b');
        $user->setState('__id', 'maria');
        $user->setState(WebUser::TENANT_STATE, 'tenant-a');

        self::assertFalse($user->belongsToCurrentTenant());
    }

    public function testAGuestHasNoForeignSessionToEnd(): void
    {
        $user = new TenantWebUser('tenant-a');

        self::assertFalse($user->endForeignSession());
        self::assertFalse($user->loggedOut);
    }

    public function testASessionOpenedInThisTenantIsKept(): void
    {
        $user = new TenantWebUser('tenant-a');
        $user->setState('__id', 'maria');
        $user->fireAfterLogin();

        self::assertFalse($user->endForeignSession());
        self::assertFalse($user->loggedOut);
    }

    public function testASessionWhoseTenantStateIsAnotherTenantIsEnded(): void
    {
        $user = new TenantWebUser('tenant-b');
        $user->setState('__id', 'maria');
        $user->setState(WebUser::TENANT_STATE, 'tenant-a');

        self::assertTrue($user->endForeignSession());
        self::assertTrue($user->loggedOut);
    }

    public function testALoggedInSessionWithoutATenantStateIsEnded(): void
    {
        $user = new TenantWebUser('tenant-a');
        $user->setState('__id', 'maria');

        self::assertTrue($user->endForeignSession());
        self::assertTrue($user->loggedOut);
    }

    public function testTheIdStaysTheUsernameBecauseTheAccessRulesCompareByIt(): void
    {
        $user = new TenantWebUser('tenant-a');
        $user->setState('__id', 'maria');

        self::assertSame('maria', $user->getId());
    }

    public function testCheckAccessIsFalseForAGuest(): void
    {
        $role = $this->aRoleAssignedTo(self::USER_ID);
        $user = new TenantWebUser('tenant-a', $this->authManager());
        $user->setState('loginInfos', new LoginInfo(self::USER_ID, 'gerente', 'Gerente'));

        // sem '__id' o usuário é visitante, mesmo com loginInfos
        self::assertFalse($user->checkAccess($role));
    }

    public function testCheckAccessIsFalseWhenTheSessionHasNoLoginInfo(): void
    {
        $role = $this->aRoleAssignedTo(self::USER_ID);
        $user = $this->loggedUser(null);

        self::assertFalse($user->checkAccess($role));
    }

    public function testCheckAccessIsFalseForTheOldSessionWithTheWholeUsersRecord(): void
    {
        $role = $this->aRoleAssignedTo(self::USER_ID);
        $record = new Users();
        $record->id = self::USER_ID;
        $user = $this->loggedUser($record);

        self::assertFalse($user->checkAccess($role));
    }

    public function testCheckAccessFindsTheRoleByTheNumericId(): void
    {
        $manager = $this->aRoleAssignedTo(self::USER_ID, 'manager');
        $user = $this->loggedUser(new LoginInfo(self::USER_ID, 'gerente', 'Gerente'));

        self::assertTrue($user->checkAccess($manager));
        // o resultado em cache continua o mesmo
        self::assertTrue($user->checkAccess($manager));
    }

    public function testCheckAccessIsFalseForARoleTheUserDoesNotHave(): void
    {
        $this->aRoleAssignedTo(self::USER_ID, 'manager');
        $other = $this->anotherRole('manager');
        $user = $this->loggedUser(new LoginInfo(self::USER_ID, 'gerente', 'Gerente'));

        self::assertFalse($user->checkAccess($other));
    }

    public function testCheckAccessIsFalseForAnotherUserWithoutTheRole(): void
    {
        $manager = $this->aRoleAssignedTo(self::USER_ID, 'manager');
        $user = $this->loggedUser(new LoginInfo(self::USER_ID + 1, 'outro', 'Outro'));

        self::assertFalse($user->checkAccess($manager));
    }

    public function testCheckAccessWithParamsIsNotCached(): void
    {
        $manager = $this->aRoleAssignedTo(self::USER_ID, 'manager');
        $user = $this->loggedUser(new LoginInfo(self::USER_ID, 'gerente', 'Gerente'));

        self::assertTrue($user->checkAccess($manager, ['school' => '1']));

        $this->db()->createCommand()->delete('auth_assignment', 'userid = :id', [':id' => (string) self::USER_ID]);

        self::assertFalse($user->checkAccess($manager, ['school' => '1']));
    }

    public function testTheAccessCacheDoesNotSurviveALoginOrALogout(): void
    {
        $user = $this->loggedUser(new LoginInfo(self::USER_ID, 'gerente', 'Gerente'));
        self::assertFalse($user->checkAccess('manager')); // sem o papel: o resultado entra no cache

        $this->aRoleAssignedTo(self::USER_ID, 'manager');
        self::assertFalse($user->checkAccess('manager')); // ainda em cache

        $user->fireAfterLogin();
        self::assertTrue($user->checkAccess('manager'));

        $this->db()->createCommand()->delete('auth_assignment', 'userid = :id', [':id' => (string) self::USER_ID]);
        self::assertTrue($user->checkAccess('manager')); // em cache de novo

        $user->fireAfterLogout();
        self::assertFalse($user->checkAccess('manager'));
    }

    public function testSchoolRefsAreReadFromTheSessionInTheOrderTheLoginSavedThem(): void
    {
        $user = $this->loggedUser(null);
        $user->setState(WebUser::SCHOOLS_STATE, [new SchoolRef('111', self::SCHOOL_NAME), new SchoolRef('222', 'Escola A')]);

        self::assertSame(['111', '222'], array_map(static fn (SchoolRef $s): string => $s->inep, $user->schoolRefs()));
        self::assertSame(['111' => self::SCHOOL_NAME, '222' => 'Escola A'], $user->schoolOptions());
        self::assertFalse($user->hasLegacySchools());
    }

    public function testASessionWithoutSchoolsHasNoRefsAndIsNotLegacy(): void
    {
        $user = $this->loggedUser(null);

        self::assertSame([], $user->schoolRefs());
        self::assertSame([], $user->schoolOptions());
        self::assertFalse($user->hasLegacySchools());
    }

    public function testASessionWithActiveRecordSchoolsIsLegacyAndIsEnded(): void
    {
        $school = new SchoolIdentification();
        $school->inep_id = '333';
        $school->name = 'Escola antiga';
        $user = $this->loggedUser(null);
        $user->setState(WebUser::TENANT_STATE, 'tenant-a');
        $user->setState(WebUser::SCHOOLS_STATE, [$school]);

        self::assertTrue($user->hasLegacySchools());
        // O registro do ActiveRecord não é devolvido como escola: o código novo só enxerga SchoolRef.
        self::assertSame([], $user->schoolRefs());
        self::assertTrue($user->endForeignSession());
        self::assertTrue($user->loggedOut);
    }

    public function testASessionWhoseSchoolsAreNotAListIsLegacy(): void
    {
        $user = $this->loggedUser(null);
        $user->setState(WebUser::TENANT_STATE, 'tenant-a');
        $user->setState(WebUser::SCHOOLS_STATE, 'qualquer coisa');

        self::assertTrue($user->hasLegacySchools());
    }

    public function testASessionWithSchoolRefsInTheCurrentTenantIsKept(): void
    {
        $user = $this->loggedUser(null);
        $user->setState(WebUser::TENANT_STATE, 'tenant-a');
        $user->setState(WebUser::SCHOOLS_STATE, [new SchoolRef('111', self::SCHOOL_NAME)]);

        self::assertFalse($user->endForeignSession());
        self::assertFalse($user->loggedOut);
    }

    private function loggedUser(?object $loginInfos): TenantWebUser
    {
        $user = new TenantWebUser('tenant-a', $this->authManager());
        $user->setState('__id', 'gerente');
        if ($loginInfos !== null) {
            $user->setState('loginInfos', $loginInfos);
        }

        return $user;
    }

    private function authManager(): IAuthManager
    {
        // O app de console dos testes não tem getAuthManager() (só o web); o componente vem pelo nome.
        $manager = Yii::app()->getComponent('authManager');
        if (!$manager instanceof IAuthManager) {
            throw new RuntimeException('O componente authManager não está configurado em app/config/test.php.');
        }

        return $manager;
    }

    /**
     * Garante o usuário e o papel e liga um ao outro. Tudo é desfeito pela transação do teste
     * (`auth_assignment.userid` tem chave estrangeira para `users.id`).
     */
    private function aRoleAssignedTo(int $userId, string $role = 'manager'): string
    {
        $db = $this->db();
        $db->createCommand()->insert('users', [
            'id' => $userId,
            'name' => 'Usuário de teste R2-SEC-01',
            'username' => 'probe_r2_sec01',
        ]);
        $this->ensureRole($role);
        $db->createCommand()->insert('auth_assignment', [
            'itemname' => $role,
            'userid' => (string) $userId,
        ]);

        return $role;
    }

    private function anotherRole(string $except): string
    {
        $name = $this->db()
            ->createCommand('SELECT name FROM auth_item WHERE type = :type AND name <> :name ORDER BY name LIMIT 1')
            ->queryScalar([':type' => CAuthItem::TYPE_ROLE, ':name' => $except]);

        if (!is_string($name) || $name === '') {
            throw new RuntimeException('O schema de teste precisa de pelo menos dois papéis em auth_item.');
        }

        return $name;
    }

    private function ensureRole(string $role): void
    {
        $exists = $this->db()
            ->createCommand('SELECT COUNT(*) FROM auth_item WHERE name = :name')
            ->queryScalar([':name' => $role]);

        if ((int) $exists === 0) {
            $this->db()->createCommand()->insert('auth_item', [
                'name' => $role,
                'type' => CAuthItem::TYPE_ROLE,
                'description' => 'Papel de teste R2-SEC-01',
            ]);
        }
    }
}
