<?php

use Tag\Shared\Frontend\BodyClass;
use Tag\Shared\Frontend\DataTable\TableDefaults;
use Tag\Shared\Frontend\ViteManifest;
use Tag\Shared\Frontend\ViteManifestException;

/**
 * TFrontend — liga as views PHP ao build do Vite (frontend/ → build/).
 *
 * Fachada estática no estilo do TUrlBridge. A leitura do manifest e a resolução das dependências ficam em
 * Tag\Shared\Frontend\ViteManifest (puro, testado); aqui só se registra o resultado no CClientScript.
 *
 * Uso numa view (o caminho é o do arquivo-fonte relativo a frontend/):
 *
 *   TFrontend::registerEntry('pages/macete/lesson-plan-form.js');
 *   TFrontend::registerStyle('styles/main.scss');
 *   echo TFrontend::jsonScript('macete-config', ['lessonId' => $model->id]);
 *
 * No JavaScript, a configuração sai do mesmo elemento, sem `var x = <?= json_encode(...) ?>`:
 *
 *   const config = JSON.parse(document.getElementById('macete-config').textContent);
 *
 * Modo desenvolvimento: com TAG_DEBUG ligado (variável de ambiente YII_DEBUG; no web o YII_DEBUG do Yii é sempre falso)
 * e o arquivo build/hot presente (gravado pelo `npm run dev` enquanto o servidor do Vite está no ar), os arquivos
 * vêm do servidor do Vite, com recarga automática. Sem isso, vêm de build/, pelo manifest.
 */
class TFrontend
{
    private const BUILD_DIR = '/build';

    private const ENTRY_PATTERN = '~^[A-Za-z0-9_./@-]+$~';

    private static ?ViteManifest $manifest = null;

    private static ?ViteManifest $bridgeManifest = null;

    /**
     * Carrega uma entrada JavaScript como módulo (`<script type="module">`), com o CSS e o `modulepreload` das
     * dependências.
     *
     * @param string $entry    caminho relativo a frontend/, por exemplo `pages/macete/lesson-plan-form.js`
     * @param int    $position onde o script entra (CClientScript::POS_END por padrão: módulos esperam o DOM)
     */
    public static function registerEntry(string $entry, int $position = CClientScript::POS_END): void
    {
        self::assertEntryName($entry);
        self::assertKind($entry, false);
        $clientScript = self::clientScript();
        $devServer = self::devServerUrl();

        if ($devServer !== null) {
            $clientScript->registerScriptFile($devServer . '/@vite/client', CClientScript::POS_HEAD, ['type' => 'module']);
            $clientScript->registerScriptFile($devServer . '/' . $entry, $position, ['type' => 'module']);

            return;
        }

        $manifest = self::manifest();
        $resolved = $manifest->entry($entry);

        foreach ($resolved->css as $file) {
            $clientScript->registerCssFile($manifest->assetUrl($file));
        }
        foreach ($resolved->imports as $file) {
            $clientScript->registerLinkTag('modulepreload', null, $manifest->assetUrl($file));
        }
        $clientScript->registerScriptFile($manifest->assetUrl($resolved->file), $position, ['type' => 'module']);
    }

    /**
     * Carrega uma folha de estilo (`styles/*.scss`). No modo desenvolvimento ela entra como módulo, porque o Vite
     * injeta o CSS por JavaScript; em produção entra como <link rel="stylesheet"> do arquivo gerado.
     *
     * @param string $entry caminho relativo a frontend/, por exemplo `styles/main.scss`
     */
    public static function registerStyle(string $entry): void
    {
        self::assertEntryName($entry);
        self::assertKind($entry, true);
        $clientScript = self::clientScript();
        $devServer = self::devServerUrl();

        if ($devServer !== null) {
            $clientScript->registerScriptFile($devServer . '/@vite/client', CClientScript::POS_HEAD, ['type' => 'module']);
            $clientScript->registerScriptFile($devServer . '/' . $entry, CClientScript::POS_HEAD, ['type' => 'module']);

            return;
        }

        $manifest = self::manifest();
        $resolved = $manifest->entry($entry);
        $clientScript->registerCssFile($manifest->assetUrl($resolved->file));
        foreach ($resolved->css as $file) {
            $clientScript->registerCssFile($manifest->assetUrl($file));
        }
    }

