<?php

declare(strict_types=1);

namespace Tag\Scripts\TaskScope;

use function array_keys;
use function array_slice;
use function array_values;
use function basename;
use function count;
use function escapeshellarg;
use function exec;
use function getenv;
use function glob;
use function implode;
use function is_dir;
use function sprintf;
use function str_starts_with;
use function substr;
use function trim;

use const DIRECTORY_SEPARATOR;

final class TaskScopeRunner
{
    private readonly TaskCardParser $parser;
    private readonly CardValidator $cardValidator;
    private readonly ScopeChecker $scopeChecker;

    public function __construct(
        ?TaskCardParser $parser = null,
        ?CardValidator $cardValidator = null,
        ?ScopeChecker $scopeChecker = null,
    ) {
        $this->parser = $parser ?? new TaskCardParser();
        $this->cardValidator = $cardValidator ?? new CardValidator($this->parser);
        $this->scopeChecker = $scopeChecker ?? new ScopeChecker();
    }

    /**
     * @param list<string> $argv
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    public function run(array $argv, string $defaultRoot): array
    {
        $validateCards = false;
        $branchOpt = null;
        $baseRef = 'origin/main';
        $repoRoot = $defaultRoot;

        foreach (array_slice($argv, 1) as $arg) {
            if ($arg === '--validate-cards') {
                $validateCards = true;
            } elseif (str_starts_with($arg, '--branch=')) {
                $branchOpt = substr($arg, 9);
            } elseif (str_starts_with($arg, '--base=')) {
                $baseRef = substr($arg, 7);
            } elseif (str_starts_with($arg, '--root=')) {
                $repoRoot = substr($arg, 7);
            } elseif ($arg === '--help' || $arg === '-h') {
                return [
                    'exitCode' => 0,
                    'stdout' => $this->usage(),
                    'stderr' => '',
                ];
            } else {
                return [
                    'exitCode' => 1,
                    'stdout' => '',
                    'stderr' => "Opcao desconhecida: {$arg}\n" . $this->usage(),
                ];
            }
        }

        if ($validateCards) {
            return $this->runValidateCards($repoRoot);
        }

        return $this->runScopeCheck($repoRoot, $branchOpt, $baseRef);
    }

    /**
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function runValidateCards(string $repoRoot): array
    {
        $tasksDir = $repoRoot . '/.agents/tasks';
        if (!is_dir($tasksDir)) {
            return [
                'exitCode' => 1,
                'stdout' => '',
                'stderr' => "Diretorio de cards nao encontrado: {$tasksDir}\n",
            ];
        }

        $errors = $this->cardValidator->validateDirectory($tasksDir, $repoRoot);

        if ($errors !== []) {
            return [
                'exitCode' => 1,
                'stdout' => '',
                'stderr' => implode("\n", $errors) . "\n",
            ];
        }

        $files = glob($tasksDir . '/*/*.md') ?: [];
        $cardCount = 0;
        foreach ($files as $file) {
            $base = basename($file);
            if ($base !== '_TEMPLATE.md' && $base !== 'README.md') {
                $cardCount++;
            }
        }

        if ($cardCount === 0) {
            return [
                'exitCode' => 1,
                'stdout' => '',
                'stderr' => "Nenhum card encontrado em {$tasksDir}/*/*.md.\n",
            ];
        }

