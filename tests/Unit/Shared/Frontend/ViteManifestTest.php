<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Shared\Frontend;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Frontend\ViteManifest;
use Tag\Shared\Frontend\ViteManifestException;

use function file_put_contents;
use function json_encode;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

use const JSON_THROW_ON_ERROR;

final class ViteManifestTest extends TestCase
{
    /** Manifest no formato que o Vite 8 gera (chaves = caminho-fonte relativo a frontend/). */
    private const string REALISTIC = <<<'JSON'
        {
          "entries/app.js": {"file": "assets/app-BvRk9kiK.js", "name": "app", "src": "entries/app.js", "isEntry": true},
          "styles/main.scss": {"file": "assets/main-DomcRyKv.css", "src": "styles/main.scss", "isEntry": true},
          "_dialog-Cx12.js": {"file": "assets/dialog-Cx12.js", "name": "dialog", "css": ["assets/dialog-Qw34.css"]},
          "_http-Aa11.js": {"file": "assets/http-Aa11.js", "name": "http"},
          "pages/macete/lesson-plan-form.js": {
            "file": "assets/lesson-plan-form-Zz99.js",
            "src": "pages/macete/lesson-plan-form.js",
            "isEntry": true,
            "imports": ["_dialog-Cx12.js", "_http-Aa11.js"],
            "css": ["assets/lesson-plan-form-Pp77.css"]
          }
        }
        JSON;

    public function testResolvesASimpleEntryWithoutDependencies(): void
    {
        $entry = ViteManifest::fromJson(self::REALISTIC)->entry('entries/app.js');

        self::assertSame('assets/app-BvRk9kiK.js', $entry->file);
        self::assertSame([], $entry->css);
        self::assertSame([], $entry->imports);
        self::assertFalse($entry->isStylesheet());
    }

    public function testResolvesImportsAndCssInDependencyOrder(): void
    {
        $entry = ViteManifest::fromJson(self::REALISTIC)->entry('pages/macete/lesson-plan-form.js');

        self::assertSame('assets/lesson-plan-form-Zz99.js', $entry->file);
        self::assertSame(['assets/dialog-Cx12.js', 'assets/http-Aa11.js'], $entry->imports);
        // Primeiro o CSS das dependências, depois o da própria página (a página sobrescreve o que for compartilhado).
        self::assertSame(['assets/dialog-Qw34.css', 'assets/lesson-plan-form-Pp77.css'], $entry->css);
    }

    public function testAScssEntryIsAStylesheet(): void
    {
        $entry = ViteManifest::fromJson(self::REALISTIC)->entry('styles/main.scss');

        self::assertSame('assets/main-DomcRyKv.css', $entry->file);
        self::assertTrue($entry->isStylesheet());
    }

    public function testResolvesNestedImportsDependenciesFirst(): void
    {
        $manifest = ViteManifest::fromJson((string) json_encode([
            'pages/a.js' => ['file' => 'assets/a.js', 'imports' => ['_b.js']],
            '_b.js' => ['file' => 'assets/b.js', 'imports' => ['_c.js'], 'css' => ['assets/b.css']],
            '_c.js' => ['file' => 'assets/c.js', 'css' => ['assets/c.css']],
        ], JSON_THROW_ON_ERROR));

        $entry = $manifest->entry('pages/a.js');

        self::assertSame(['assets/c.js', 'assets/b.js'], $entry->imports, 'c (a dependência de b) vem antes de b.');
        self::assertSame(['assets/c.css', 'assets/b.css'], $entry->css);
    }

    public function testDoesNotRepeatAFileSharedByTwoPaths(): void
    {
        // a importa b e c; os dois importam d (losango): d aparece uma vez só.
        $manifest = ViteManifest::fromJson((string) json_encode([
            'pages/a.js' => ['file' => 'assets/a.js', 'imports' => ['_b.js', '_c.js']],
            '_b.js' => ['file' => 'assets/b.js', 'imports' => ['_d.js']],
            '_c.js' => ['file' => 'assets/c.js', 'imports' => ['_d.js']],
            '_d.js' => ['file' => 'assets/d.js', 'css' => ['assets/d.css']],
        ], JSON_THROW_ON_ERROR));

        $entry = $manifest->entry('pages/a.js');

        self::assertSame(['assets/d.js', 'assets/b.js', 'assets/c.js'], $entry->imports);
        self::assertSame(['assets/d.css'], $entry->css);
    }

