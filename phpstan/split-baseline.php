<?php

declare(strict_types=1);

/**
 * Divide phpstan/baseline/_all.neon em uma baseline por módulo (phpstan/baseline/<modulo>.neon).
 *
 * Uso (da raiz do repositório), depois de gerar a baseline completa:
 *   php phpstan/split-baseline.php
 *
 * Roteiro completo em phpstan/README.md. As entradas de app/modules/<m>/... vão para <m>.neon; o resto vai para
 * models.neon, components.neon, controllers.neon e commands.neon. Os caminhos da baseline são relativos ao
 * próprio arquivo (../../app/...), por isso os arquivos divididos têm de ficar na mesma pasta.
 */

$dir = __DIR__ . '/baseline';
$source = $dir . '/_all.neon';
$header = "parameters:\n\tignoreErrors:\n";

$content = is_file($source) ? file_get_contents($source) : false;
if ($content === false) {
    fwrite(STDERR, "Não achei phpstan/baseline/_all.neon. Gere antes: phpstan analyse -c phpstan.legacy.neon --generate-baseline phpstan/baseline/_all.neon\n");
    exit(1);
}

$content = str_replace("\r\n", "\n", $content);
if (!str_starts_with($content, $header)) {
    fwrite(STDERR, "Formato inesperado em _all.neon (esperava começar com 'parameters: ignoreErrors:').\n");
    exit(1);
}

$blocks = preg_split('/\n\n/', trim(substr($content, strlen($header)), "\n"));
$groups = [];
$errors = 0;
foreach ($blocks as $block) {
    if (trim($block) === '') {
        continue;
    }
    if (preg_match('#path: \.\./\.\./(.+)#', $block, $path) !== 1 || preg_match('/count: (\d+)/', $block, $count) !== 1) {
        fwrite(STDERR, "Entrada sem path ou count:\n" . $block . "\n");
        exit(1);
    }
    $parts = explode('/', trim($path[1]));
    $module = ($parts[0] === 'app' && ($parts[1] ?? '') === 'modules') ? $parts[2] : $parts[1];
    $groups[$module][] = $block;
    $errors += (int) $count[1];
}

foreach (glob($dir . '/*.neon') ?: [] as $old) {
    if (basename($old) !== '_all.neon') {
        unlink($old);
    }
}
ksort($groups);
foreach ($groups as $module => $entries) {
    file_put_contents($dir . '/' . $module . '.neon', $header . implode("\n\n", $entries) . "\n");
}
unlink($source);

fwrite(STDOUT, sprintf("%d entradas, %d erros, %d arquivos de baseline.\n", array_sum(array_map('count', $groups)), $errors, count($groups)));
