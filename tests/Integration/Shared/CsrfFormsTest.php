<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Shared;

use PHPUnit\Framework\TestCase;
use RuntimeException;

use function array_pop;
use function count;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function implode;
use function is_array;
use function is_dir;
use function is_file;
use function is_int;
use function is_string;
use function json_decode;
use function json_encode;
use function ksort;
use function ltrim;
use function preg_match;
use function preg_match_all;
use function preg_replace_callback;
use function rtrim;
use function scandir;
use function sprintf;
use function str_contains;
use function str_ends_with;
use function str_repeat;
use function str_replace;
use function strlen;
use function strtolower;
use function substr;
use function substr_count;
use function token_get_all;
use function trim;

use const JSON_FORCE_OBJECT;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const PREG_OFFSET_CAPTURE;
use const T_COMMENT;
use const T_CONSTANT_ENCAPSED_STRING;
use const T_DOC_COMMENT;
use const T_INLINE_HTML;
use const T_OPEN_TAG;
use const T_OPEN_TAG_WITH_ECHO;
use const T_WHITESPACE;

/**
 * Cobertura de token CSRF em formulários HTML escritos à mão (R2-SEC-06):
 * todo `<form method="post">` isolado (fora de `CActiveForm`/`CHtml::beginForm`) precisa emitir o campo de token
 * (`Yii::app()->request->csrfTokenName` + `csrfToken`), ou constar na baseline `tests/_data/csrf-forms-baseline.json`.
 *
 * A baseline só pode **encolher**:
 * - um formulário POST isolado novo (ou um arquivo novo) sem token reprova o teste;
 * - uma entrada da baseline que já foi corrigida também reprova, para a baseline ser atualizada.
 *
 * Para encolher a baseline depois de corrigir views:
 *   CSRF_FORMS_BASELINE_UPDATE=1 composer test:integration -- --filter CsrfForms
 *
 * Não usa banco nem o app Yii: lê os arquivos PHP das views via `token_get_all()`, removendo comentários PHP/HTML
 * e substituindo blocos PHP por placeholders antes de inspecionar as tags `<form ...>` (inclusive multilinha com PHP).
 */
final class CsrfFormsTest extends TestCase
{
    private const BASELINE = 'tests/_data/csrf-forms-baseline.json';

    /** @var list<string> */
    private const SCAN_ROOTS = [
        'app/modules',
        'app/views',
        'themes',
    ];

    /** @var list<string> */
    private const EXCLUDED_SEGMENTS = [
        '/vendor/',
        '/node_modules/',
        '/tests/',
    ];

    public function testNoStandalonePostFormIsMissingCsrfTokenOutsideBaseline(): void
    {
        $findings = $this->scanRepository();
        $baseline = $this->baselineCounts();

        $violations = [];
        foreach ($findings as $path => $lines) {
            $allowed = $baseline[$path] ?? 0;
            if (count($lines) > $allowed) {
                $violations[] = sprintf(
                    '%s (encontrados: %d, baseline: %d, linhas: %s)',
                    $path,
                    count($lines),
                    $allowed,
                    implode(', ', $lines),
                );
            }
        }

        self::assertSame(
            [],
            $violations,
            "Formulários <form method=\"post\"> isolados sem campo de token CSRF.\n"
            . "Acrescente <?= CHtml::hiddenField(Yii::app()->request->csrfTokenName, Yii::app()->request->csrfToken, ['id' => false]) ?> "
            . "dentro do <form>, ou troque por CHtml::beginForm()/CActiveForm:\n  "
            . implode("\n  ", $violations),
        );
    }

    public function testTheBaselineOnlyShrinks(): void
    {
        $findings = $this->scanRepository();
        $currentCounts = [];
        foreach ($findings as $path => $lines) {
            $currentCounts[$path] = count($lines);
        }

        $baseline = $this->baselineCounts();

        if (getenv('CSRF_FORMS_BASELINE_UPDATE') === '1') {
            $this->writeBaseline($currentCounts);
            $this->addToAssertionCount(1);

            return;
        }

        $stale = [];
        foreach ($baseline as $path => $allowed) {
            $actual = $currentCounts[$path] ?? 0;
            if ($actual < $allowed) {
                $stale[] = sprintf('%s (baseline: %d, atual: %d)', $path, $allowed, $actual);
            }
        }

        self::assertSame(
            [],
            $stale,
            'Entradas da baseline que já foram corrigidas. Atualize ' . self::BASELINE
            . " (CSRF_FORMS_BASELINE_UPDATE=1 faz isso):\n  " . implode("\n  ", $stale),
        );
    }

