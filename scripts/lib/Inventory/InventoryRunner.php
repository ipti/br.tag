<?php

declare(strict_types=1);

namespace Tag\Scripts\Inventory;

/**
 * Orquestra a descoberta de controllers, execucao do analisador e agregacao do inventario JSON.
 */
final class InventoryRunner
{
    public function __construct(
        private readonly ControllerAnalyzer $analyzer
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function run(string $rootDir, ?string $moduleFilter = null): array
    {
        $root = rtrim($rootDir, '/\\');
        $targets = $this->discoverControllers($root, $moduleFilter);

        $controllers = [];
        $totalActions = 0;
        $totalLoc = 0;
        $withoutAccessControl = 0;
        $publicRoutes = 0;
        $actionsWithRawSql = 0;
        $actionsWithDynamicSql = 0;

        foreach ($targets as $target) {
            $info = $this->analyzer->analyzeFile($target['abs'], $target['rel'], $target['module']);
            $controllers[] = $info;
            $totalLoc += $info['loc'];
            if (!$info['hasAccessControl']) {
                $withoutAccessControl++;
            }
            foreach ($info['actions'] as $action) {
                $totalActions++;
                if ($action['publicRoute']) {
                    $publicRoutes++;
                }
                if ($action['rawSql']['count'] > 0) {
                    $actionsWithRawSql++;
                }
                if ($action['rawSql']['hasDynamicInterpolation']) {
                    $actionsWithDynamicSql++;
                }
            }
        }

        $isGitRepo = is_dir($root . DIRECTORY_SEPARATOR . '.git') || is_file($root . DIRECTORY_SEPARATOR . '.git');
        $generatedAt = $isGitRepo ? gmdate('Y-m-d\TH:i:s\Z') : null;
        $gitCommit = $isGitRepo ? $this->resolveGitCommit($root) : null;

        return [
            'generatedAt' => $generatedAt,
            'gitCommit' => $gitCommit,
            'totals' => [
                'controllers' => count($controllers),
                'actions' => $totalActions,
                'loc' => $totalLoc,
                'withoutAccessControl' => $withoutAccessControl,
                'publicRoutes' => $publicRoutes,
                'actionsWithRawSql' => $actionsWithRawSql,
                'actionsWithDynamicSql' => $actionsWithDynamicSql,
            ],
            'controllers' => $controllers,
        ];
    }

    /**
     * @return list<array{module: string, abs: string, rel: string}>
     */
    private function discoverControllers(string $root, ?string $moduleFilter): array
    {
        $found = [];

        if ($moduleFilter === null || $moduleFilter === 'root') {
            $rootCtrlDir = $root . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'controllers';
            if (is_dir($rootCtrlDir)) {
                $files = glob($rootCtrlDir . DIRECTORY_SEPARATOR . '*Controller.php') ?: [];
                sort($files, SORT_STRING);
                foreach ($files as $abs) {
                    $found[] = [
                        'module' => 'root',
                        'abs' => $abs,
                        'rel' => 'app/controllers/' . basename($abs),
                    ];
                }
            }
        }

        $modulesDir = $root . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'modules';
        if (is_dir($modulesDir) && $moduleFilter !== 'root') {
            $moduleDirs = glob($modulesDir . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [];
            sort($moduleDirs, SORT_STRING);
            foreach ($moduleDirs as $moduleDir) {
                $moduleName = basename($moduleDir);
                if ($moduleFilter !== null && $moduleName !== $moduleFilter) {
                    continue;
                }
                $ctrlDir = $moduleDir . DIRECTORY_SEPARATOR . 'controllers';
                if (!is_dir($ctrlDir)) {
                    continue;
                }
                $files = glob($ctrlDir . DIRECTORY_SEPARATOR . '*Controller.php') ?: [];
                sort($files, SORT_STRING);
                foreach ($files as $abs) {
                    $found[] = [
                        'module' => $moduleName,
                        'abs' => $abs,
                        'rel' => "app/modules/{$moduleName}/controllers/" . basename($abs),
                    ];
                }
            }
        }

        return $found;
    }

    private function resolveGitCommit(string $root): ?string
    {
        $cmd = 'git -C ' . escapeshellarg($root) . ' rev-parse HEAD 2>/dev/null';
        $output = @shell_exec($cmd);
        if (!is_string($output)) {
            return null;
        }
        $sha = trim($output);
        return preg_match('/^[0-9a-f]{40}$/', $sha) ? $sha : null;
    }
}
