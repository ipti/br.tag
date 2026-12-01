<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Api;

use PHPUnit\Framework\TestCase;
use Sentry\Event;
use Tag\Api\ApiModule;
use Tag\Shared\Infrastructure\Yii\ApiWebUser;
use Tag\Tests\Support\YiiTestBootstrapper;

use function define;
use function defined;
use function dirname;
use function file_get_contents;
use function glob;
use function in_array;
use function preg_match;
use function serialize;
use function str_contains;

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

        self::assertSame([
            'api' => [
                'class' => ApiModule::class,
            ],
        ], $config['modules'], 'A API carrega apenas o módulo api, sem gii nem módulos web.');

        self::assertIsArray($config['components']);
        $components = $config['components'];

        self::assertArrayNotHasKey('session', $components, 'A API não pode configurar sessão/PHPSESSID.');

        self::assertSame([
            'class' => 'CHttpRequest',
            'enableCsrfValidation' => false,
            'enableCookieValidation' => false,
        ], $components['request']);

        self::assertSame([
            'urlFormat' => 'path',
            'showScriptName' => false,
            'caseSensitive' => false,
            'useStrictParsing' => true,
            'routeVar' => '__route',
            'rules' => [
                ['api/v1/ping/index', 'pattern' => 'api/v1/ping', 'verb' => 'GET'],
            ],
        ], $components['urlManager']);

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

        $found = glob($root . '/app/modules/api/controllers/*/*Controller.php');
        $versionedControllers = $found !== false ? $found : [];
        self::assertNotSame([], $versionedControllers);
        foreach ($versionedControllers as $file) {
            $source = (string) file_get_contents($file);
            self::assertSame(
                1,
                preg_match('/^\s*(?:abstract\s+|final\s+)?class\s+\w+\s+extends\s+ApiController\b/m', $source),
                'Todo controller de endpoint da API precisa estender ApiController: ' . $file,
            );
            self::assertFalse(str_contains($source, 'Yii::app()->end('), 'Controller da API não pode chamar Yii::app()->end(): ' . $file);
        }
    }
}