    public function testDetectorFlagsSimpleStandalonePostFormWithoutToken(): void
    {
        $php = <<<'PHP'
            <div class="box">
                <form method="post" action="/save">
                    <input type="text" name="x">
                </form>
            </div>
            PHP;

        self::assertSame([2], self::findStandalonePostFormsWithoutToken($php));
    }

    public function testDetectorHandlesMultilineFormTagWithPhpInside(): void
    {
        $php = <<<'PHP'
            <form class="school"
                action="<?php echo Yii::app()->createUrl('site/changeSchool'); ?>"
                method="POST">
                <input type="text" name="school">
            </form>
            PHP;

        self::assertSame([1], self::findStandalonePostFormsWithoutToken($php));
    }

    public function testDetectorAcceptsStandalonePostFormWithHiddenCsrfField(): void
    {
        $php = <<<'PHP'
            <form method="post" action="<?= Yii::app()->createUrl('x/y') ?>">
                <?= CHtml::hiddenField(Yii::app()->request->csrfTokenName, Yii::app()->request->csrfToken, ['id' => false]) ?>
                <button type="submit">Enviar</button>
            </form>
            PHP;

        self::assertSame([], self::findStandalonePostFormsWithoutToken($php));
    }

    public function testDetectorIgnoresCommentedOutTokenField(): void
    {
        $php = <<<'PHP'
            <form method="post">
                <?php // echo CHtml::hiddenField(Yii::app()->request->csrfTokenName, Yii::app()->request->csrfToken); ?>
                <input type="submit">
            </form>
            PHP;

        self::assertSame([1], self::findStandalonePostFormsWithoutToken($php));
    }

    public function testDetectorIgnoresNestedFormInsideActiveFormEvenWithInnerWidget(): void
    {
        $php = <<<'PHP'
            <?php $form = $this->beginWidget('CActiveForm', ['id' => 'main']); ?>
                <?php $this->beginWidget('CPortlet', ['title' => 'x']); ?>
                <?php $this->endWidget(); ?>
                <form method="post">
                    <input type="text" name="ignored-nested">
                </form>
            <?php $this->endWidget(); ?>
            PHP;

        self::assertSame([], self::findStandalonePostFormsWithoutToken($php));
    }

    public function testDetectorFlagsStandalonePostFormAfterEndWidget(): void
    {
        $php = <<<'PHP'
            <?php $form = $this->beginWidget('CActiveForm', ['id' => 'main']); ?>
                <input type="text" name="inside">
            <?php $this->endWidget(); ?>
            <div class="modal">
                <form method="post"
                    action="<?= $this->createUrl('foo/bar') ?>">
                    <button type="submit">Ok</button>
                </form>
            </div>
            PHP;

        self::assertSame([5], self::findStandalonePostFormsWithoutToken($php));
    }

    public function testDetectorIgnoresGetFormsFormsWithoutMethodAndHtmlComments(): void
    {
        $php = <<<'PHP'
            <form method="get" action="/search"></form>
            <form onsubmit="return false"></form>
            <!-- <form method="post" action="/commented"></form> -->
            PHP;

        self::assertSame([], self::findStandalonePostFormsWithoutToken($php));
    }

    public function testDetectorRequiresTokenPerFormWithoutLeakingBetweenSiblings(): void
    {
        $php = <<<'PHP'
            <form method="post" action="/first">
                <?= CHtml::hiddenField(Yii::app()->request->csrfTokenName, Yii::app()->request->csrfToken, ['id' => false]) ?>
            </form>
            <form method="post" action="/second">
                <input type="text" name="x">
            </form>
            PHP;

        self::assertSame([4], self::findStandalonePostFormsWithoutToken($php));
    }

    public function testDetectorFlagsNestedFormInsideActiveFormWhenBeginWidgetIsCommented(): void
    {
        $php = <<<'PHP'
            <?php // $form = $this->beginWidget('CActiveForm'); ?>
            <form method="post" action="/real">
                <input type="text" name="x">
            </form>
            PHP;

        self::assertSame([2], self::findStandalonePostFormsWithoutToken($php));
    }

