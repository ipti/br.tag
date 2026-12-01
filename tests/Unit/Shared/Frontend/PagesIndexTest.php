<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Frontend;

use PHPUnit\Framework\TestCase;

use function array_filter;
use function array_map;
use function array_values;
use function basename;
use function dirname;
use function file_get_contents;
use function glob;
use function preg_match;
use function preg_match_all;
use function sort;
use function substr;

/**
 * `sass/scss/pages/_index.scss` encaminha (@forward) um parcial por módulo, em ordem alfabética (R3-CSS-01). Parcial sem linha no
 * índice, ou linha sem parcial, ou parcial sem o escopo `.tag-m-<módulo>` declarado, reprova.
 */
final class PagesIndexTest extends TestCase
{
    private static function pagesDir(): string
    {
        return dirname(__DIR__, 4) . '/sass/scss/pages';
    }

    /** @return list<string> módulos que têm parcial (`_<módulo>.scss`), em ordem alfabética */
    private static function partials(): array
    {
        $names = array_map(
            static fn (string $file): string => substr(basename($file, '.scss'), 1),
            glob(self::pagesDir() . '/_*.scss') ?: [],
        );
        $names = array_values(array_filter($names, static fn (string $name): bool => $name !== 'index'));
        sort($names);

        return $names;
    }

    public function testOIndiceImportaUmaLinhaPorParcialEmOrdemAlfabetica(): void
    {
        preg_match_all("/^@forward '([a-z0-9-]+)';$/m", (string) file_get_contents(self::pagesDir() . '/_index.scss'), $found);

        self::assertSame(self::partials(), $found[1]);
    }

    public function testMainCarregaOIndiceAntesDoHelpers(): void
    {
        $main = (string) file_get_contents(dirname(__DIR__, 4) . '/sass/scss/main.scss');

        self::assertGreaterThan(0, (int) strpos($main, "@use 'pages';"), 'main.scss deve carregar o índice com @use.');
        self::assertLessThan((int) strpos($main, "@use 'helpers';"), (int) strpos($main, "@use 'pages';"), 'O índice vem antes de _helpers.');
    }

    public function testExisteUmParcialParaOModuloApp(): void
    {
        self::assertContains('app', self::partials(), 'Os controllers da raiz formam o módulo app.');
    }

    public function testCadaParcialDeclaraOEscopoDoModulo(): void
    {
        foreach (self::partials() as $module) {
            $content = (string) file_get_contents(self::pagesDir() . "/_{$module}.scss");

            self::assertSame(1, preg_match('/Escopo obrigatório: \.tag-m-' . $module . ';/', $content), "_{$module}.scss sem o cabeçalho de escopo");
        }
    }
}
