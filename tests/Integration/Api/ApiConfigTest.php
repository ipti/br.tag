<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Api;

use PHPUnit\Framework\TestCase;
use Sentry\Event;
use Tag\Api\ApiModule;
use Tag\Shared\Auth\Jwt\JwtApiAuthenticator;
use Tag\Shared\Infrastructure\Yii\ApiWebUser;
use Tag\Tests\Support\YiiTestBootstrapper;

use function array_keys;
use function basename;
use function define;
use function defined;
use function dirname;
use function file_get_contents;
use function in_array;
use function is_dir;
use function is_string;
use function preg_match;
use function scandir;
use function serialize;
use function str_contains;
use function str_ends_with;
use function str_starts_with;

final class ApiConfigTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        YiiTestBootstrapper::boot();

        if (!defined('DBCONFIG')) {
            define('DBCONFIG', serialize([
                'connectionString' => 'mysql:host=localhost;dbname=test.tag.ong.br',
                'username' => 'root',
                'password' => '',
                'charset' => 'utf8mb4',
            ]));
        }
    }

    public function testApiConfigIsolatesRoutingSessionCsrfModulesAndSentryFromWeb(): void
    {
        $root = dirname(__DIR__, 3);
        /** @var array<string, mixed> $config */
        $config = require $root . '/app/config/api.php';

        self::assertIsArray($config['import']);
        self::assertNotContains('application.controllers.*', $config['import']);
        self::assertContains('application.models.*', $config['import']);

        self::assertIsArray($config['modules']);
        self::assertSame(['api'], array_keys($config['modules']), 'A API carrega apenas o módulo api, sem gii nem módulos web.');
        self::assertIsArray($config['modules']['api']);
        self::assertSame(ApiModule::class, $config['modules']['api']['class'] ?? null);
        self::assertInstanceOf(JwtApiAuthenticator::class, $config['modules']['api']['authenticator'] ?? null);

        self::assertIsArray($config['components']);
        $components = $config['components'];

        self::assertArrayNotHasKey('session', $components, 'A API não pode configurar sessão/PHPSESSID.');

        self::assertSame([
            'class' => 'CHttpRequest',
            'enableCsrfValidation' => false,
            'enableCookieValidation' => false,
        ], $components['request']);

        self::assertIsArray($components['urlManager']);
        $urlManager = $components['urlManager'];
        self::assertSame('path', $urlManager['urlFormat'] ?? null);
        self::assertFalse($urlManager['showScriptName'] ?? null);
        self::assertFalse($urlManager['caseSensitive'] ?? null);
        self::assertTrue($urlManager['useStrictParsing'] ?? null);
        self::assertSame('__route', $urlManager['routeVar'] ?? null);

        self::assertIsArray($urlManager['rules'] ?? null);
        /** @var list<mixed> $rules */
        $rules = $urlManager['rules'];
        self::assertNotSame([], $rules);
        foreach ($rules as $rule) {
            self::assertIsArray($rule, 'Toda regra de api.php deve ser uma regra explícita em array com verbo.');
            self::assertTrue(is_string($rule[0] ?? null) && str_starts_with($rule[0], 'api/'), 'Toda rota de api.php deve apontar para o módulo api/.');
            self::assertTrue(is_string($rule['pattern'] ?? null) && str_starts_with($rule['pattern'], 'api/'), 'Todo pattern de api.php deve começar com api/.');
            self::assertTrue(is_string($rule['verb'] ?? null) && $rule['verb'] !== '', 'Toda regra de api.php deve declarar verb explícito.');
        }

        self::assertContains(['api/v1/ping/index', 'pattern' => 'api/v1/ping', 'verb' => 'GET'], $rules);
        self::assertContains(['api/v1/oauth/token', 'pattern' => 'api/v1/oauth/token', 'verb' => 'POST'], $rules);
        foreach (['login', 'refresh', 'logout', 'context'] as $authAction) {
            self::assertContains(['api/v1/auth/' . $authAction, 'pattern' => 'api/v1/auth/' . $authAction, 'verb' => 'POST'], $rules);
        }
        self::assertContains(['api/v1/auth/methodNotAllowed', 'pattern' => 'api/v1/auth/<action:(login|refresh|logout|context)>', 'verb' => 'GET, PUT, PATCH, DELETE, HEAD'], $rules);
        self::assertContains(['api/v1/me/index', 'pattern' => 'api/v1/me', 'verb' => 'GET'], $rules);
        self::assertContains(['api/v1/me/classrooms', 'pattern' => 'api/v1/me/classrooms', 'verb' => 'GET'], $rules);
        self::assertContains(['api/v1/me/methodNotAllowed', 'pattern' => 'api/v1/me', 'verb' => 'POST, PUT, PATCH, DELETE'], $rules);
        self::assertContains(['api/v1/me/methodNotAllowed', 'pattern' => 'api/v1/me/classrooms', 'verb' => 'POST, PUT, PATCH, DELETE'], $rules);
        self::assertContains(['api/v1/foodrequests/acceptedItems', 'pattern' => 'api/v1/food-requests/<id:[0-9a-fA-F-]{36}>/accepted-items', 'verb' => 'POST'], $rules);
        self::assertContains(['api/v1/foodrequests/receivedItems', 'pattern' => 'api/v1/food-requests/<id:[0-9a-fA-F-]{36}>/received-items', 'verb' => 'POST'], $rules);

        self::assertSame([
            'class' => ApiWebUser::class,
        ], $components['user']);

        self::assertSame([
            'errorAction' => null,
        ], $components['errorHandler']);

        self::assertIsArray($components['log']);
        self::assertIsArray($components['log']['routes']);
        foreach ($components['log']['routes'] as $route) {
            self::assertIsArray($route);
            self::assertNotSame('CProfileLogRoute', $route['class'] ?? null);
            self::assertNotSame('CWebLogRoute', $route['class'] ?? null);
        }

        self::assertIsArray($components['sentry']);
        self::assertNull($components['sentry']['jsDsn'], 'A API não pode herdar jsDsn nem instanciar CClientScript/Raven.js.');
        self::assertIsArray($components['sentry']['options']);
        $beforeSend = $components['sentry']['options']['before_send'];
        self::assertIsCallable($beforeSend);

        $event = Event::createEvent();
        $result = $beforeSend($event);
        self::assertSame($event, $result, 'before_send não pode quebrar quando não há usuário autenticado.');
    }

    public function testWebMainConfigDoesNotRegisterApiModuleAndApiControllersFollowBaseContract(): void
    {
        $root = dirname(__DIR__, 3);
        /** @var array<string, mixed> $main */
        $main = require $root . '/app/config/main.php';

        self::assertIsArray($main['modules']);
        self::assertArrayNotHasKey('api', $main['modules'], 'O módulo api não pode ser registrado no app web (main.php).');
        self::assertFalse(in_array('api', $main['modules'], true), 'O módulo api não pode ser listado no app web (main.php).');

        $controllers = self::collectPhpControllers($root . '/app/modules/api/controllers');
        self::assertNotSame([], $controllers);

        foreach ($controllers as $file) {
            $source = (string) file_get_contents($file);
            self::assertFalse(str_contains($source, 'Yii::app()->end('), 'Controller da API não pode chamar Yii::app()->end(): ' . $file);

            if (basename($file) === 'ApiController.php') {
                continue;
            }

            self::assertSame(
                1,
                preg_match('/^\s*(?:abstract\s+|final\s+)?class\s+\w+\s+extends\s+ApiController\b/m', $source),
                'Todo controller de endpoint da API precisa estender ApiController: ' . $file,
            );
        }
    }

    /**
     * Varredura recursiva com `scandir()` (evita perda silenciosa do `RecursiveDirectoryIterator` no virtiofs).
     *
     * @return list<string>
     */
    private static function collectPhpControllers(string $dir): array
    {
        $entries = scandir($dir);
        if ($entries === false) {
            return [];
        }

        $files = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                foreach (self::collectPhpControllers($path) as $nested) {
                    $files[] = $nested;
                }
            } elseif (str_ends_with($entry, 'Controller.php')) {
                $files[] = $path;
            }
        }

        return $files;
    }
}
