<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Auth;

use PHPUnit\Framework\TestCase;
use Tag\Shared\Auth\Application\PasswordAuthenticator;
use Tag\Shared\Auth\Domain\UserPasswordRecord;
use Tag\Shared\Auth\SchoolRef;

use function password_hash;
use function password_verify;
use function strtoupper;

use const PASSWORD_BCRYPT;

final class PasswordAuthenticatorTest extends TestCase
{
    private const string LEGACY_MD5_SEGREDO = '40847951488f9395f242f30ed27cdc47';

    private const string LEGACY_MD5_CERTA = 'a03912654768070eaa91cc52656a8c3e';

    private const string LEGACY_MD5_ANTIGA = '62e7fe3ef11ff30de5be9c4081a393db';

    private const string LEGACY_MD5_X = '9dd4e461268c8034f5c8564e155c67a6';

    public function testAnUnknownUsernameAndAnEmptyOneAreRejectedWithoutError(): void
    {
        $repo = new FakeUserAccounts();
        $authenticator = new PasswordAuthenticator($repo, new FakeHasher());

        self::assertNull($authenticator->authenticate('ninguem', 'senha'));
        self::assertNull($authenticator->authenticate('', ''));
    }

    public function testAnInactiveUserIsRejectedAndTheMd5HashIsNeverUpgraded(): void
    {
        $repo = new FakeUserAccounts();
        $repo->addUser(new UserPasswordRecord(1, 'inativo', 'Inativo', self::LEGACY_MD5_SEGREDO, false));
        $authenticator = new PasswordAuthenticator($repo, new FakeHasher());

        self::assertNull($authenticator->authenticate('inativo', 'segredo'));
        self::assertSame(self::LEGACY_MD5_SEGREDO, $repo->hashOf(1));
        self::assertSame(0, $repo->updates);
    }

    public function testAWrongPasswordIsRejectedForBcryptAndMd5(): void
    {
        $repo = new FakeUserAccounts();
        $repo->addUser(new UserPasswordRecord(1, 'bcrypt', 'B', password_hash('certa', PASSWORD_BCRYPT, ['cost' => 4]), true));
        $repo->addUser(new UserPasswordRecord(2, 'md5', 'M', self::LEGACY_MD5_CERTA, true));
        $authenticator = new PasswordAuthenticator($repo, new FakeHasher());

        self::assertNull($authenticator->authenticate('bcrypt', 'errada'));
        self::assertNull($authenticator->authenticate('md5', 'errada'));
        self::assertSame(self::LEGACY_MD5_CERTA, $repo->hashOf(2), 'MD5 errado nunca regrava o hash.');
        self::assertSame(0, $repo->updates);
    }

    public function testACorrectBcryptPasswordAuthenticatesWithoutRewritingTheHash(): void
    {
        $hash = password_hash('certa', PASSWORD_BCRYPT, ['cost' => 4]);
        $repo = new FakeUserAccounts();
        $repo->addUser(new UserPasswordRecord(1, 'maria', 'Maria', $hash, true));
        $repo->schoolsByUser[1] = [new SchoolRef('28000002', 'Beta'), new SchoolRef('28000001', 'Alfa')];
        $authenticator = new PasswordAuthenticator($repo, new FakeHasher());

        $user = $authenticator->authenticate('maria', 'certa');

        self::assertNotNull($user);
        self::assertSame(1, $user->id);
        self::assertSame('Maria', $user->name);
        self::assertSame($hash, $user->passwordHash);
        self::assertSame(0, $repo->updates);
    }

