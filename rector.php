<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

$paths = array_values(array_filter([
    __DIR__ . '/app/src',
    __DIR__ . '/tests',
], 'is_dir'));

return RectorConfig::configure()
    ->withPaths($paths)
    ->withSkip([
        __DIR__ . '/tests/_support',
        __DIR__ . '/tests/_output',
        __DIR__ . '/tests/acceptance',
        __DIR__ . '/tests/robots',
        __DIR__ . '/tests/builders',
        __DIR__ . '/tests/scripts',
        __DIR__ . '/tests/_data',
        __DIR__ . '/vendor',
        __DIR__ . '/app/vendor',
    ])
    ->withPhpSets(php83: true)
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
    );
