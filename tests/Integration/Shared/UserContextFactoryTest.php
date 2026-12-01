<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Shared;

use CAuthItem;
use CWebUser;
use IAuthManager;
use RuntimeException;
use Tag\Shared\Auth\LoginInfo;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Infrastructure\Yii\UserContextFactory;
use Tag\Tests\Support\IntegrationTestCase;
use Users;
use Yii;

final class UserContextFactoryTest extends IntegrationTestCase
{
    public function testGuestIsDenied(): void
    {
        $factory = $this->factoryFor(null, []);

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionMessage('Usuário não autenticado.');

        $factory->create();
    }

    public function testSessionWithoutTheLoginInfoIsDenied(): void
    {
        $factory = $this->factoryFor(5, ['loginInfos' => 'não é um LoginInfo']);

        $this->expectException(AccessDeniedException::class);

        $factory->create();
    }

    public function testSessionWithAnInvalidUserIdIsDenied(): void
    {
        $factory = $this->factoryFor(5, ['loginInfos' => $this->userWithId('abc')]);

        $this->expectException(AccessDeniedException::class);

        $factory->create();
    }

    public function testBuildsTheContextFromTheSessionStates(): void
    {
        $factory = $this->factoryFor(11, [
            'loginInfos' => $this->userWithId(11),
            'school' => '35000001',
            'year' => '2026',
        ]);

        $context = $factory->create();

        self::assertSame(11, $context->userId);
        self::assertFalse($context->isMachine);
        self::assertSame('35000001', $context->school);
        self::assertSame(2026, $context->year);
        self::assertSame([], $context->roles);
        self::assertSame([], $context->scopes);
    }

    public function testAcceptsTheIdAsATextWhichIsHowPdoReturnsIntegers(): void
    {
        $factory = $this->factoryFor(1, ['loginInfos' => $this->userWithId('42')]);

        self::assertSame(42, $factory->create()->userId);
    }

    public function testNormalizesSchoolAndYearStates(): void
    {
        $cases = [
            'escola numérica e ano inteiro' => [['school' => 35000001, 'year' => 2025], '35000001', 2025],
            'escola vazia e ano ausente' => [['school' => ''], null, null],
            'escola só com espaços' => [['school' => '   ', 'year' => '2026'], null, 2026],
            'escola nula e ano inválido' => [['school' => null, 'year' => '20x6'], null, null],
        ];

        foreach ($cases as $label => [$states, $expectedSchool, $expectedYear]) {
            $factory = $this->factoryFor(3, ['loginInfos' => $this->userWithId(3)] + $states);
            $context = $factory->create();

            self::assertSame($expectedSchool, $context->school, $label);
            self::assertSame($expectedYear, $context->year, $label);
        }
    }

    public function testReadsTheRolesFromTheAuthManager(): void
    {
        $role = $this->anExistingRole();
        $userId = 987001;
        // auth_assignment.userid tem chave estrangeira para users.id; tudo é desfeito pela transação do teste.
        $db = Yii::app()->getDb();
        $db->createCommand()->insert('users', [
            'id' => $userId,
            'name' => 'Usuário de teste R1-BASE-07',
            'username' => 'probe_r1_base07',
        ]);
        $db->createCommand()->insert('auth_assignment', [
            'itemname' => $role,
            'userid' => (string) $userId,
        ]);

        $factory = $this->factoryFor($userId, ['loginInfos' => $this->userWithId($userId)]);
        $context = $factory->create();

        self::assertSame([$role], $context->roles);
        self::assertTrue($context->hasRole($role));
    }

    public function testOldSessionWithTheWholeUsersRecordIsDenied(): void
    {
        // Sessões abertas antes do R2-SEC-01 guardavam o registro Users (com o hash da senha) em loginInfos.
        $record = new Users();
        $record->id = 21;
        $record->password = '$2y$10$hashquenaopodevazar';
        $factory = $this->factoryFor(21, ['loginInfos' => $record]);

        $this->expectException(AccessDeniedException::class);

        $factory->create();
    }

    public function testNeverCopiesAnythingButTheIdentityIntoTheContext(): void
    {
        $factory = $this->factoryFor(21, ['loginInfos' => new LoginInfo(21, 'maria', 'Maria da Silva')]);

        $dump = serialize($factory->create());

        self::assertStringNotContainsString('maria', $dump);
        self::assertStringNotContainsString('Maria da Silva', $dump);
    }

    private function anExistingRole(): string
    {
        $name = Yii::app()->getDb()
            ->createCommand('SELECT name FROM auth_item WHERE type = :type ORDER BY name LIMIT 1')
            ->queryScalar([':type' => CAuthItem::TYPE_ROLE]);

        if (!is_string($name) || $name === '') {
            throw new RuntimeException('O schema de teste não tem nenhum papel em auth_item.');
        }

        return $name;
    }

    private function userWithId(int|string $id): LoginInfo
    {
        return new LoginInfo($id, 'usuario' . $id, 'Usuário ' . $id);
    }

    /**
     * @param array<string, mixed> $states estados da sessão (loginInfos, school, year)
     */
    private function factoryFor(?int $loggedUserId, array $states): UserContextFactory
    {
        $user = new class ($loggedUserId, $states) extends CWebUser {
            /**
             * @param array<string, mixed> $fakeStates
             */
            public function __construct(private readonly ?int $fakeId, private readonly array $fakeStates)
            {
            }

            public function getIsGuest(): bool
            {
                return $this->fakeId === null;
            }

            public function getState($key, $defaultValue = null): mixed
            {
                return $this->fakeStates[$key] ?? $defaultValue;
            }
        };

        // O app de console dos testes não tem getAuthManager() (só o web); o componente vem pelo nome.
        $authManager = Yii::app()->getComponent('authManager');
        if (!$authManager instanceof IAuthManager) {
            throw new RuntimeException('O componente authManager não está configurado em app/config/test.php.');
        }

        return new UserContextFactory($user, $authManager);
    }
}
