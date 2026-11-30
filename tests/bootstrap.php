<?php

declare(strict_types=1);

use Tag\Tests\Support\YiiTestBootstrapper;

$rootDir = dirname(__DIR__);

require_once $rootDir . '/vendor/autoload.php';

/**
 * A suite Unit nao carrega o Yii. Para a suite Integration (detectada pelos argumentos
 * do PHPUnit ou pela variavel de ambiente TAG_LOAD_YII=1), o Yii e inicializado aqui.
 * Quando o PHPUnit roda sem filtro de suite, IntegrationTestCase garante o boot sob demanda.
 */
$shouldBootYii = filter_var(getenv('TAG_LOAD_YII'), FILTER_VALIDATE_BOOL);

if (!$shouldBootYii && isset($_SERVER['argv']) && is_array($_SERVER['argv'])) {
    $args = $_SERVER['argv'];
    foreach ($args as $index => $arg) {
        if (!is_string($arg)) {
            continue;
        }

        if (
            $arg === '--testsuite=Integration'
            || str_contains($arg, 'tests/Integration')
            || str_contains($arg, 'tests\\Integration')
        ) {
            $shouldBootYii = true;
            break;
        }

        if ($arg === '--testsuite' && isset($args[$index + 1]) && $args[$index + 1] === 'Integration') {
            $shouldBootYii = true;
            break;
        }
    }
}

if ($shouldBootYii) {
    YiiTestBootstrapper::boot($rootDir);
}