        return [
            'exitCode' => 0,
            'stdout' => sprintf("OK: %d cards validados com sucesso.\n", $cardCount),
            'stderr' => '',
        ];
    }

    /**
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function runScopeCheck(string $repoRoot, ?string $branchOpt, string $baseRef): array
    {
        $branch = $this->resolveBranch($repoRoot, $branchOpt);
        if ($branch === '') {
            return [
                'exitCode' => 1,
                'stdout' => '',
                'stderr' => "ERRO: nao foi possivel determinar a branch atual (repositorio Git indisponivel ou .git ausente). Execute num repositorio Git valido, informe --branch=<branch> ou use --validate-cards.\n",
            ];
        }

        $cardId = ScopeChecker::extractCardIdFromBranch($branch);
        if ($cardId === null) {
            return [
                'exitCode' => 0,
                'stdout' => "Branch '{$branch}' nao segue o padrao task/<ID>; sem card associado para validar escopo.\n",
                'stderr' => '',
            ];
        }

        $cardMatches = glob($repoRoot . '/.agents/tasks/*/' . $cardId . '.md') ?: [];
        if ($cardMatches === []) {
            return [
                'exitCode' => 1,
                'stdout' => '',
                'stderr' => "Card '{$cardId}' nao encontrado em .agents/tasks/*/{$cardId}.md para a branch '{$branch}'.\n",
            ];
        }

        $card = $this->parser->parseFile($cardMatches[0], $repoRoot);
        if ($card->parseError !== null) {
            return [
                'exitCode' => 1,
                'stdout' => '',
                'stderr' => "{$card->relativePath}: {$card->parseError}\n",
            ];
        }

        [$changedFiles, $gitError] = $this->collectChangedFiles($repoRoot, $baseRef);
        if ($gitError !== null) {
            return [
                'exitCode' => 1,
                'stdout' => '',
                'stderr' => $gitError . "\n",
            ];
        }

        $violations = $this->scopeChecker->check($card, $changedFiles);
        if ($violations === []) {
            return [
                'exitCode' => 0,
                'stdout' => sprintf(
                    "OK: %d arquivo(s) alterado(s) dentro do write_scope do card %s (%s).\n",
                    count($changedFiles),
                    $cardId,
                    $card->relativePath
                ),
                'stderr' => '',
            ];
        }

        $lines = [sprintf('ERRO: %d arquivo(s) fora do escopo do card %s (%s):', count($violations), $cardId, $card->relativePath)];
        foreach ($violations as $violation) {
            $detail = $violation->closestGlob !== null
                ? "{$violation->reason} (glob mais proximo: {$violation->closestGlob})"
                : $violation->reason;
            $lines[] = "  - {$violation->file}: {$detail}";
        }

        return [
            'exitCode' => 1,
            'stdout' => '',
            'stderr' => implode("\n", $lines) . "\n",
        ];
    }

    private function resolveBranch(string $repoRoot, ?string $branchOpt): string
    {
        if ($branchOpt !== null && trim($branchOpt) !== '') {
            return trim($branchOpt);
        }

        $ghHead = getenv('GITHUB_HEAD_REF');
        if ($ghHead !== false && trim($ghHead) !== '') {
            return trim($ghHead);
        }

        $nullDevice = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
        $output = [];
        $code = 1;
        @exec('git -C ' . escapeshellarg($repoRoot) . " -c core.quotePath=false rev-parse --abbrev-ref HEAD 2>{$nullDevice}", $output, $code);

        return $code === 0 ? trim((string) ($output[0] ?? '')) : '';
    }

    /**
     * @return array{0: list<string>, 1: ?string}
     */
    private function collectChangedFiles(string $repoRoot, string $baseRef): array
    {
        $nullDevice = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
        $gitPrefix = 'git -C ' . escapeshellarg($repoRoot) . ' -c core.quotePath=false';
        $baseArg = escapeshellarg($baseRef . '...HEAD');

        $committed = [];
        $code = 1;
        @exec("{$gitPrefix} diff --name-only --no-renames {$baseArg} 2>&1", $committed, $code);
        if ($code !== 0) {
            return [[], "Falha ao executar git diff contra '{$baseRef}': " . implode("\n", $committed)];
        }

        $workingTree = [];
        $wtCode = 1;
        @exec("{$gitPrefix} diff --name-only --no-renames HEAD 2>{$nullDevice}", $workingTree, $wtCode);

        $untracked = [];
        $utCode = 1;
        @exec("{$gitPrefix} ls-files --others --exclude-standard 2>{$nullDevice}", $untracked, $utCode);

        $all = [];
        foreach ([$committed, $wtCode === 0 ? $workingTree : [], $utCode === 0 ? $untracked : []] as $batch) {
            foreach ($batch as $line) {
                $trimmed = trim($line);
                if ($trimmed !== '') {
                    $all[$trimmed] = true;
                }
            }
        }

        return [array_values(array_keys($all)), null];
    }

    private function usage(): string
    {
        return "Uso:\n"
            . "  php scripts/check-task-scope [--branch=<branch>] [--base=<ref>] [--root=<dir>]\n"
            . "  php scripts/check-task-scope --validate-cards [--root=<dir>]\n";
    }
}
