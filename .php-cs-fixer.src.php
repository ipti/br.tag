<?php

declare(strict_types=1);

$dirs = array_values(array_filter([
    __DIR__ . '/app/src',
    __DIR__ . '/tests/Unit',
    __DIR__ . '/tests/Integration',
    __DIR__ . '/tests/Support',
], 'is_dir'));

$finder = PhpCsFixer\Finder::create();

if ($dirs !== []) {
    $finder->in($dirs);
} else {
    $finder->append([]);
}

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setCacheFile(__DIR__ . '/.php-cs-fixer.src.cache')
    ->setRules([
        // Nota: friendsofphp/php-cs-fixer esta travado em 3.9.5 (ate R1-TEST-01 atualizar o PHPUnit),
        // versao em que @PER-CS2.0 ainda nao existe; trocar '@PSR12' por '@PER-CS2.0' assim que subir para >= 3.35.
        '@PSR12' => true,
        'declare_strict_types' => true,
        'ordered_imports' => [
            'sort_algorithm' => 'alpha',
            'imports_order' => ['class', 'function', 'const'],
        ],
        'no_unused_imports' => true,
        'global_namespace_import' => [
            'import_classes' => true,
            'import_constants' => true,
            'import_functions' => true,
        ],
    ])
    ->setFinder($finder)
    ->setLineEnding("\n");