    /**
     * Devolve a tag <script> da ponte legada (script clássico, sem módulo) para as páginas que ainda dependem de
     * jQuery e dos scripts de js/. É sempre do build (a ponte não passa pelo servidor de desenvolvimento).
     */
    public static function legacyBridgeTag(): string
    {
        if (self::$bridgeManifest === null) {
            self::$bridgeManifest = ViteManifest::fromFile(
                self::buildPath('/bridge/.vite/manifest.json'),
                self::baseUrl() . 'bridge/',
            );
        }

        $entry = self::$bridgeManifest->entry('legacy-bridge/index.js');

        return CHtml::scriptFile(self::$bridgeManifest->assetUrl($entry->file));
    }

    /** URL pública de um arquivo do build (o caminho do manifest, como `assets/app-BvRk9kiK.js`). */
    public static function assetUrl(string $file): string
    {
        return self::manifest()->assetUrl($file);
    }

    /**
     * Emite `<script type="application/json" id="...">` com o valor codificado. O navegador não executa esse tipo de
     * script, e o JSON é escapado (`<`, `>`, `&`, aspas simples e duplas) para um `</script>` dentro de um texto
     * nunca fechar a tag. `CHtml::script()` não serve: ele envolve o conteúdo em CDATA e quebra o JSON.
     *
     * @throws InvalidArgumentException se o id não for um identificador simples
     */
    public static function jsonScript(string $id, mixed $value): string
    {
        if (preg_match('~^[A-Za-z][A-Za-z0-9_.:-]*$~', $id) !== 1) {
            throw new InvalidArgumentException('O id do jsonScript deve ser um identificador simples (letras, números, _ . : -).');
        }

        $json = json_encode(
            $value,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
        );

        return CHtml::tag('script', ['type' => 'application/json', 'id' => $id], $json, true);
    }

    /**
     * Configuração global da página, no mesmo formato do jsonScript (id `tag-layout-config`). Só o que não é
     * sensível: nada de usuário, sessão ou token. Cada card acrescenta o que precisar em `$extra`.
     *
     * @param array<string, mixed> $extra
     */
    public static function layoutConfig(array $extra = []): string
    {
        return self::jsonScript('tag-layout-config', $extra + [
            'baseUrl' => rtrim((string) Yii::app()->getBaseUrl(), '/'),
            'buildUrl' => self::baseUrl(),
        ]);
    }

    /**
     * Padrão das tabelas `.js-tag-table` para a rota atual: o contrato `data-tag-table` da página (coluna de ações,
     * texto da busca, modo servidor de alunos, estoque, filtros do inventário) mais as imagens do tema. O cálculo por
     * rota é de `TableDefaults::forRoute()` (puro, testado); aqui só entram a rota, a URL de alunos e o tema.
     *
     * @return array<string, mixed>
     */
    public static function tableDefaults(): array
    {
        $app = Yii::app();
        $controller = $app instanceof CWebApplication ? $app->getController() : null;
        $route = $controller instanceof CController ? (string) $controller->getRoute() : '';

        $spec = TableDefaults::forRoute($route, (string) $app->createUrl('student/student/getstudentajax'));

        $theme = $app->getTheme();
        if ($theme !== null) {
            $spec['assets'] = [
                'searchIcon' => $theme->getBaseUrl() . '/img/search-icon.svg',
                'loadingIcon' => $theme->getBaseUrl() . '/img/loadingTag.gif',
            ];
        }

        return $spec;
    }

    /**
     * `<script type="application/json" id="tag-table-defaults">` com o padrão das tabelas da página (ver
     * `tableDefaults()`). O componente `frontend/components/datatable.js` o lê para as tabelas sem `data-tag-table`.
     * Vai no layout, uma vez por página.
     */
    public static function tableDefaultsScript(): string
    {
        // (object): sem regra para a rota, o JSON sai `{}` e não `[]`
        return self::jsonScript('tag-table-defaults', (object) self::tableDefaults());
    }

