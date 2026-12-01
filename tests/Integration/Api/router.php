<?php

declare(strict_types=1);

/**
 * Router do servidor embutido do PHP (`php -S`) usado pelos testes de integração em `tests/Integration/Api/`.
 *
 * Replica o encaminhamento do nginx (`location ^~ /api/` e `location = /api.php`) para `api.php` na raiz,
 * além de oferecer um gatilho exclusivo de teste (`/__test/unhandled-500`) com `YII_ENABLE_EXCEPTION_HANDLER=false`
 * para provar que `ApiWebApplication::run()` devolve 500 `application/problem+json` sem vazar stack trace.
 */

use Tag\Api\ApiModule;
use Tag\Shared\Auth\ApiAuthenticator;
use Tag\Shared\Auth\AuthenticatedPrincipal;
use Tag\Shared\Auth\Claims;
use Tag\Shared\Auth\LoginInfo;
use Tag\Shared\Auth\SchoolRef;
use Tag\Shared\Auth\SubjectKind;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Infrastructure\Yii\ApiWebApplication;

$root = dirname(__DIR__, 3);
$uri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
$path = parse_url($uri, PHP_URL_PATH);
$path = is_string($path) ? $path : '/';

if ($path === '/__test/ping-authenticated') {
    require_once $root . '/vendor/yiisoft/yii/framework/yii.php';
    require_once $root . '/vendor/autoload.php';
    require_once $root . '/config.php';
    require_once $root . '/instance.php';

    $_SERVER['SCRIPT_FILENAME'] = $root . '/api.php';
    $_SERVER['SCRIPT_NAME'] = '/api.php';
    $_SERVER['PHP_SELF'] = '/api.php';
    $_SERVER['REQUEST_URI'] = '/api/v1/ping';

    /** @var array<string, mixed> $config */
    $config = require $root . '/app/config/api.php';
    $app = Yii::createApplication(ApiWebApplication::class, $config);
    if ($app instanceof ApiWebApplication) {
        $module = $app->getModule('api');
        if ($module instanceof ApiModule) {
            $module->setAuthenticator(new class () implements ApiAuthenticator {
                public function authenticate(?string $authorizationHeader): ?AuthenticatedPrincipal
                {
                    if ($authorizationHeader === null) {
                        return null;
                    }
                    if ($authorizationHeader !== 'Bearer token-valido-teste') {
                        throw new AccessDeniedException('Token inválido.', 401);
                    }

                    return new AuthenticatedPrincipal(
                        claims: new Claims(
                            subject: 'user:42',
                            kind: SubjectKind::User,
                            scopes: ['ping:read'],
                            school: '28000001',
                            year: 2026,
                            sessionId: 'sid-test',
                        ),
                        login: new LoginInfo(42, 'gestor.teste', 'Gestor Teste'),
                        usersSchools: [new SchoolRef('28000001', 'Escola Teste')],
                    );
                }
            });
        }
        $app->run();
    }

    return true;
}

if ($path === '/__test/unhandled-500') {
    define('YII_ENABLE_EXCEPTION_HANDLER', false);
    define('YII_ENABLE_ERROR_HANDLER', false);

    require_once $root . '/vendor/yiisoft/yii/framework/yii.php';
    require_once $root . '/vendor/autoload.php';
    require_once $root . '/config.php';
    require_once $root . '/instance.php';

    /** @var array<string, mixed> $config */
    $config = require $root . '/app/config/api.php';
    $config['onBeginRequest'] = static function (): void {
        throw new RuntimeException('Segredo interno: SQLSTATE[42S02] /app/secret.php');
    };

    $app = Yii::createApplication(ApiWebApplication::class, $config);
    if ($app instanceof ApiWebApplication) {
        $app->run();
    }

    return true;
}

if ($path === '/__test/php-error') {
    define('YII_ENABLE_ERROR_HANDLER', true);

    require_once $root . '/vendor/yiisoft/yii/framework/yii.php';
    require_once $root . '/vendor/autoload.php';
    require_once $root . '/config.php';
    require_once $root . '/instance.php';
    error_reporting(E_ALL);

    /** @var array<string, mixed> $config */
    $config = require $root . '/app/config/api.php';
    $config['onBeginRequest'] = static function (): void {
        trigger_error('Segredo PHP warning /app/internal.php', E_USER_WARNING);
    };

    $app = Yii::createApplication(ApiWebApplication::class, $config);
    if ($app instanceof ApiWebApplication) {
        $app->run();
    }

    return true;
}

$_SERVER['SCRIPT_FILENAME'] = $root . '/api.php';
$_SERVER['SCRIPT_NAME'] = '/api.php';
$_SERVER['PHP_SELF'] = '/api.php';

require $root . '/api.php';

return true;
