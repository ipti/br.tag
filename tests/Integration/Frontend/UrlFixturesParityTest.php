<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Frontend;

use CUrlManager;
use PHPUnit\Framework\TestCase;
use Tag\Tests\Support\YiiTestBootstrapper;

use function count;
use function file_get_contents;
use function is_array;
use function is_string;
use function json_decode;

use const JSON_THROW_ON_ERROR;

/**
 * Garante que `tests/Integration/Frontend/url-fixtures.json` permanece fiel ao `CUrlManager` real do Yii 1.1
 * (`urlFormat => 'get'`, `showScriptName => false`, `caseSensitive => false`).
 */
final class UrlFixturesParityTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        YiiTestBootstrapper::boot();
    }

    public function testFixturesMatchRealYiiUrlManager(): void
    {
        $raw = (string) file_get_contents(__DIR__ . '/url-fixtures.json');
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        $cases = $decoded['cases'] ?? null;
        self::assertIsArray($cases);
        self::assertGreaterThanOrEqual(15, count($cases));

        foreach ($cases as $case) {
            self::assertIsArray($case);
            $name = $case['name'] ?? '';
            $baseUrl = $case['baseUrl'] ?? '';
            $route = $case['route'] ?? '';
            $params = $case['params'] ?? [];
            $expected = $case['expected'] ?? '';

            self::assertTrue(is_string($name) && is_string($baseUrl) && is_string($route) && is_string($expected));
            self::assertTrue(is_array($params));

            $urlManager = new CUrlManager();
            $urlManager->urlFormat = CUrlManager::GET_FORMAT;
            $urlManager->showScriptName = false;
            $urlManager->caseSensitive = false;
            $urlManager->setBaseUrl($baseUrl);
            $urlManager->init();

            self::assertSame(
                $expected,
                $urlManager->createUrl($route, $params),
                'Fixture divergente do CUrlManager real: ' . $name,
            );
        }
    }
}
