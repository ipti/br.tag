<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Api;

use PHPUnit\Framework\TestCase;
use Sentry\Event;
use Tag\Tests\Support\YiiTestBootstrapper;

use function define;
use function defined;
use function dirname;
use function serialize;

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

        self::assertSame([], $config['modules'], 'A API não carrega gii nem módulos web.');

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
            'rules' => [],
        ], $components['urlManager']);

        self::assertSame([
            'class' => 'Tag\\Shared\\Infrastructure\\Yii\\ApiWebUser',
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
}
