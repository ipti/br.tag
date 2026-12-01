<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Shared\Frontend;

use CController;
use CInlineAction;
use CWebModule;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Shared\Frontend\ViteManifestException;
use Tag\Tests\Support\YiiTestBootstrapper;
use TFrontend;
use Yii;

use function json_decode;
use function preg_match;

use const JSON_THROW_ON_ERROR;

/**
 * Parte do TFrontend que não precisa de uma aplicação web (CClientScript): o jsonScript e a validação de nomes.
 * O registro de entradas e estilos no CClientScript é conferido no smoke web do card (R2-FRONT-01).
 *
 * O TFrontend é carregado pelo autoload do Yii (app/config/parts/imports.php, que o app de teste também usa).
 */
final class TFrontendTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        YiiTestBootstrapper::boot();
    }

    public function testJsonScriptEmitsAnApplicationJsonScriptThatParsesBack(): void
    {
        $value = ['lessonId' => 42, 'title' => 'Aula de Ciências', 'tags' => ['a', 'b']];

        $html = TFrontend::jsonScript('macete-config', $value);

        self::assertStringStartsWith('<script type="application/json" id="macete-config">', $html);
        self::assertSame($value, $this->contentOf($html), 'JSON.parse(el.textContent) recupera o valor.');
        self::assertStringNotContainsString('CDATA', $html, 'CHtml::script() envolveria o JSON em CDATA e o quebraria.');
    }

    public function testJsonScriptNeverLetsAClosingScriptTagEscape(): void
    {
        $text = '</script><script>alert(1)</script>';

        $html = TFrontend::jsonScript('x', ['nome' => $text]);

        $raw = $this->rawContentOf($html);
        self::assertStringNotContainsString('</script', $raw, 'um </script dentro do texto fecharia a tag');
        self::assertStringNotContainsString('<', $raw);
        self::assertStringNotContainsString('>', $raw);
        self::assertSame(['nome' => $text], $this->contentOf($html));
    }

    public function testJsonScriptEscapesAmpersandAndQuotes(): void
    {
        $value = ['a' => 'A & B', 'b' => "aspas \" e '"];

        $html = TFrontend::jsonScript('x', $value);

        $raw = $this->rawContentOf($html);
        self::assertStringNotContainsString('&', $raw);
        self::assertStringNotContainsString("'", $raw);
        self::assertSame($value, $this->contentOf($html));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function scalars(): iterable
    {
        yield 'null' => [null];
        yield 'verdadeiro' => [true];
        yield 'número' => [3.5];
        yield 'texto' => ['texto'];
        yield 'lista vazia' => [[]];
    }

    #[DataProvider('scalars')]
    public function testJsonScriptHandlesScalarsAndEmptyValues(mixed $value): void
    {
        self::assertSame($value, $this->contentOf(TFrontend::jsonScript('x', $value)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidIds(): iterable
    {
        yield 'vazio' => [''];
        yield 'começa com número' => ['1abc'];
        yield 'com aspas' => ['a"onload="x'];
        yield 'com espaço' => ['a b'];
        yield 'com sinal de menor' => ['a<b'];
    }

    #[DataProvider('invalidIds')]
    public function testJsonScriptRejectsAnUnsafeId(string $id): void
    {
        $this->expectException(InvalidArgumentException::class);

        TFrontend::jsonScript($id, []);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidEntryNames(): iterable
    {
        yield 'sobe pasta' => ['../../etc/passwd'];
        yield 'caminho absoluto' => ['/pages/x.js'];
        yield 'com aspas' => ['pages/x".js'];
        yield 'com espaço' => ['pages/x y.js'];
        yield 'vazio' => [''];
    }

    #[DataProvider('invalidEntryNames')]
    public function testRegisterEntryRejectsAnInvalidEntryName(string $entry): void
    {
        $this->expectException(ViteManifestException::class);

        TFrontend::registerEntry($entry);
    }

    #[DataProvider('invalidEntryNames')]
    public function testRegisterStyleRejectsAnInvalidEntryName(string $entry): void
    {
        $this->expectException(ViteManifestException::class);

        TFrontend::registerStyle($entry);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function stylesheetNames(): iterable
    {
        yield 'scss' => ['styles/main.scss'];
        yield 'css' => ['styles/legacy.css'];
    }

    #[DataProvider('stylesheetNames')]
    public function testRegisterEntryRefusesAStylesheet(string $entry): void
    {
        $this->expectException(ViteManifestException::class);
        $this->expectExceptionMessageMatches('~registerStyle~');

        TFrontend::registerEntry($entry);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function scriptNames(): iterable
    {
        yield 'página' => ['pages/macete/x.js'];
        yield 'entrada global' => ['entries/app.js'];
    }

    #[DataProvider('scriptNames')]
    public function testRegisterStyleRefusesAScript(string $entry): void
    {
        $this->expectException(ViteManifestException::class);
        $this->expectExceptionMessageMatches('~registerEntry~');

        TFrontend::registerStyle($entry);
    }

    public function testTheDevServerNeverTurnsOnByItselfInTests(): void
    {
        // build/hot só existe enquanto o `npm run dev` roda; sem ele (ou sem TAG_DEBUG) o modo desenvolvimento é null.
        self::assertNull(TFrontend::devServerUrl());
    }

    public function testBodyClassFormatsModuleControllerActionAndExtraClasses(): void
    {
        $module = new class ('macete', Yii::app()) extends CWebModule {};
        $controller = new CController('lessonsplan', $module);
        $controller->setAction(new CInlineAction($controller, 'create'));

        self::assertSame('tag-m-macete tag-p-macete-lessonsplan-create', TFrontend::bodyClass('', $controller));
        self::assertSame('portal tag-m-macete tag-p-macete-lessonsplan-create', TFrontend::bodyClass('portal', $controller));
    }

    public function testBodyClassHandlesRootControllerMissingActionFallbackAndEscaping(): void
    {
        $rootController = new CController('site');
        self::assertSame('login tag-m-app', TFrontend::bodyClass(' login ', $rootController));

        // Sem controller (console app / erro antes do roteamento): cai no módulo app.
        self::assertSame('tag-m-app', TFrontend::bodyClass());

        // Escapa caracteres perigosos em classes extras.
        self::assertSame('portal&quot;&gt; tag-m-app', TFrontend::bodyClass('portal">', $rootController));
    }

    /** O conteúdo do <script>, como o navegador o leria: JSON.parse(el.textContent). */
    private function contentOf(string $html): mixed
    {
        return json_decode($this->rawContentOf($html), true, 512, JSON_THROW_ON_ERROR);
    }

    private function rawContentOf(string $html): string
    {
        self::assertSame(1, preg_match('~^<script [^>]*>(.*)</script>$~s', $html, $match), 'a saída deve ser uma única tag <script>');

        return $match[1];
    }
}
