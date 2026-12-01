<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Frontend;

use PHPUnit\Framework\TestCase;

use function array_column;
use function array_count_values;
use function array_diff;
use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function dirname;
use function file_get_contents;
use function glob;
use function in_array;
use function preg_match;
use function preg_match_all;
use function str_replace;
use function strtolower;
use function substr_count;

use const PREG_SET_ORDER;

/**
 * Paridade entre os tokens do design system (`sass/scss/_tokens.scss`, variáveis Sass) e as custom properties `--t-*`
 * (`sass/scss/_custom-properties.scss`). Token sem a propriedade correspondente, ou propriedade de um token que não
 * existe mais, reprova (R3-CSS-01). Lê os arquivos-fonte: não precisa do build.
 */
final class DesignTokensParityTest extends TestCase
{
    private static function scss(string $relative): string
    {
        $content = file_get_contents(dirname(__DIR__, 4) . '/sass/scss/' . $relative);
        self::assertIsString($content, $relative);

        return $content;
    }

    /**
     * @return list<string> nomes das variáveis de `_tokens.scss`, sem o `$` e sem repetição
     */
    private static function tokenNames(): array
    {
        preg_match_all('/^\$([A-Za-z0-9-]+)\s*:/m', self::scss('_tokens.scss'), $found);

        return array_keys(array_count_values($found[1]));
    }

    /**
     * @return list<array{0: string, 1: string}> pares [nome da propriedade sem --t-, variável que ela recebe] do mapa `$tokens`
     */
    private static function mappedProperties(): array
    {
        preg_match_all("/^\s*'([a-z0-9-]+)'\s*:\s*\\$([A-Za-z0-9-]+)\s*,?\s*$/m", self::scss('_custom-properties.scss'), $found, PREG_SET_ORDER);

        return array_map(static fn (array $m): array => [$m[1], $m[2]], $found);
    }

    private static function normalize(string $name): string
    {
        return strtolower(str_replace('-', '', $name));
    }

    public function testTodoTokenTemSuaCustomProperty(): void
    {
        $mapped = array_column(self::mappedProperties(), 0, 1); // variável => nome da propriedade
        $missing = array_diff(self::tokenNames(), array_keys($mapped));

        self::assertSame([], array_values($missing), 'Tokens sem --t-* em _custom-properties.scss (acrescente a linha no mapa $tokens).');
    }

    public function testNenhumaCustomPropertyOrfa(): void
    {
        $tokens = self::tokenNames();
        $orphans = array_filter(self::mappedProperties(), static fn (array $pair): bool => !in_array($pair[1], $tokens, true));

        self::assertSame([], array_values($orphans), 'Propriedades de tokens que não existem mais em _tokens.scss.');
    }

    public function testONomeDaPropriedadeDerivaDoNomeDoToken(): void
    {
        $wrong = [];
        foreach (self::mappedProperties() as [$property, $variable]) {
            if (self::normalize($property) !== self::normalize($variable)) {
                $wrong[] = "--t-{$property} recebe \${$variable}";
            }
        }

        self::assertSame([], $wrong, 'O nome --t-* tem que ser o do token em kebab-case.');
    }

    public function testNomesDePropriedadeNaoSeRepetem(): void
    {
        $names = array_column(self::mappedProperties(), 0);
        $repeated = array_keys(array_filter(array_count_values($names), static fn (int $n): bool => $n > 1));

        self::assertSame([], $repeated);
    }

    public function testOBlocoRootSaiUmaSoVez(): void
    {
        // O parcial só é carregado por main.scss, e uma vez (@use carrega o módulo uma vez; um @import o repetiria).
        $loads = 0;
        $scssRoot = dirname(__DIR__, 4) . '/sass/scss';
        foreach ([$scssRoot . '/*.scss', $scssRoot . '/components/*.scss', $scssRoot . '/pages/*.scss'] as $pattern) {
            foreach (glob($pattern) ?: [] as $file) {
                $content = (string) file_get_contents($file);
                $loads += substr_count($content, "@use 'custom-properties'") + substr_count($content, "@import 'custom-properties'");
            }
        }

        self::assertSame(1, $loads, "'custom-properties' deve ser carregado exatamente uma vez (em main.scss).");
        self::assertSame(1, substr_count(self::scss('_custom-properties.scss'), ':root {'), 'O parcial emite um único bloco :root.');
        self::assertStringContainsString("@use 'custom-properties'", self::scss('main.scss'));
    }

    public function testBorderWidthCardTemUmaSoDeclaracao(): void
    {
        preg_match_all('/^\$borderWidthCard\s*:\s*([^;]+);/m', self::scss('_tokens.scss'), $found);

        self::assertSame(['0.5px'], $found[1], 'O valor em vigor sempre foi o da última declaração (0.5px).');
    }

    public function testSombrasUsamAlfaEmVezDeTresCanais(): void
    {
        // rgb(0, 0, 0.05) são três canais (o terceiro, azul, quase zero): preto opaco, não 5% de preto.
        self::assertSame(0, preg_match('/rgb\(\s*0\s*,\s*0\s*,\s*0?\.\d+\s*\)/', self::scss('_tokens.scss')));
    }
}
