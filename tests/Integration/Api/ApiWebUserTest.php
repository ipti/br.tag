<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Api;

use CPhpAuthManager;
use CUserIdentity;
use LogicException;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Tag\Shared\Auth\Claims;
use Tag\Shared\Auth\LoginInfo;
use Tag\Shared\Auth\SchoolRef;
use Tag\Shared\Auth\SubjectKind;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Infrastructure\Yii\ApiWebApplication;
use Tag\Shared\Infrastructure\Yii\ApiWebUser;
use Tag\Tests\Support\YiiTestBootstrapper;
use TagUtils;
use Yii;
use YiiBase;

use function array_keys;
use function array_map;
use function array_values;
use function dirname;
use function in_array;
use function is_int;
use function is_string;
use function session_status;
use function strval;

use const PHP_SESSION_NONE;

final class ApiWebUserTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        YiiTestBootstrapper::boot();
    }

    public function testInitAndStateOperationsStayInMemoryWithoutTouchingSession(): void
    {
        $previousSession = $_SESSION ?? null;
        unset($_SESSION);

        try {
            $user = new ApiWebUser();
            $user->init();

            self::assertTrue($user->getIsInitialized());
            self::assertTrue($user->getIsGuest());
            self::assertNull($user->claims());
            self::assertNull($user->loginInfos());
            self::assertSame([], $user->schoolRefs());
            self::assertSame(PHP_SESSION_NONE, session_status());
            self::assertFalse(isset($_SESSION), 'ApiWebUser não pode tocar em $_SESSION.');

            $user->setState('custom', 'valor');
            self::assertTrue($user->hasState('custom'));
            self::assertSame('valor', $user->getState('custom'));
            $user->setFlash('error', 'Sem permissão.');
            $user->setFlash('info', 'Aviso.');
            self::assertSame(['error' => 'Sem permissão.', 'info' => 'Aviso.'], $user->getFlashes(false));
            self::assertSame(['error' => 'Sem permissão.', 'info' => 'Aviso.'], $user->getFlashes(true));
            self::assertSame([], $user->getFlashes(false));

            $user->setState('custom', null);
            self::assertFalse($user->hasState('custom'));
            self::assertSame('padrao', $user->getState('custom', 'padrao'));
            self::assertFalse(isset($_SESSION), 'setState/setFlash/getFlashes não podem criar $_SESSION.');
        } finally {
            if ($previousSession !== null) {
                $_SESSION = $previousSession;
            }
        }
    }

    public function testAuthenticateFromClaimsPopulatesLegacyStatesAndSchoolRefs(): void
    {
        $schools = [
            new SchoolRef('28000001', 'Escola Municipal A'),
            new SchoolRef('28000002', 'Escola Municipal B'),
        ];
        $claims = new Claims(
            subject: 'user:17',
            kind: SubjectKind::User,
            scopes: ['foods.requests:write'],
            school: '28000001',
            year: 2026,
            sessionId: 'sid-abc',
        );
        $login = new LoginInfo(17, 'maria', 'Maria Gestora');

        $user = new ApiWebUser();
        $user->init();
        $user->authenticateFromClaims($claims, $login, $schools);

        self::assertFalse($user->getIsGuest());
        self::assertSame('maria', $user->getId());
        self::assertSame('maria', $user->getName());
        self::assertSame($claims, $user->claims());
        self::assertSame($login, $user->loginInfos());
        self::assertSame(17, $user->loginInfos->id);
        self::assertSame('28000001', $user->school);
        self::assertSame(2026, $user->year);
        self::assertTrue($user->hardfoot, 'Padrão de hardfoot precisa ser fail-closed (true).');
        self::assertFalse($user->hasLegacySchools());
        self::assertSame($schools, $user->schoolRefs());

        $options = $user->schoolOptions();
        self::assertSame(['28000001', '28000002'], array_map(strval(...), array_keys($options)));
        self::assertSame(['Escola Municipal A', 'Escola Municipal B'], array_values($options));
        self::assertFalse($user->endForeignSession());

        // Reautenticar limpa o estado anterior e permite opt-in explícito de hardfoot=false.
        $secondClaims = new Claims(subject: 'client:9', kind: SubjectKind::Client, scopes: ['read']);
        $secondLogin = new LoginInfo(99, 'api-client-9', 'Cliente M2M');
        $user->authenticateFromClaims($secondClaims, $secondLogin, [], false);

        self::assertSame(99, $user->loginInfos->id);
        self::assertNull($user->getState('school'));
        self::assertNull($user->getState('year'));
        self::assertFalse($user->hardfoot);
        self::assertSame([], $user->schoolRefs());
    }

    public function testLoginThrowsLogicException(): void
    {
        $user = new ApiWebUser();
        $identity = new class ('maria', 'segredo') extends CUserIdentity {
            public function authenticate(): bool
            {
                return true;
            }
        };

        $this->expectException(LogicException::class);
        $user->login($identity);
    }

    public function testLogoutThrowsLogicException(): void
    {
        $user = new ApiWebUser();

        $this->expectException(LogicException::class);
        $user->logout();
    }

    public function testLoginRequiredThrowsAccessDeniedMappedTo401(): void
    {
        $user = new ApiWebUser();

        $this->expectException(AccessDeniedException::class);
        $this->expectExceptionCode(401);

        $user->loginRequired();
    }

    public function testCheckAccessAndTagUtilsIsAdminWorkWithFakeAuthManagerWithoutSession(): void
    {
        $previousApp = Yii::app();
        $previousSession = $_SESSION ?? null;
        unset($_SESSION);

        $appProperty = new ReflectionProperty(YiiBase::class, '_app');
        $appProperty->setValue(null, null);

        try {
            $fakeAuthManager = $this->createFakeAuthManager([17 => ['admin']]);

            $app = new ApiWebApplication([
                'basePath' => dirname(__DIR__, 3) . '/app',
                'preload' => [],
                'components' => [
                    'user' => ['class' => ApiWebUser::class],
                ],
            ]);
            $app->setComponent('authManager', $fakeAuthManager);

            $user = $app->getUser();
            self::assertInstanceOf(ApiWebUser::class, $user);

            $user->authenticateFromClaims(
                new Claims(subject: 'user:17', kind: SubjectKind::User, school: '28000001', year: 2026),
                new LoginInfo(17, 'admin.api', 'Admin API'),
                [new SchoolRef('28000001', 'Escola Teste')],
            );

            self::assertTrue($user->checkAccess('admin'));
            self::assertFalse($user->checkAccess('superuser'));
            self::assertTrue(TagUtils::isAdmin());
            self::assertFalse(TagUtils::isSuperuser());
            self::assertFalse(TagUtils::isInstructor());
            self::assertSame('28000001', Yii::app()->user->school);
            self::assertSame(2026, Yii::app()->user->year);
            self::assertSame(17, Yii::app()->user->loginInfos->id);
            self::assertSame(PHP_SESSION_NONE, session_status());
            self::assertFalse(isset($_SESSION));
        } finally {
            $appProperty->setValue(null, $previousApp);
            if ($previousSession !== null) {
                $_SESSION = $previousSession;
            }
        }
    }

    /**
     * @param array<int, list<string>> $rolesByUserId
     */
    private function createFakeAuthManager(array $rolesByUserId): CPhpAuthManager
    {
        return new class ($rolesByUserId) extends CPhpAuthManager {
            /**
             * @param array<int, list<string>> $rolesByUserId
             */
            public function __construct(private readonly array $rolesByUserId)
            {
            }

            public function init(): void
            {
            }

            /**
             * @param string       $itemName
             * @param mixed        $userId
             * @param array<mixed> $params
             */
            public function checkAccess($itemName, $userId, $params = []): bool
            {
                if (!is_int($userId) && !is_string($userId)) {
                    return false;
                }

                $roles = $this->rolesByUserId[(int) $userId] ?? [];

                return in_array($itemName, $roles, true);
            }
        };
    }
}
