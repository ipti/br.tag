#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Gera `tests/Integration/Frontend/url-fixtures.json` usando o `CUrlManager` real do Yii 1.1
 * (mesma configuração `urlFormat => 'get'`, `showScriptName => false`, `caseSensitive => false` de `app/config/main.php`).
 *
 * Uso:
 *   docker exec tag-app php /app/tests/Integration/Frontend/generate-url-fixtures.php
 */

use Tag\Tests\Support\YiiTestBootstrapper;

require_once dirname(__DIR__, 3) . '/vendor/autoload.php';
require_once dirname(__DIR__, 2) . '/Support/YiiTestBootstrapper.php';

YiiTestBootstrapper::boot();

/**
 * Lista canônica de casos de paridade entre `Yii::app()->createUrl()` e `frontend/core/url.js`.
 *
 * @return list<array{name: string, baseUrl: string, route: string, params: array<string, mixed>}>
 */
function tagUrlFixtureCases(): array
{
    return [
        [
            'name' => 'rota simples sem parâmetros',
            'baseUrl' => '',
            'route' => 'student/student/index',
            'params' => [],
        ],
        [
            'name' => 'rota raiz com parâmetro numérico',
            'baseUrl' => '',
            'route' => 'site/login',
            'params' => ['id' => 42],
        ],
        [
            'name' => 'rota com barras iniciais e finais',
            'baseUrl' => '',
            'route' => '/grades/default/index/',
            'params' => ['classroom' => 7],
        ],
        [
            'name' => 'rota em maiúsculas preservada sem encode',
            'baseUrl' => '',
            'route' => 'Student/Student/Update',
            'params' => ['id' => 10],
        ],
        [
            'name' => 'parâmetro com espaços vira + (urlencode do PHP)',
            'baseUrl' => '',
            'route' => 'student/student/index',
            'params' => ['q' => 'João da Silva'],
        ],
        [
            'name' => 'parâmetro com acentos e pontuação UTF-8',
            'baseUrl' => '',
            'route' => 'courseplan/courseplan/index',
            'params' => ['title' => 'Educação Infantil — 1º Ano'],
        ],
        [
            'name' => 'caracteres especiais ! ~ * \' ( ) encodados em hex maiúsculo',
            'baseUrl' => '',
            'route' => 'site/contact',
            'params' => ['chars' => "!~*'()&=+/?%"],
        ],
        [
            'name' => 'parâmetro null vira string vazia',
            'baseUrl' => '',
            'route' => 'classroom/default/index',
            'params' => ['stage' => null, 'year' => 2026],
        ],
        [
            'name' => 'booleanos true e false e número zero',
            'baseUrl' => '',
            'route' => 'foods/foodmenu/index',
            'params' => ['active' => true, 'archived' => false, 'page' => 0],
        ],
        [
            'name' => 'âncora # isolada',
            'baseUrl' => '',
            'route' => 'student/student/update',
            'params' => ['#' => 'documents'],
        ],
        [
            'name' => 'âncora # combinada com parâmetros',
            'baseUrl' => '',
            'route' => 'student/student/update',
            'params' => ['id' => 15, '#' => 'tab-enrollment', 'year' => 2026],
        ],
        [
            'name' => 'âncora # com valor null gera # vazio',
            'baseUrl' => '',
            'route' => 'site/index',
            'params' => ['#' => null],
        ],
        [
            'name' => 'parâmetro r (routeVar) é descartado',
            'baseUrl' => '',
            'route' => 'grades/default/index',
            'params' => ['r' => 'site/hack', 'classroom' => 3],
        ],
        [
            'name' => 'array simples aninhado',
            'baseUrl' => '',
            'route' => 'courseplan/courseplan/save',
            'params' => ['abilities' => [10, 20, 30]],
        ],
        [
            'name' => 'objeto aninhado estilo ActiveRecord (Model[attr])',
            'baseUrl' => '',
            'route' => 'student/student/index',
            'params' => [
                'StudentIdentification' => [
                    'name' => 'Maria Clara',
                    'stage' => 14,
                ],
            ],
        ],
        [
            'name' => 'aninhamento profundo (3 níveis) com acento e null',
            'baseUrl' => '',
            'route' => 'classdiary/classes/frequency',
            'params' => [
                'Filter' => [
                    'meta' => [
                        'discipline' => 'Língua Portuguesa',
                        'empty' => null,
                    ],
                ],
            ],
        ],
        [
            'name' => 'baseUrl com subdiretório',
            'baseUrl' => '/tag',
            'route' => 'notifications/inbox/markRead',
            'params' => ['id' => 99],
        ],
        [
            'name' => 'rota vazia com parâmetros',
            'baseUrl' => '',
            'route' => '',
            'params' => ['foo' => 'bar baz'],
        ],
        [
            'name' => 'rota vazia sem parâmetros com baseUrl',
            'baseUrl' => '/tag',
            'route' => '',
            'params' => [],
        ],
    ];
}

/**
 * Executa o `CUrlManager` real para cada caso.
 *
 * @return list<array{name: string, baseUrl: string, route: string, params: array<string, mixed>, expected: string}>
 */
function tagBuildUrlFixtures(): array
{
    $fixtures = [];

    foreach (tagUrlFixtureCases() as $case) {
        $urlManager = new CUrlManager();
        $urlManager->urlFormat = CUrlManager::GET_FORMAT;
        $urlManager->showScriptName = false;
        $urlManager->caseSensitive = false;
        $urlManager->setBaseUrl($case['baseUrl']);
        $urlManager->init();

        $fixtures[] = [
            'name' => $case['name'],
            'baseUrl' => $case['baseUrl'],
            'route' => $case['route'],
            'params' => $case['params'],
            'expected' => $urlManager->createUrl($case['route'], $case['params']),
        ];
    }

    return $fixtures;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    $outputPath = __DIR__ . '/url-fixtures.json';
    $payload = [
        '_comment' => 'Gerado por tests/Integration/Frontend/generate-url-fixtures.php a partir do CUrlManager real do Yii 1.1 (urlFormat=get, showScriptName=false).',
        'cases' => tagBuildUrlFixtures(),
    ];

    file_put_contents(
        $outputPath,
        json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n",
    );

    echo 'Gerado: ' . $outputPath . ' (' . count($payload['cases']) . " casos)\n";
}