    public function testDoesNotRepeatCssListedByTheEntryAndItsDependency(): void
    {
        $manifest = ViteManifest::fromJson((string) json_encode([
            'pages/a.js' => ['file' => 'assets/a.js', 'imports' => ['_b.js'], 'css' => ['assets/shared.css']],
            '_b.js' => ['file' => 'assets/b.js', 'css' => ['assets/shared.css']],
        ], JSON_THROW_ON_ERROR));

        self::assertSame(['assets/shared.css'], $manifest->entry('pages/a.js')->css);
    }

    public function testACircularImportDoesNotLoopForever(): void
    {
        $manifest = ViteManifest::fromJson((string) json_encode([
            'pages/a.js' => ['file' => 'assets/a.js', 'imports' => ['_b.js']],
            '_b.js' => ['file' => 'assets/b.js', 'imports' => ['pages/a.js']],
        ], JSON_THROW_ON_ERROR));

        $entry = $manifest->entry('pages/a.js');

        self::assertSame('assets/a.js', $entry->file);
        self::assertContains('assets/b.js', $entry->imports);
    }

    public function testAnImportThatIsNotInTheManifestIsIgnored(): void
    {
        $manifest = ViteManifest::fromJson((string) json_encode([
            'pages/a.js' => ['file' => 'assets/a.js', 'imports' => ['_ausente.js']],
        ], JSON_THROW_ON_ERROR));

        self::assertSame([], $manifest->entry('pages/a.js')->imports);
    }

    public function testHasTellsWhichEntriesExist(): void
    {
        $manifest = ViteManifest::fromJson(self::REALISTIC);

        self::assertTrue($manifest->has('entries/app.js'));
        self::assertFalse($manifest->has('entries/nao-existe.js'));
    }

    public function testAnUnknownEntryFailsWithAMessageThatSaysWhatToDo(): void
    {
        $manifest = ViteManifest::fromJson(self::REALISTIC);

        $this->expectException(ViteManifestException::class);
        // Só a última expectExceptionMessage vale, então o nome da entrada e o comando vão numa regex só.
        $this->expectExceptionMessageMatches('~"pages/macete/outra\.js".*composer front:build~s');

        $manifest->entry('pages/macete/outra.js');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function baseUrls(): iterable
    {
        yield 'padrão' => ['/build/', '/build/assets/app.js'];
        yield 'sem barra no fim' => ['/build', '/build/assets/app.js'];
        yield 'subpasta' => ['/tag/build/', '/tag/build/assets/app.js'];
    }

    #[DataProvider('baseUrls')]
    public function testAssetUrlJoinsTheBaseAndTheFile(string $base, string $expected): void
    {
        $manifest = ViteManifest::fromJson('{}', $base);

        self::assertSame($expected, $manifest->assetUrl('assets/app.js'));
        self::assertSame($expected, $manifest->assetUrl('/assets/app.js'), 'barra no começo do arquivo não duplica');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidManifests(): iterable
    {
        yield 'JSON quebrado' => ['{"entries/app.js": '];
        yield 'não é objeto' => ['"texto"'];
        yield 'entrada sem file' => ['{"pages/a.js": {"src": "pages/a.js"}}'];
        yield 'file vazio' => ['{"pages/a.js": {"file": ""}}'];
        yield 'entrada não é objeto' => ['{"pages/a.js": "assets/a.js"}'];
        yield 'css não é lista' => ['{"pages/a.js": {"file": "assets/a.js", "css": "assets/a.css"}}'];
        yield 'imports com número' => ['{"pages/a.js": {"file": "assets/a.js", "imports": [1]}}'];
    }

    #[DataProvider('invalidManifests')]
    public function testRejectsAnInvalidManifest(string $json): void
    {
        $this->expectException(ViteManifestException::class);

        ViteManifest::fromJson($json);
    }

    public function testFromFileFailsClearlyWhenThereIsNoBuild(): void
    {
        $this->expectException(ViteManifestException::class);
        $this->expectExceptionMessage('composer front:build');

        ViteManifest::fromFile(sys_get_temp_dir() . '/nao-existe-' . 'manifest.json');
    }

    public function testFromFileReadsTheManifest(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'vite-manifest');
        self::assertIsString($path);

        try {
            file_put_contents($path, self::REALISTIC);

            $entry = ViteManifest::fromFile($path)->entry('entries/app.js');

            self::assertSame('assets/app-BvRk9kiK.js', $entry->file);
        } finally {
            unlink($path);
        }
    }
}
