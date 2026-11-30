<?php

declare(strict_types=1);

namespace Tag\Tests\Support;

use Yii;

use function class_exists;
use function define;
use function defined;
use function dirname;
use function error_reporting;

use const E_ALL;

/**
 * Inicializa a aplicacao Yii de console para a suite Integration, sem carregar instance.php.
 */
final class YiiTestBootstrapper
{
    private static bool $booted = false;

    public static function boot(?string $rootDir = null): void
    {
        if (self::$booted) {
            return;
        }

        $root = $rootDir ?? dirname(__DIR__, 2);

        defined('YII_DEBUG') || define('YII_DEBUG', true);
        defined('YII_TRACE_LEVEL') || define('YII_TRACE_LEVEL', 3);
        defined('YII_ENABLE_ERROR_HANDLER') || define('YII_ENABLE_ERROR_HANDLER', false);
        defined('YII_ENABLE_EXCEPTION_HANDLER') || define('YII_ENABLE_EXCEPTION_HANDLER', false);
        defined('INSTANCE') || define('INSTANCE', 'TEST');
        defined('GLOGALGROUP') || define('GLOGALGROUP', 0);

        if (!class_exists(Yii::class, false)) {
            require_once $root . '/vendor/yiisoft/yii/framework/yii.php';
        }

        if (!defined('TAG_VERSION')) {
            require_once $root . '/config.php';
        }

        // config.php reduz error_reporting; restaurar E_ALL para que o PHPUnit capture warnings e deprecations.
        error_reporting(E_ALL);

        if (Yii::app() === null) {
            /** @var array<string, mixed> $config */
            $config = require $root . '/app/config/test.php';
            Yii::createConsoleApplication($config);
        }

        self::$booted = true;
    }
}