    public function testACorrectMd5PasswordIsUpgradedToBcryptForAnActiveUser(): void
    {
        $repo = new FakeUserAccounts();
        $repo->addUser(new UserPasswordRecord(3, 'legado', 'Legado', strtoupper(self::LEGACY_MD5_ANTIGA), true));
        $authenticator = new PasswordAuthenticator($repo, new FakeHasher());

        $user = $authenticator->authenticate('legado', 'antiga');

        self::assertNotNull($user);
        self::assertSame(1, $repo->updates);
        self::assertTrue(password_verify('antiga', $repo->hashOf(3)));
        self::assertSame($repo->hashOf(3), $user->passwordHash);
        self::assertTrue(PasswordAuthenticator::isMd5Hash(self::LEGACY_MD5_X));
        self::assertFalse(PasswordAuthenticator::isMd5Hash($repo->hashOf(3)));
    }

    public function testRegularUsersGetOnlyTheirOwnSchoolsInOrderAndHardfoot(): void
    {
        $repo = new FakeUserAccounts();
        $repo->addUser(new UserPasswordRecord(4, 'prof', 'Professor', password_hash('p', PASSWORD_BCRYPT, ['cost' => 4]), true));
        $repo->roles[4] = ['instructor'];
        $repo->schoolsByUser[4] = [new SchoolRef('28000002', 'Beta'), new SchoolRef('28000001', 'Alfa')];
        $repo->activeSchools = [new SchoolRef('28000009', 'Outra')];
        $authenticator = new PasswordAuthenticator($repo, new FakeHasher());

        $user = $authenticator->authenticate('prof', 'p');

        self::assertNotNull($user);
        self::assertTrue($user->hardfoot);
        self::assertSame(['instructor'], $user->roles);
        self::assertSame('28000002', $user->initialSchool);
        self::assertTrue($user->allowsSchool('28000001'));
        self::assertFalse($user->allowsSchool('28000009'));
    }

    public function testUnrestrictedRolesSeeEveryActiveSchoolAndAreNotHardfoot(): void
    {
        foreach (PasswordAuthenticator::UNRESTRICTED_ROLES as $role) {
            $repo = new FakeUserAccounts();
            $repo->addUser(new UserPasswordRecord(5, 'gestor', 'Gestor', password_hash('g', PASSWORD_BCRYPT, ['cost' => 4]), true));
            $repo->roles[5] = [$role];
            $repo->schoolsByUser[5] = [new SchoolRef('28000001', 'Alfa')];
            $repo->activeSchools = [new SchoolRef('28000003', 'Gama'), new SchoolRef('28000004', 'Delta')];
            $authenticator = new PasswordAuthenticator($repo, new FakeHasher());

            $user = $authenticator->authenticate('gestor', 'g');

            self::assertNotNull($user, $role);
            self::assertFalse($user->hardfoot, $role);
            self::assertSame('28000003', $user->initialSchool, $role);
            self::assertTrue($user->allowsSchool('28000004'), $role);
            self::assertFalse($user->allowsSchool('28000001'), $role);
        }
    }

    public function testAUserWithoutSchoolsHasNoInitialSchool(): void
    {
        $repo = new FakeUserAccounts();
        $repo->addUser(new UserPasswordRecord(6, 'sem', 'Sem Escola', password_hash('s', PASSWORD_BCRYPT, ['cost' => 4]), true));
        $authenticator = new PasswordAuthenticator($repo, new FakeHasher());

        $user = $authenticator->authenticate('sem', 's');

        self::assertNotNull($user);
        self::assertNull($user->initialSchool);
        self::assertSame([], $user->allowedSchools);
    }

    public function testResolveActiveUserReturnsNullForInvalidInactiveOrMissingUsers(): void
    {
        $repo = new FakeUserAccounts();
        $repo->addUser(new UserPasswordRecord(7, 'ativo', 'Ativo', 'hash', true));
        $repo->addUser(new UserPasswordRecord(8, 'off', 'Off', 'hash', false));
        $authenticator = new PasswordAuthenticator($repo, new FakeHasher());

        self::assertNull($authenticator->resolveActiveUser(0));
        self::assertNull($authenticator->resolveActiveUser(99));
        self::assertNull($authenticator->resolveActiveUser(8));
        self::assertSame('Ativo', $authenticator->resolveActiveUser(7)?->name);
    }
}