    public function testDetectorRejectsBlockWithOnlyCsrfTokenNameWithoutTokenValue(): void
    {
        $php = <<<'PHP'
            <form method="post" action="/broken">
                <input type="hidden" name="<?= Yii::app()->request->csrfTokenName ?>" value="">
            </form>
            PHP;

        self::assertSame([1], self::findStandalonePostFormsWithoutToken($php));
    }

    public function testDetectorAcceptsLiteralYiiCsrfTokenInputWithPhpTokenValue(): void
    {
        $php = <<<'PHP'
            <form method="post" action="/literal">
                <input type="hidden" name="YII_CSRF_TOKEN" value="<?= Yii::app()->request->csrfToken ?>">
            </form>
            PHP;

        self::assertSame([], self::findStandalonePostFormsWithoutToken($php));
    }

    public function testDetectorTracksCHtmlFormClosedByLiteralClosingTag(): void
    {
        $php = <<<'PHP'
            <?php echo \CHtml::form(['foods/foodalert/delete'], 'post'); ?>
                <button type="submit">Excluir</button>
            </form>
            <form method="post" action="/after-chtml-form">
                <input type="text" name="x">
            </form>
            PHP;

        self::assertSame([4], self::findStandalonePostFormsWithoutToken($php));
    }

    public function testBaselineNeverGrowsEvenFromEmptyBaseline(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('A baseline não pode crescer');

        self::assertBaselineDidNotGrow([], ['app/modules/foo/views/bar.php' => 1]);
    }

    /**
     * Varre todas as views do repositório e devolve um mapa `caminhoRelativo => list<int>` com as linhas dos
     * `<form method="post">` isolados sem token.
     *
     * @return array<string, list<int>>
     */
    private function scanRepository(): array
    {
        /** @var array<string, list<int>>|null $cache */
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $root = rtrim(str_replace('\\', '/', dirname(__DIR__, 3)), '/');
        $prefixLen = strlen($root) + 1;
        $findings = [];

        foreach (self::SCAN_ROOTS as $scanRoot) {
            $dir = $root . '/' . $scanRoot;
            if (!is_dir($dir)) {
                continue;
            }

            $files = [];
            $this->collectPhpFiles($dir, $files);
            foreach ($files as $absPath) {
                $relPath = substr($absPath, $prefixLen);
                if ($this->isExcluded($relPath)) {
                    continue;
                }

                $source = (string) file_get_contents($absPath);
                if (!str_contains(strtolower($source), '<form')) {
                    continue;
                }

                $lines = self::findStandalonePostFormsWithoutToken($source);
                if ($lines !== []) {
                    $findings[$relPath] = $lines;
                }
            }
        }

        ksort($findings);

        return $cache = $findings;
    }

    /**
     * Percorre recursivamente com `scandir()` (evita perda de entradas do `RecursiveDirectoryIterator` em
     * filesystems virtualizados como virtiofs no Docker Desktop).
     *
     * @param list<string> $out
     */
    private function collectPhpFiles(string $dir, array &$out): void
    {
        $entries = scandir($dir);
        if (!is_array($entries)) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                if (!$this->isExcluded($entry)) {
                    $this->collectPhpFiles($path, $out);
                }

                continue;
            }

