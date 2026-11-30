#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Gera o painel HTML de acompanhamento do Plano de Modernizacao.
 *
 * Le o frontmatter de cada card em .agents/tasks/<lancamento>/<ID>.md, a tabela de lancamentos de
 * .agents/tasks/README.md e as skills de .agents/skills/, e grava uma pagina HTML autocontida
 * (dados embutidos, sem rede) em docs/arquitetura/status-modernizacao.html.
 *
 * Uso:
 *   php scripts/generate-modernization-status.php [caminho-de-saida.html]
 *
 * O status de cada card vem do frontmatter do card (fonte de verdade, ver o README das tasks).
 */

$root = dirname(__DIR__);
$tasksDir = $root . '/.agents/tasks';
$skillsDir = $root . '/.agents/skills';
$out = $argv[1] ?? $root . '/docs/arquitetura/status-modernizacao.html';

/** @return array<string,mixed> */
function parseFrontmatter(string $text): array
{
    $text = str_replace("\r\n", "\n", $text);
    if (!preg_match('/\A---\n(.*?)\n---\n/s', $text, $m)) {
        return [];
    }
    $data = [];
    foreach (explode("\n", $m[1]) as $line) {
        if (!preg_match('/^([a-z_]+):\s*(.*)$/', $line, $kv)) {
            continue;
        }
        $value = trim($kv[2]);
        if ($value === '') {
            continue; // lista em varias linhas (write_scope etc.), nao usada aqui
        }
        if (preg_match('/^\[(.*)\]$/', $value, $list)) {
            $items = array_filter(array_map(
                static fn (string $s): string => trim($s, " \t\"'"),
                explode(',', $list[1])
            ), static fn (string $s): bool => $s !== '');
            $data[$kv[1]] = array_values($items);
            continue;
        }
        $data[$kv[1]] = trim($value, "\"'");
    }

    return $data;
}

function handoffFilled(string $text): bool
{
    $text = str_replace("\r\n", "\n", $text);
    if (!preg_match('/^## Handoff\s*\n(.*?)(?=\n## |\z)/ms', $text, $m)) {
        return false;
    }
    $body = trim($m[1]);

    return $body !== '' && !str_contains($body, '_Preenchido por quem executar._') && mb_strlen($body) > 30;
}

// ---- lancamentos (tabela do README das tasks) ----
$releases = [];
$readme = (string) file_get_contents($tasksDir . '/README.md');
preg_match_all(
    '/^\|\s*(R\d)\s+([^|]+?)\s*\|\s*\[([^\]]+)\]\([^)]*\)\s*\|\s*([^|]+?)\s*\|\s*([^|]+?)\s*\|\s*$/m',
    $readme,
    $rows,
    PREG_SET_ORDER
);
foreach ($rows as $r) {
    $releases[$r[1]] = ['id' => $r[1], 'name' => $r[2], 'dir' => $r[3], 'goal' => $r[4], 'exit' => $r[5]];
}

// ---- skills existentes ----
$skills = [];
foreach (glob($skillsDir . '/*/SKILL.md') ?: [] as $f) {
    $skills[] = basename(dirname($f));
}

// ---- cards ----
$cards = [];
foreach (glob($tasksDir . '/R*/R*.md') ?: [] as $file) {
    $text = (string) file_get_contents($file);
    $fm = parseFrontmatter($text);
    if (!isset($fm['id'])) {
        continue;
    }
    $skillRef = (string) ($fm['skill'] ?? '');
    $isPlaybook = str_starts_with($skillRef, '.agents/playbooks/');
    $skillOk = $skillRef === ''
        || ($isPlaybook ? is_file($root . '/' . $skillRef) : in_array($skillRef, $skills, true));
    $cards[$fm['id']] = [
        'id' => $fm['id'],
        'title' => (string) ($fm['title'] ?? ''),
        'release' => (string) ($fm['release'] ?? ''),
        'module' => (string) ($fm['module'] ?? ''),
        'type' => (string) ($fm['type'] ?? ''),
        'status' => (string) ($fm['status'] ?? ''),
        'size' => (string) ($fm['size'] ?? ''),
        'risk' => (string) ($fm['risk'] ?? ''),
        'review' => (string) ($fm['human_review'] ?? ''),
        'skill' => $skillRef,
        'skillOk' => $skillOk,
        'deps' => $fm['depends_on'] ?? [],
        'jira' => (string) ($fm['jira'] ?? ''),
        'handoff' => handoffFilled($text),
        'path' => str_replace($root . '/', '', str_replace('\\', '/', $file)),
    ];
}

// dependencias ainda abertas = ids que nao estao "concluido" (ou que nao existem)
foreach ($cards as &$c) {
    $c['openDeps'] = array_values(array_filter(
        $c['deps'],
        static fn (string $d): bool => ($cards[$d]['status'] ?? '') !== 'concluido'
    ));
}
unset($c);

uksort($cards, static fn (string $a, string $b): int => strnatcmp($a, $b));

// Dentro do container ou do CI o git pode nao estar disponivel ou recusar o diretorio: nao e erro.
$git = static function (string $args, string $fallback) use ($root): string {
    $output = [];
    $code = 1;
    @exec('git -C ' . escapeshellarg($root) . ' ' . $args . ' 2>&1', $output, $code);
    $value = trim((string) ($output[0] ?? ''));

    return $code === 0 && $value !== '' ? $value : $fallback;
};

date_default_timezone_set('America/Sao_Paulo');

$payload = [
    'generatedAt' => date('Y-m-d H:i'),
    'branch' => $git('rev-parse --abbrev-ref HEAD', (string) getenv('GITHUB_REF_NAME') ?: 'n/d'),
    'commit' => $git('rev-parse --short HEAD', substr((string) getenv('GITHUB_SHA'), 0, 9) ?: 'n/d'),
    'releases' => array_values($releases),
    'skillsExisting' => $skills,
    'cards' => array_values($cards),
];

$json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);

$template = (string) file_get_contents(__DIR__ . '/modernization-status.template.html');
$html = str_replace('/*__DATA__*/null', $json, $template);
file_put_contents($out, $html);

printf("%d cards, %d lancamentos, %d skills -> %s\n", count($cards), count($releases), count($skills), $out);
