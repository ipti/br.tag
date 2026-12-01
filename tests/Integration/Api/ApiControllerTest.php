<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Api;

use CHttpException;
use CHttpRequest;
use CPhpAuthManager;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Tag\Api\ApiModule;
use Tag\Api\Controllers\ApiController;
use Tag\Shared\Auth\ApiAuthenticator;
use Tag\Shared\Auth\AuthenticatedPrincipal;
use Tag\Shared\Auth\Claims;
use Tag\Shared\Auth\LoginInfo;
use Tag\Shared\Auth\SchoolRef;
use Tag\Shared\Auth\SubjectKind;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Http\ApiResponse;
use Tag\Shared\Http\ProblemDetails;
use Tag\Shared\Infrastructure\Yii\ApiWebApplication;
use Tag\Shared\Infrastructure\Yii\ApiWebUser;
use Tag\Tests\Support\YiiTestBootstrapper;
use TagUtils;
use TLog;
use TRole;
use Yii;
use YiiBase;

use function dirname;
use function in_array;
use function is_int;
use function is_string;
use function json_decode;
use function session_status;

use const JSON_THROW_ON_ERROR;
use const PHP_SESSION_NONE;

final class ApiControllerTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        YiiTestBootstrapper::boot();
    }

    public function testPingControllerRunsThroughApiModuleWithoutSessionAndSupportsLegacyGlobals(): void
    {
        $this->withApiApp(
            rolesByUserId: [42 => ['admin']],
            callback: function (ApiWebApplication $app, callable $getEmitted): void {
                $module = $app->getModule('api');
                self::assertInstanceOf(ApiModule::class, $module);

                $module->setAuthenticator(new class () implements ApiAuthenticator {
                    public function authenticate(?string $authorizationHeader): AuthenticatedPrincipal
                    {
                        return new AuthenticatedPrincipal(
                            claims: new Claims(
                                subject: 'user:42',
                                kind: SubjectKind::User,
                                scopes: ['foods.requests:write'],
                                school: '28000001',
                                year: 2026,
                            ),
                            login: new LoginInfo(42, 'gestor.api', 'Gestor API'),
                            usersSchools: [new SchoolRef('28000001', 'Escola Modelo')],
                        );
                    }
                });

                $app->runController('api/v1/ping/index');

                $emitted = $getEmitted();
                self::assertCount(1, $emitted);
                self::assertSame(200, $emitted[0]['status']);
                self::assertSame(ApiResponse::JSON_CONTENT_TYPE, $emitted[0]['headers']['Content-Type']);
                self::assertSame([
                    'status' => 'ok',
                    'subject' => 'user:42',
                    'kind' => 'user',
                    'school' => '28000001',
                    'year' => 2026,
                ], json_decode($emitted[0]['body'], true, 512, JSON_THROW_ON_ERROR));

                self::assertSame('28000001', Yii::app()->user->school);
                self::assertSame(2026, Yii::app()->user->year);
                self::assertSame(42, Yii::app()->user->loginInfos->id);
                self::assertTrue(TagUtils::isAdmin());
                self::assertSame(PHP_SESSION_NONE, session_status());
                self::assertFalse(isset($_SESSION));
            },
        );
    }

    public function testReadJsonRequireScopeRequireRoleTLogAndRenderProblem(): void
    {
        $this->withApiApp(
            rolesByUserId: [10 => ['admin']],
            rawBody: '{"name":"Merenda","amount":5}',
            contentType: 'application/json; charset=utf-8',
            callback: function (ApiWebApplication $app): void {
                $controller = $this->createAuthenticatedProbe($app);
                $app->setController($controller);
                $controller->run('check');

                $okResponse = $controller->pendingApiResponse();
                self::assertNotNull($okResponse);
                self::assertSame(201, $okResponse->status);
                self::assertSame('{"ok":true,"body":{"name":"Merenda","amount":5}}', $okResponse->body);

                $controller->run('problem');
                $problemResponse = $controller->pendingApiResponse();
                self::assertNotNull($problemResponse);
                self::assertSame(422, $problemResponse->status);
                self::assertSame(ProblemDetails::CONTENT_TYPE, $problemResponse->headers['Content-Type']);
            },
        );
    }

    public function testRequireScopeRejectsMissingScopeWith403(): void
    {
        $this->withApiApp(
            rolesByUserId: [10 => ['admin']],
            callback: function (ApiWebApplication $app): void {
                $controller = $this->createAuthenticatedProbe($app);

                $this->expectException(AccessDeniedException::class);
                $this->expectExceptionCode(403);
                $controller->run('missingScope');
            },
        );
    }

    public function testRequireRoleRejectsMissingRoleFromAuthManagerWith403(): void
    {
        $this->withApiApp(
            rolesByUserId: [10 => ['admin']],
            callback: function (ApiWebApplication $app): void {
                $controller = $this->createAuthenticatedProbe($app);

                $this->expectException(AccessDeniedException::class);
                $this->expectExceptionCode(403);
                $controller->run('missingRole');
            },
        );
    }

    public function testReadJsonRejectsWrongContentTypeWith415(): void
    {
        $this->withApiApp(
            rolesByUserId: [],
            rawBody: '{"a":1}',
            contentType: 'text/plain',
            callback: function (ApiWebApplication $app): void {
                $controller = $this->createReadJsonProbe($app);

                try {
                    $controller->run('read');
                    self::fail('Deveria rejeitar Content-Type diferente de application/json.');
                } catch (CHttpException $e) {
                    self::assertSame(415, $e->statusCode);
                }
            },
        );
    }

    public function testReadJsonRejectsMalformedJsonWith400(): void
    {
        $this->withApiApp(
            rolesByUserId: [],
            rawBody: '{json-quebrado',
            contentType: 'application/json',
            callback: function (ApiWebApplication $app): void {
                $controller = $this->createReadJsonProbe($app);

                try {
                    $controller->run('read');
                    self::fail('Deveria rejeitar JSON malformado.');
                } catch (CHttpException $e) {
                    self::assertSame(400, $e->statusCode);
                }
            },
        );
    }

    public function testReadJsonRejectsScalarJsonWith400(): void
    {
        $this->withApiApp(
            rolesByUserId: [],
            rawBody: '"texto"',
            contentType: 'application/json',
            callback: function (ApiWebApplication $app): void {
                $controller = $this->createReadJsonProbe($app);

                try {
                    $controller->run('read');
                    self::fail('Deveria rejeitar JSON escalar.');
                } catch (CHttpException $e) {
                    self::assertSame(400, $e->statusCode);
                }
            },
        );
    }

    public function testPublicControllerSkipsAuthenticatorEvenWithBasicAuthorizationHeader(): void
    {
        $previousAuth = $_SERVER['HTTP_AUTHORIZATION'] ?? null;
        $_SERVER['HTTP_AUTHORIZATION'] = 'Basic Y2xpZW50OnNlY3JldA==';

        try {
            $this->withApiApp(
                rolesByUserId: [],
                callback: function (ApiWebApplication $app): void {
                    $module = $app->getModule('api');
                    self::assertInstanceOf(ApiModule::class, $module);

                    $module->setAuthenticator(new class () implements ApiAuthenticator {
                        public function authenticate(?string $authorizationHeader): ?AuthenticatedPrincipal
                        {
                            throw new AccessDeniedException('Autenticador Bearer não deveria rodar em rota pública.', 401);
                        }
                    });

                    $controller = new class ('oauth', $module) extends ApiController {
                        protected bool $requireAuth = false;

                        public function actionToken(): ApiResponse
                        {
                            return $this->renderJson(['token_type' => 'Bearer']);
                        }
                    };

                    $controller->run('token');

                    $response = $controller->pendingApiResponse();
                    self::assertNotNull($response);
                    self::assertSame(200, $response->status);
                    self::assertSame('{"token_type":"Bearer"}', $response->body);
                },
            );
        } finally {
            if ($previousAuth !== null) {
                $_SERVER['HTTP_AUTHORIZATION'] = $previousAuth;
            } else {
                unset($_SERVER['HTTP_AUTHORIZATION']);
            }
        }
    }

    public function testReadJsonAllowsEmptyBodyWithoutContentType(): void
    {
        $this->withApiApp(
            rolesByUserId: [],
            rawBody: '',
            contentType: null,
            callback: function (ApiWebApplication $app): void {
                $controller = $this->createReadJsonProbe($app);
                $controller->run('read');

                $response = $controller->pendingApiResponse();
                self::assertNotNull($response);
                self::assertSame('[]', $response->body);
            },
        );
    }

    private function createAuthenticatedProbe(ApiWebApplication $app): ApiController
    {
        $module = $app->getModule('api');
        self::assertInstanceOf(ApiModule::class, $module);

        $user = $app->getUser();
        self::assertInstanceOf(ApiWebUser::class, $user);
        $user->authenticateFromClaims(
            new Claims(subject: 'user:10', kind: SubjectKind::User, scopes: ['foods.requests:write']),
            new LoginInfo(10, 'admin.user', 'Admin User'),
        );

        return new class ('probe', $module) extends ApiController {
            public function actionCheck(): ApiResponse
            {
                $this->requireScope('foods.requests:write');
                $this->requireRole(TRole::ADMIN);
                $body = $this->readJson();
                TLog::info('probe-ok', ['ok' => true]);

                return $this->renderJson(['ok' => true, 'body' => $body], 201);
            }

            public function actionProblem(): ApiResponse
            {
                return $this->renderProblem(ProblemDetails::fromStatus(422, 'Erro de negócio.'));
            }

            public function actionMissingScope(): ApiResponse
            {
                $this->requireScope('admin:all');

                return $this->renderJson(['ok' => true]);
            }

            public function actionMissingRole(): ApiResponse
            {
                $this->requireRole(TRole::SUPERUSER);

                return $this->renderJson(['ok' => true]);
            }
        };
    }

    private function createReadJsonProbe(ApiWebApplication $app): ApiController
    {
        $module = $app->getModule('api');
        self::assertInstanceOf(ApiModule::class, $module);

        return new class ('jsonprobe', $module) extends ApiController {
            protected bool $requireAuth = false;

            public function actionRead(): ApiResponse
            {
                return $this->renderJson($this->readJson());
            }
        };
    }

    /**
     * @param array<int, list<string>>                                                                                   $rolesByUserId
     * @param callable(ApiWebApplication, callable(): list<array{status: int, headers: array<string, string>, body: string}>): void $callback
     */
    private function withApiApp(
        array $rolesByUserId,
        callable $callback,
        string $rawBody = '',
        ?string $contentType = null,
    ): void {
        $previousApp = Yii::app();
        $previousSession = $_SESSION ?? null;
        $previousContentType = $_SERVER['CONTENT_TYPE'] ?? null;
        unset($_SESSION);

        if ($contentType !== null) {
            $_SERVER['CONTENT_TYPE'] = $contentType;
        } else {
            unset($_SERVER['CONTENT_TYPE']);
        }

        $appProperty = new ReflectionProperty(YiiBase::class, '_app');
        $appProperty->setValue(null, null);

        try {
            $app = new class ([
                'basePath' => dirname(__DIR__, 3) . '/app',
                'preload' => [],
                'modules' => [
                    'api' => ['class' => ApiModule::class],
                ],
                'components' => [
                    'user' => ['class' => ApiWebUser::class],
                ],
            ]) extends ApiWebApplication {
                /** @var list<array{status: int, headers: array<string, string>, body: string}> */
                private array $emitted = [];

                /**
                 * @return list<array{status: int, headers: array<string, string>, body: string}>
                 */
                public function emittedResponses(): array
                {
                    return $this->emitted;
                }

                /**
                 * @param array<string, string> $headers
                 */
                protected function emitResponse(int $status, array $headers, string $body): void
                {
                    $this->emitted[] = [
                        'status' => $status,
                        'headers' => $headers,
                        'body' => $body,
                    ];
                }
            };

            $app->setComponent('request', new class ($rawBody) extends CHttpRequest {
                public function __construct(private readonly string $fixedRawBody)
                {
                }

                public function getRawBody(): string
                {
                    return $this->fixedRawBody;
                }
            });

            $app->setComponent('authManager', new class ($rolesByUserId) extends CPhpAuthManager {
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

                    return in_array($itemName, $this->rolesByUserId[(int) $userId] ?? [], true);
                }
            });

            $callback($app, static fn (): array => $app->emittedResponses());
        } finally {
            $appProperty->setValue(null, $previousApp);
            if ($previousSession !== null) {
                $_SESSION = $previousSession;
            } else {
                unset($_SESSION);
            }
            if ($previousContentType !== null) {
                $_SERVER['CONTENT_TYPE'] = $previousContentType;
            } else {
                unset($_SERVER['CONTENT_TYPE']);
            }
        }
    }
}