            if (is_file($path) && str_ends_with(strtolower($entry), '.php')) {
                $out[] = $path;
            }
        }
    }

    private function isExcluded(string $relPath): bool
    {
        $padded = '/' . $relPath . '/';
        foreach (self::EXCLUDED_SEGMENTS as $segment) {
            if (str_contains($padded, $segment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Analisa um arquivo PHP/HTML e devolve as linhas (1-based) dos `<form method="post|put|patch|delete">`
     * isolados (fora de `CActiveForm`/`CHtml::beginForm`) que não contêm emissão do token CSRF.
     *
     * @return list<int>
     */
    public static function findStandalonePostFormsWithoutToken(string $source): array
    {
        $tokens = token_get_all($source);

        // Constrói uma stream HTML onde cada bloco PHP vira um marcador neutro `___PHP_<i>___`
        // (com o mesmo número de quebras de linha para preservar linhas exatas).
        // Para cada bloco PHP, registra eventos semânticos derivados apenas de tokens ativos (ignorando comentários).
        $htmlStream = '';
        /** @var array<int, list<array{type: string, isActiveForm?: bool}>> $phpBlockEvents */
        $phpBlockEvents = [];
        /** @var array<int, array{hasTokenValue: bool, hasTokenName: bool}> $phpBlockCsrf */
        $phpBlockCsrf = [];

        $blockIndex = 0;
        $inPhp = false;
        /** @var list<array{0: int, 1: string, 2: int}|string> $currentPhpTokens */
        $currentPhpTokens = [];
        $currentPhpNewlines = 0;

        foreach ($tokens as $token) {
            if (is_array($token) && $token[0] === T_INLINE_HTML) {
                if ($inPhp) {
                    $idx = $blockIndex++;
                    [$events, $csrfInfo] = self::analyzePhpBlock($currentPhpTokens);
                    $phpBlockEvents[$idx] = $events;
                    $phpBlockCsrf[$idx] = $csrfInfo;
                    $htmlStream .= sprintf('__PHP_%d__%s', $idx, str_repeat("\n", $currentPhpNewlines));
                    $currentPhpTokens = [];
                    $currentPhpNewlines = 0;
                    $inPhp = false;
                }
                $htmlStream .= $token[1];

                continue;
            }

            if (is_array($token) && ($token[0] === T_OPEN_TAG || $token[0] === T_OPEN_TAG_WITH_ECHO)) {
                if ($inPhp) {
                    $idx = $blockIndex++;
                    [$events, $csrfInfo] = self::analyzePhpBlock($currentPhpTokens);
                    $phpBlockEvents[$idx] = $events;
                    $phpBlockCsrf[$idx] = $csrfInfo;
                    $htmlStream .= sprintf('__PHP_%d__%s', $idx, str_repeat("\n", $currentPhpNewlines));
                    $currentPhpTokens = [];
                    $currentPhpNewlines = 0;
                }
                $inPhp = true;
            }

            $text = is_array($token) ? $token[1] : $token;
            $currentPhpNewlines += substr_count($text, "\n");
            $currentPhpTokens[] = $token;
        }

        if ($inPhp) {
            $idx = $blockIndex++;
            [$events, $csrfInfo] = self::analyzePhpBlock($currentPhpTokens);
            $phpBlockEvents[$idx] = $events;
            $phpBlockCsrf[$idx] = $csrfInfo;
            $htmlStream .= sprintf('__PHP_%d__%s', $idx, str_repeat("\n", $currentPhpNewlines));
        }

        // Remove comentários HTML preservando quebras de linha e marcadores de linha.
        $cleanHtml = (string) preg_replace_callback(
            '/<!--.*?-->/s',
            static fn (array $m): string => str_repeat("\n", substr_count($m[0], "\n")),
            $htmlStream,
        );

        // Captura em ordem: marcadores PHP, abertura `<form ...>`, fechamento `</form>`, e campo HTML literal `name="YII_CSRF_TOKEN"`.
        preg_match_all(
            '/__PHP_(\d+)__|(<form\b[^>]*>)|(<\/form\s*>)|(\bname\s*=\s*(?:"YII_CSRF_TOKEN"|\'YII_CSRF_TOKEN\'|YII_CSRF_TOKEN\b))/i',
            $cleanHtml,
            $matches,
            PREG_OFFSET_CAPTURE,
        );

        /** @var list<bool> $widgetStack */
        $widgetStack = [];
        $activeFormDepth = 0;
        $beginFormDepth = 0;

        /** @var array{line: int, hasTokenValue: bool, hasTokenName: bool, needsToken: bool}|null $openManualForm */
        $openManualForm = null;
        /** @var list<int> $missingLines */
        $missingLines = [];

        foreach ($matches[0] as $i => $fullMatch) {
            $text = $fullMatch[0];
            $offset = $fullMatch[1];

            // Marcador PHP
            if ($matches[1][$i][1] !== -1) {
                $idx = (int) $matches[1][$i][0];
                foreach ($phpBlockEvents[$idx] ?? [] as $event) {
                    if ($event['type'] === 'beginWidget') {
                        $isActiveForm = $event['isActiveForm'] ?? false;
                        $widgetStack[] = $isActiveForm;
                        if ($isActiveForm) {
                            ++$activeFormDepth;
                        }
                    } elseif ($event['type'] === 'endWidget') {
                        $popped = array_pop($widgetStack);
                        if ($popped === true && $activeFormDepth > 0) {
                            --$activeFormDepth;
                        }
                    } elseif ($event['type'] === 'beginForm') {
                        ++$beginFormDepth;
                    } elseif ($event['type'] === 'endForm' && $beginFormDepth > 0) {
                        --$beginFormDepth;
                    }
                }

                if ($openManualForm !== null) {
                    $csrfInfo = $phpBlockCsrf[$idx] ?? ['hasTokenValue' => false, 'hasTokenName' => false];
                    if ($csrfInfo['hasTokenValue']) {
                        $openManualForm['hasTokenValue'] = true;
                    }
                    if ($csrfInfo['hasTokenName']) {
                        $openManualForm['hasTokenName'] = true;
                    }
                }

                continue;
            }

            // Abertura `<form ...>`
            if ($matches[2][$i][1] !== -1) {
                $line = substr_count(substr($cleanHtml, 0, $offset), "\n") + 1;
                $insideYiiForm = ($activeFormDepth > 0) || ($beginFormDepth > 0);
                $isWriteMethod = self::isWriteMethodFormTag($text);

                // Se havia um <form> manual aberto sem fechar, encerra antes de abrir outro.
                if ($openManualForm !== null) {
                    if ($openManualForm['needsToken'] && !($openManualForm['hasTokenValue'] && $openManualForm['hasTokenName'])) {
                        $missingLines[] = $openManualForm['line'];
                    }
                    $openManualForm = null;
                }

                $openManualForm = [
                    'line' => $line,
                    'hasTokenValue' => false,
                    'hasTokenName' => false,
                    'needsToken' => !$insideYiiForm && $isWriteMethod,
                ];

                continue;
            }

            // Fechamento `</form>`
            if ($matches[3][$i][1] !== -1) {
                if ($openManualForm !== null) {
                    if ($openManualForm['needsToken'] && !($openManualForm['hasTokenValue'] && $openManualForm['hasTokenName'])) {
                        $missingLines[] = $openManualForm['line'];
                    }
                    $openManualForm = null;
                } elseif ($beginFormDepth > 0) {
                    // Alguns arquivos abrem com CHtml::form() e fecham com </form> literal.
                    --$beginFormDepth;
                }

                continue;
            }

            // Atributo HTML literal `name="YII_CSRF_TOKEN"` dentro de um `<form>` aberto
            if ($matches[4][$i][1] !== -1 && $openManualForm !== null) {
                $openManualForm['hasTokenName'] = true;
            }
        }

        if ($openManualForm !== null && $openManualForm['needsToken'] && !($openManualForm['hasTokenValue'] && $openManualForm['hasTokenName'])) {
            $missingLines[] = $openManualForm['line'];
        }

        return $missingLines;
    }

    /**
     * Analisa os tokens de um bloco PHP (ignorando comentários) e retorna:
     * - lista de eventos de abertura/fechamento de widgets/forms do Yii;
     * - flags indicando emissão do valor do token CSRF e do nome do campo CSRF.
     *
     * @param list<array{0: int, 1: string, 2: int}|string> $tokens
     *
     * @return array{0: list<array{type: string, isActiveForm?: bool}>, 1: array{hasTokenValue: bool, hasTokenName: bool}}
     */
    private static function analyzePhpBlock(array $tokens): array
    {
        /** @var list<array{0: int, 1: string, 2: int}|string> $significant */
        $significant = [];
        $activeCode = '';

        foreach ($tokens as $token) {
            if (is_array($token) && ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT)) {
                continue;
            }
            $text = is_array($token) ? $token[1] : $token;
            $activeCode .= $text;

            if (is_array($token) && $token[0] === T_WHITESPACE) {
                continue;
            }
            $significant[] = $token;
        }

        $events = [];
        $count = count($significant);
        for ($i = 0; $i < $count; ++$i) {
            $tok = $significant[$i];
            if (!is_array($tok)) {
                continue;
            }
            $lower = strtolower($tok[1]);

            if ($lower === 'beginwidget' && isset($significant[$i + 1]) && $significant[$i + 1] === '(') {
                $arg = $significant[$i + 2] ?? null;
                $isActiveForm = false;
                if (is_array($arg) && $arg[0] === T_CONSTANT_ENCAPSED_STRING) {
                    $className = strtolower(trim($arg[1], "\"'"));
                    $isActiveForm = str_contains($className, 'activeform');
                }
                $events[] = ['type' => 'beginWidget', 'isActiveForm' => $isActiveForm];
            } elseif ($lower === 'endwidget' && isset($significant[$i + 1]) && $significant[$i + 1] === '(') {
                $events[] = ['type' => 'endWidget'];
            } elseif (($lower === 'beginform' || $lower === 'form') && isset($significant[$i + 1]) && $significant[$i + 1] === '(') {
                $prev = $significant[$i - 1] ?? null;
                $prev2 = $significant[$i - 2] ?? null;
                if (
                    is_array($prev) && $prev[1] === '::'
                    && is_array($prev2) && ltrim(strtolower($prev2[1]), '\\') === 'chtml'
                ) {
                    $events[] = ['type' => 'beginForm'];
                }
            } elseif ($lower === 'endform' && isset($significant[$i + 1]) && $significant[$i + 1] === '(') {
                $prev = $significant[$i - 1] ?? null;
                $prev2 = $significant[$i - 2] ?? null;
                if (
                    is_array($prev) && $prev[1] === '::'
                    && is_array($prev2) && ltrim(strtolower($prev2[1]), '\\') === 'chtml'
                ) {
                    $events[] = ['type' => 'endForm'];
                }
            }
        }

        $hasTokenValue = preg_match('/\b(?:getCsrfToken\s*\(\)|csrfToken)\b/i', $activeCode) === 1;
        $hasTokenName = preg_match('/\b(?:csrfTokenName|YII_CSRF_TOKEN)\b/', $activeCode) === 1;

        return [$events, ['hasTokenValue' => $hasTokenValue, 'hasTokenName' => $hasTokenName]];
    }

    private static function isWriteMethodFormTag(string $openTag): bool
    {
        return preg_match('/\bmethod\s*=\s*(?:"(post|put|patch|delete)"|\'(post|put|patch|delete)\'|(post|put|patch|delete)(?=[\s>]))/i', $openTag) === 1;
    }

    /**
     * @return array<string, int>
     */
    private function baselineCounts(): array
    {
        $path = dirname(__DIR__, 3) . '/' . self::BASELINE;
        if (!is_file($path)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            return [];
        }

        $forms = $data['formsWithoutToken'] ?? [];
        if (!is_array($forms)) {
            throw new RuntimeException('A baseline precisa ter "formsWithoutToken" como mapa arquivo => quantidade.');
        }

        $counts = [];
        foreach ($forms as $file => $qty) {
            if (!is_string($file) || !is_int($qty) || $qty < 1) {
                throw new RuntimeException('Entrada inválida em "formsWithoutToken" na baseline.');
            }
            $counts[$file] = $qty;
        }

        return $counts;
    }

    /**
     * @param array<string, int> $existing
     * @param array<string, int> $currentCounts
     */
    public static function assertBaselineDidNotGrow(array $existing, array $currentCounts): void
    {
        $grew = [];
        foreach ($currentCounts as $file => $qty) {
            if ($qty > ($existing[$file] ?? 0)) {
                $grew[] = sprintf('%s (%d > %d)', $file, $qty, $existing[$file] ?? 0);
            }
        }
        if ($grew !== []) {
            throw new RuntimeException(
                "A baseline não pode crescer. Acrescente o token CSRF em:\n  " . implode("\n  ", $grew),
            );
        }
    }

    /**
     * @param array<string, int> $currentCounts
     */
    private function writeBaseline(array $currentCounts): void
    {
        $path = dirname(__DIR__, 3) . '/' . self::BASELINE;

        if (is_file($path)) {
            self::assertBaselineDidNotGrow($this->baselineCounts(), $currentCounts);
        }

        ksort($currentCounts);

        $data = [
            '_comment' => 'Formulários <form method="post"> isolados (fora de CActiveForm/CHtml::beginForm) sem campo de token CSRF. '
                . 'Só pode encolher (CsrfFormsTest). CSRF_FORMS_BASELINE_UPDATE=1 remove os já corrigidos.',
            'formsWithoutToken' => $currentCounts,
        ];

        file_put_contents(
            $path,
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT | JSON_THROW_ON_ERROR) . "\n",
        );
    }
}