    /**
     * Classes CSS do `<body>` para a rota atual (`tag-m-<módulo> tag-p-<módulo>-<controller>-<ação>`),
     * delegando o cálculo puro para `BodyClass::forRoute()` e escapando a saída com `CHtml::encode()`.
     *
     * Aceita `$controller` opcional para facilitar testes sem depender de `Yii::app()->controller`.
     */
    public static function bodyClass(string $extraClasses = '', ?CController $controller = null): string
    {
        if ($controller === null) {
            $app = Yii::app();
            $controller = $app instanceof CWebApplication ? $app->getController() : null;
        }

        $routeClasses = BodyClass::forRoute(
            $controller?->getModule()?->getId(),
            (string) $controller?->getId(),
            $controller?->getAction()?->getId(),
        );

        $trimmedExtra = trim($extraClasses);
        $combined = $trimmedExtra !== '' ? $trimmedExtra . ' ' . $routeClasses : $routeClasses;

        return CHtml::encode($combined);
    }

    /**
     * URL do servidor do Vite, quando estamos em desenvolvimento e ele está no ar; senão null.
     * Lê build/hot só com TAG_DEBUG ligado, para que um arquivo esquecido nunca afete a produção.
     */
    public static function devServerUrl(): ?string
    {
        if (!defined('TAG_DEBUG') || !TAG_DEBUG) {
            return null;
        }

        $hotFile = self::buildPath('/hot');
        if (!is_file($hotFile)) {
            return null;
        }

        $url = trim((string) file_get_contents($hotFile));
        if (preg_match('~^https?://[A-Za-z0-9.\-]+(:[0-9]{1,5})?$~', $url) !== 1) {
            return null;
        }

        return $url;
    }

    /** Esquece os manifests lidos (os testes e o servidor de desenvolvimento, depois de um novo build). */
    public static function reset(): void
    {
        self::$manifest = null;
        self::$bridgeManifest = null;
    }

    private static function manifest(): ViteManifest
    {
        if (self::$manifest === null) {
            self::$manifest = ViteManifest::fromFile(self::buildPath('/.vite/manifest.json'), self::baseUrl());
        }

        return self::$manifest;
    }

    private static function baseUrl(): string
    {
        return rtrim((string) Yii::app()->getBaseUrl(), '/') . self::BUILD_DIR . '/';
    }

    private static function buildPath(string $relative): string
    {
        return Yii::getPathOfAlias('webroot') . self::BUILD_DIR . $relative;
    }

    private static function clientScript(): CClientScript
    {
        /** @var CWebApplication $app */
        $app = Yii::app();

        return $app->getClientScript();
    }

    /**
     * Uma entrada de estilo (`.scss`) vai num <link>; uma de JavaScript, num <script type="module">. Trocar uma pela
     * outra registraria um `.css` como script (ou um `.js` como folha de estilo) em produção, e em desenvolvimento
     * funcionaria por acaso. O nome decide, então a falha aparece igual nos dois modos.
     */
    private static function assertKind(string $entry, bool $expectStyle): void
    {
        $isStyle = preg_match('~\.s?css$~', $entry) === 1;

        if ($isStyle !== $expectStyle) {
            throw new ViteManifestException($expectStyle
                ? 'A entrada "' . $entry . '" não é uma folha de estilo (.scss). Para JavaScript use TFrontend::registerEntry().'
                : 'A entrada "' . $entry . '" é uma folha de estilo. Use TFrontend::registerStyle().');
        }
    }

    /** O nome vira parte de uma URL e do manifest: só caminhos simples, sem `..`. */
    private static function assertEntryName(string $entry): void
    {
        if (preg_match(self::ENTRY_PATTERN, $entry) !== 1 || str_contains($entry, '..') || $entry[0] === '/') {
            throw new ViteManifestException(
                'Nome de entrada inválido: "' . $entry . '". Use o caminho relativo a frontend/, como "pages/macete/x.js".'
            );
        }
    }
}
