#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Inventario estatico de controllers e actions do TAG (Yii 1.1) em JSON.
 *
 * Uso:
 *   php scripts/inventory-actions.php [--out=<arquivo|->] [--root=<pasta>] [--module=<id>]
 *
 * Via Composer:
 *   composer run inventory:actions -- --out=/tmp/inventory.json
 *
 * Heuristicas de classificacao de acesso por action (campo `access` e `publicRoute`):
 * - `none`: controller nao possui `filters()` com `'accessControl'` (mesmo que defina `accessRules()`).
 *   `publicRoute` = true.
 * - `public`: `filters()` possui `'accessControl'` e a primeira regra `allow` aplicavel a action
 *   usa `users => ['*']` (ou nao restringe `users`, `roles` nem `expression`). `publicRoute` = true.
 * - `authenticated`: primeira regra `allow` aplicavel usa `users => ['@']`, sem `roles` nem `expression`.
 *   `publicRoute` = false.
 * - `restricted`: primeira regra aplicavel e `allow` com `roles`, `expression` ou usuarios especificos,
 *   ou a action cai em `deny` para `'*'`. `publicRoute` = false.
 * - `unknown`: `accessRules()` ausente ou com estrutura dinamica nao interpretavel estaticamente
 *   (ex.: `actions` ou `users` montados por variavel/chamada), ou nenhuma regra cobriu a action.
 *   `publicRoute` = false.
 *
 * Determinismo em fixtures:
 * - Quando `--root` aponta para um diretorio sem `.git` (como `tests/_data/inventory-fixtures`),
 *   `generatedAt` e `gitCommit` saem como `null` para permitir comparacao exata via `diff`.
 */

require_once __DIR__ . '/lib/Inventory/AccessRuleEvaluator.php';
require_once __DIR__ . '/lib/Inventory/ControllerAnalyzer.php';
require_once __DIR__ . '/lib/Inventory/InventoryRunner.php';

use Tag\Scripts\Inventory\ControllerAnalyzer;
use Tag\Scripts\Inventory\InventoryRunner;

$rootDir = dirname(__DIR__);
$outPath = '-';
$moduleFilter = null;

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--help' || $arg === '-h') {
        echo "Uso: php scripts/inventory-actions.php [--out=<arquivo|->] [--root=<pasta>] [--module=<id>]\n";
        exit(0);
    }
    if (str_starts_with($arg, '--out=')) {
        $outPath = substr($arg, 6);
        continue;
    }
    if (str_starts_with($arg, '--root=')) {
        $rootDir = substr($arg, 7);
        continue;
    }
    if (str_starts_with($arg, '--module=')) {
        $moduleFilter = substr($arg, 9);
        continue;
    }
    fwrite(STDERR, "Opcao desconhecida: {$arg}\n");
    exit(1);
}

if (!is_dir($rootDir)) {
    fwrite(STDERR, "Diretorio raiz nao encontrado: {$rootDir}\n");
    exit(1);
}

$runner = new InventoryRunner(new ControllerAnalyzer());
$inventory = $runner->run($rootDir, $moduleFilter);
$json = json_encode($inventory, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";

if ($outPath === '-' || $outPath === '') {
    echo $json;
    exit(0);
}

$outDir = dirname($outPath);
if (!is_dir($outDir) && !mkdir($outDir, 0775, true) && !is_dir($outDir)) {
    fwrite(STDERR, "Nao foi possivel criar diretorio de saida: {$outDir}\n");
    exit(1);
}

if (file_put_contents($outPath, $json) === false) {
    fwrite(STDERR, "Nao foi possivel gravar {$outPath}\n");
    exit(1);
}

exit(0);
