<?php

/** Catraca aproximada do legado: nenhuma dependência de frameworks ou Composer. */
final class FrontendMetrics
{
    private const METRICS = [
        'bs2_btn', 'bs2_control_group', 'bs2_innerLR', 'bs2_row_fluid', 'bs2_span', 'bs2_widget',
        'dialogs', 'inline_handler', 'inline_script', 'inline_style', 'jquery_legacy', 'js_toplevel',
        'register_script_file', 'route_literal',
    ];

    /**
     * Caminhos onde um link simbólico esconderia código da medição. Casa a pasta inteira (sem barra final) e o que
     * está dentro dela: trocar `js/` ou `app/modules/x/views` por um link também precisa reprovar.
     */
    private const MONITORED_LINK = '~^(?:app/modules/[^/]+(?:/(?:views|layouts|resources)(?:/|$)|$)|js(?:/|$)|themes/default/(?:js|views)(?:/|$))~';

    public function run(array $argv): int
    {
        $options = ['root' => dirname(__DIR__, 3), 'base' => 'origin/main', 'module' => null, 'out' => null, 'update' => false];
        foreach (array_slice($argv, 1) as $arg) {
            if ($arg === '--update') {
                $options['update'] = true;
            } elseif (preg_match('/^--(root|base|module|out)=(.+)$/', $arg, $match)) {
                $options[$match[1]] = $match[2];
            } else {
                throw new InvalidArgumentException('Opção inválida: ' . $arg);
            }
        }
        $root = realpath($options['root']);
        if ($root === false || !is_dir($root)) {
            throw new FrontendMetricsException('Diretório raiz inexistente.');
        }
        if ($options['module'] !== null && !preg_match('/^[a-zA-Z0-9_-]+$/', $options['module'])) {
            throw new InvalidArgumentException('Módulo inválido.');
        }
        $current = $this->scan($root, $options['module']);
        if ($options['out'] !== null) {
            if ($options['update']) {
                throw new InvalidArgumentException('--out e --update não podem ser combinados.');
            }
            $json = $this->json($current);
            if ($options['out'] === '-') {
                echo $json;
            }
            elseif (file_put_contents($options['out'], $json) === false) {
                throw new FrontendMetricsException('Não foi possível escrever o relatório.');
            }
            return 0;
        }

        $this->validateRef($options['base']);
        $base = trim($this->git($root, ['merge-base', $options['base'], 'HEAD']));
        if (!preg_match('/^[a-f0-9]{40,64}$/', $base)) {
            throw new FrontendMetricsException('Não foi possível determinar a base comum.');
        }
        $changes = $this->changes($root, $base);
        $trusted = $this->baseBaselines($root, $base, $options['module']);
        $working = $this->diskBaselines($root, $options['module']);
        // Para a primeira instalação, recupera os totais da base a partir das alterações.
        $baseState = $this->reconstructBase($root, $base, $current, $changes, $options['module']);
        $violations = [];
        foreach ($working as $module => $baseline) {
            $reference = $trusted[$module] ?? $baseState[$module] ?? $this->emptyModule();
            foreach (self::METRICS as $metric) {
                if (($baseline['totals'][$metric] ?? 0) > ($reference['totals'][$metric] ?? 0)) {
                    $violations[] = "metrics/baseline/$module.json: $metric " . ($reference['totals'][$metric] ?? 0) . ' → ' . $baseline['totals'][$metric];
                }
            }
        }
        $reference = $trusted;
        foreach ($baseState as $module => $data) {
            if (!isset($reference[$module])) {
                $reference[$module] = $data;
            }
        }
        foreach ($current as $module => $data) {
            $baseline = $reference[$module] ?? $this->emptyModule();
            foreach (self::METRICS as $metric) {
                $before = $baseline['totals'][$metric] ?? 0;
                $after = $data['totals'][$metric];
                if ($after > $before) {
                    $violations[] = "$module: $metric $before → $after";
                }
                // Uma redução já registrada no checkout não pode ser sobrescrita por --update.
                if (isset($working[$module]) && $after > $working[$module]['totals'][$metric]) {
                    $violations[] = "$module (baseline local): $metric " . $working[$module]['totals'][$metric] . " → $after";
                }
            }
        }
        foreach ($trusted as $module => $data) {
            if (isset($current[$module]) && !isset($working[$module])) {
                $violations[] = "metrics/baseline/$module.json: baseline ausente";
            }
        }
        foreach ($changes as $path => $status) {
            if (is_link($root . '/' . $path) && preg_match(self::MONITORED_LINK, $path)) {
                $violations[] = "$path: link simbólico não pode ser medido com segurança";
                continue;
            }
            $module = $this->moduleFor($path);
            if ($module === null || ($options['module'] !== null && $module !== $options['module'])) {
                continue;
            }
            $now = $current[$module]['files'][$path] ?? [];
            if ($status === 'A') {
                foreach ($now as $metric => $count) {
                    if ($count > 0) {
                        $violations[] = "$path: $metric 0 → $count";
                    }
                }
            } elseif ($status === 'M') {
                $before = $this->metricsFor($path, $this->gitShow($root, $base, $path));
                foreach (self::METRICS as $metric) {
                    if (strncmp($metric, 'bs2_', 4) === 0 && ($now[$metric] ?? 0) > ($before[$metric] ?? 0)) {
                        $violations[] = "$path: $metric " . ($before[$metric] ?? 0) . ' → ' . $now[$metric];
                    }
                }
            }
        }
        if ($violations) {
            foreach (array_unique($violations) as $violation) {
                fwrite(STDERR, $violation . "\n");
            }
            return 1;
        }
        if ($options['update']) {
            $dir = $root . '/metrics/baseline';
            if (!is_dir($dir) && !mkdir($dir, 0777, true)) {
                throw new FrontendMetricsException('Não foi possível criar diretório da baseline.');
            }
            foreach ($current as $module => $data) {
                if (file_put_contents($dir . '/' . $module . '.json', $this->json($data)) === false) {
                    throw new FrontendMetricsException('Falha ao salvar baseline.');
                }
            }
            foreach (array_keys($working) as $module) {
                if (!isset($current[$module]) && !unlink($dir . '/' . $module . '.json')) {
                    throw new FrontendMetricsException('Falha ao remover baseline órfã.');
                }
            }
        }
        foreach ($current as $module => $data) {
            echo str_pad($module, 24) . ' ' . implode(' ', array_map(function ($key) use ($data) { return $key . '=' . $data['totals'][$key]; }, self::METRICS)) . "\n";
        }
        return 0;
    }

    private function json($value): string
    {
        if ($value === []) {
            $value = new stdClass();
        }
        $json = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new FrontendMetricsException('Falha ao codificar JSON: ' . json_last_error_msg());
        }
        return $json . "\n";
    }

    private function emptyModule(): array
    {
        return ['files' => [], 'totals' => array_fill_keys(self::METRICS, 0)];
    }

    private function scan(string $root, ?string $onlyModule): array
    {
        $result = [];
        foreach (['app/modules', 'js', 'themes/default/js', 'themes/default/views'] as $path) {
            $folder = $root . '/' . $path;
            if (!is_dir($folder)) {
                continue;
            }
            $directory = new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS);
            $filtered = new RecursiveCallbackFilterIterator($directory, function ($entry) use ($root, $path) {
                if ($entry->isLink()) {
                    return false;
                }
                if (!$entry->isDir()) {
                    return true;
                }
                if (in_array(strtolower($entry->getFilename()), ['lib', 'vendor', 'node_modules'], true)) {
                    return false;
                }
                if ($path === 'themes/default/js') {
                    return false;
                }
                $relative = str_replace('\\', '/', substr($entry->getPathname(), strlen($root) + 1));
                if (preg_match('~^app/modules/[^/]+/([^/]+)$~', $relative, $match)) {
                    return in_array($match[1], ['views', 'layouts', 'resources'], true);
                }
                return true;
            });
            $iterator = new RecursiveIteratorIterator($filtered);
            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->isLink()) {
                    continue;
                }
                $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                $module = $this->moduleFor($relative);
                if ($module === null || ($onlyModule !== null && $module !== $onlyModule)) {
                    continue;
                }
                $counts = $this->metricsFor($relative, file_get_contents($file->getPathname()));
                if ($counts) {
                    if (!isset($result[$module])) {
                        $result[$module] = $this->emptyModule();
                    }
                    $result[$module]['files'][$relative] = $counts;
                    foreach ($counts as $metric => $count) {
                        $result[$module]['totals'][$metric] += $count;
                    }
                }
            }
        }
        foreach ($result as &$module) {
            ksort($module['files']);
        }
        unset($module);
        ksort($result);
        return $result;
    }

    private function moduleFor(string $path): ?string
    {
        if (preg_match('~(?:^|/)(?:lib|vendor|node_modules)/~i', $path) || preg_match('/\.min\.js$/i', $path)) {
            return null;
        }
        if (preg_match('~^app/modules/([^/]+)/(views|layouts)/.+\.php$~i', $path, $m)) {
            return $m[1];
        }
        if (preg_match('~^app/modules/([^/]+)/resources/.+\.js$~i', $path, $m)) {
            return $m[1];
        }
        if (preg_match('~^themes/default/views/layouts/.+\.php$~i', $path)) {
            return 'plataforma';
        }
        if (preg_match('~^themes/default/views/[^/]+/.+\.php$~i', $path)) {
            return 'raiz';
        }
        if (preg_match('~^themes/default/js/(?:common|util)\.js$~i', $path)) {
            return 'plataforma';
        }
        if (!preg_match('~^js/([^/]+)/.+\.js$~i', $path, $m)) {
            return null;
        }
        $map = ['admin' => 'systemadmin', 'classroom' => 'classroom', 'instructor' => 'instructor', 'courseplan' => 'courseplan', 'notifications' => 'notifications', 'censo' => 'raiz', 'site' => 'raiz', 'layout' => 'plataforma', 'datatables' => 'plataforma', 'reports' => 'schoolreport'];
        if ($m[1] === 'enrollment') {
            return preg_match('~^js/enrollment/(?:grades|gradesRelease|reportCard)/~i', $path) ? 'grades' : 'student';
        }
        return $map[$m[1]] ?? 'plataforma';
    }

    private function countMatches(string $pattern, string $text): int
    {
        $count = preg_match_all($pattern, $text, $matches);
        if ($count === false) {
            throw new FrontendMetricsException('Erro de expressão regular: ' . $pattern);
        }
        return $count;
    }

    private function metricsFor(string $path, string $source): array
    {
        $counts = array_fill_keys(self::METRICS, 0);
        $isJs = strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'js';
        $scripts = [];
        if ($isJs) {
            $scripts[] = ['source' => $source, 'module' => false];
        }
        else {
            preg_match_all('~<script\b([^>]*)>(.*?)</script\s*>~is', $source, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                if (preg_match('~\bsrc\s*=~i', $match[1]) || preg_match('~\btype\s*=\s*["\'](?:application/(?:json|ld\+json)|[^"\']*(?:template|html))~i', $match[1])) {
                    continue;
                }
                $counts['inline_script']++;
                $scripts[] = [
                    'source' => $match[2],
                    'module' => (bool) preg_match('~\btype\s*=\s*(?:["\']module["\']|module(?:\s|$))~i', $match[1]),
                ];
            }
            $counts['inline_script'] += $this->countMatches('/\bregisterScript\s*\(/', $source);
            $counts['register_script_file'] = $this->countMatches('/\bregisterScriptFile\s*\(/', $source);
            $counts['inline_handler'] = $this->countMatches('/(?<![\w:-])on[a-z]+\s*=/i', $source) + $this->countMatches('/["\']on[a-z]+["\']\s*=>/i', $source);
            $counts['inline_style'] = $this->countMatches('/(?<![\w:-])style\s*=/i', $source) + $this->countMatches('/<style\b/i', $source);
            preg_match_all('/(?<![\w:-])class\s*=\s*(["\'])(.*?)\1|["\']class["\']\s*=>\s*(["\'])(.*?)\3/is', $source, $classes, PREG_SET_ORDER);
            foreach ($classes as $classMatch) {
                $value = !empty($classMatch[1]) ? $classMatch[2] : $classMatch[4];
                foreach (preg_split('/\s+/', trim($value)) as $class) {
                    if (preg_match('/^span\d+$/', $class)) {
                        $counts['bs2_span']++;
                    }
                    elseif ($class === 'row-fluid') {
                        $counts['bs2_row_fluid']++;
                    }
                    elseif ($class === 'control-group') {
                        $counts['bs2_control_group']++;
                    }
                    elseif ($class === 'btn' || strncmp($class, 'btn-', 4) === 0) {
                        $counts['bs2_btn']++;
                    }
                    elseif ($class === 'widget') {
                        $counts['bs2_widget']++;
                    }
                    elseif ($class === 'innerLR') {
                        $counts['bs2_innerLR']++;
                    }
                }
            }
        }
        foreach ($scripts as $item) {
            $script = $item['source'];
            $counts['route_literal'] += substr_count($script, '?r=');
            $counts['dialogs'] += $this->countMatches('/(?<![\w$])(?:alert|confirm)\s*\(/', $script);
            $counts['jquery_legacy'] += $this->countMatches('/\.success\s*\(|\$\.parseJSON\s*\(|\.size\s*\(/', $script);
            $clean = $this->cleanJs($script);
            if (!$item['module'] && !preg_match('/(?:^|[;\n])\s*(?:import|export)(?=\s|[{*])/m', $clean)) {
                $counts['js_toplevel'] += $this->topLevel($clean);
            }
        }
        return array_filter($counts, function ($count) { return $count !== 0; });
    }

    private function cleanJs(string $js): string
    {
        // Mantém quebras de linha enquanto oculta comentários e literais para contar apenas declarações reais.
        return preg_replace_callback('~//[^\r\n]*|/\*[\s\S]*?\*/|"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'|`(?:\\\\.|[^`\\\\])*`~', function ($m) {
            return preg_replace('/[^\r\n]/', ' ', $m[0]);
        }, $js);
    }

    private function topLevel(string $clean): int
    {
        preg_match_all('/(?<![\w.$])(?:function\s+[A-Za-z_$][\w$]*\s*\(|(?:var|let|const)\s+[A-Za-z_$][\w$]*)/', $clean, $matches, PREG_OFFSET_CAPTURE);
        $targets = [];
        foreach ($matches[0] as $match) {
            $targets[$match[1]] = true;
        }
        $depth = 0;
        $count = 0;
        $length = strlen($clean);
        for ($i = 0; $i < $length; $i++) {
            if (isset($targets[$i]) && $depth === 0) {
                $count++;
            }
            if ($clean[$i] === '{') {
                $depth++;
            }
            elseif ($clean[$i] === '}') {
                $depth = max(0, $depth - 1);
            }
        }
        return $count;
    }

    private function git(string $root, array $args, bool $allowFailure = false): ?string
    {
        $pipes = [];
        $process = proc_open(array_merge(['git', '-C', $root], $args), [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            throw new FrontendMetricsException('Não foi possível executar o Git.');
        }
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        if ($code !== 0) {
            if ($allowFailure) {
                return null;
            }
            throw new FrontendMetricsException('Git falhou: ' . trim($error));
        }
        return $output;
    }

    private function validateRef(string $ref): void
    {
        if (!preg_match('~^[A-Za-z0-9_./-]+$~', $ref) || $ref[0] === '-' || strpos($ref, '..') !== false) {
            throw new InvalidArgumentException('Referência Git inválida.');
        }
    }

    private function changes(string $root, string $ref): array
    {
        $this->validateRef($ref);
        $result = [];
        // A ref já é o merge-base; inclui commits, índice e arquivos de trabalho.
        $output = $this->git($root, ['diff', '--name-status', '-z', '--no-renames', $ref, '--']);
        $items = explode("\0", rtrim($output, "\0"));
        for ($i = 0; $i + 1 < count($items); $i += 2) {
            $status = substr($items[$i], 0, 1);
            if (in_array($status, ['A', 'M', 'D', 'T'], true)) {
                $result[$items[$i + 1]] = $status === 'T' ? 'M' : $status;
            }
        }
        $untracked = $this->git($root, ['ls-files', '--others', '--exclude-standard', '-z']);
        foreach (array_filter(explode("\0", $untracked), 'strlen') as $path) {
            $monitoredLink = is_link($root . '/' . $path)
                && preg_match(self::MONITORED_LINK, $path);
            if ($this->moduleFor($path) !== null || $monitoredLink) {
                $result[$path] = 'A';
            }
        }
        // Um arquivo novo no conjunto de commits continua novo, mesmo se editado localmente.
        foreach ($result as $path => $status) {
            if ($this->moduleFor($path) === null) {
                continue;
            }
            $existsInBase = $this->git($root, ['cat-file', '-e', $ref . ':' . $path], true) !== null;
            if (!$existsInBase && $status === 'D') {
                unset($result[$path]);
            }
            elseif (!$existsInBase) {
                $result[$path] = 'A';
            }
            elseif ($status === 'A') {
                $result[$path] = 'M';
            }
        }
        return $result;
    }

    private function gitShow(string $root, string $ref, string $path): string
    {
        return $this->git($root, ['show', $ref . ':' . $path]);
    }

    private function parseBaseline(string $json, string $name): array
    {
        $value = json_decode($json, true);
        if (!is_array($value) || !isset($value['files'], $value['totals']) || !is_array($value['files']) || !is_array($value['totals'])) {
            throw new FrontendMetricsException('Baseline inválida: ' . $name);
        }
        $sum = array_fill_keys(self::METRICS, 0);
        foreach ($value['files'] as $counts) {
            if (!is_array($counts)) {
                throw new FrontendMetricsException('Arquivo inválido na baseline: ' . $name);
            }
            foreach ($counts as $metric => $count) {
                if (!array_key_exists($metric, $sum) || !is_int($count) || $count < 0) {
                    throw new FrontendMetricsException('Métrica inválida na baseline: ' . $name);
                }
                $sum[$metric] += $count;
            }
        }
        foreach ($sum as $metric => $count) {
            if (!isset($value['totals'][$metric]) || !is_int($value['totals'][$metric]) || $value['totals'][$metric] !== $count) {
                throw new FrontendMetricsException('Totais inconsistentes na baseline: ' . $name);
            }
        }
        return $value;
    }

    private function baseBaselines(string $root, string $ref, ?string $onlyModule): array
    {
        $result = [];
        $output = $this->git($root, ['ls-tree', '-r', '-z', '--name-only', $ref, '--', 'metrics/baseline']);
        foreach (array_filter(explode("\0", $output), 'strlen') as $path) {
            if (!preg_match('~^metrics/baseline/([a-zA-Z0-9_-]+)\.json$~', $path, $match)) {
                continue;
            }
            if ($onlyModule !== null && $match[1] !== $onlyModule) {
                continue;
            }
            $result[$match[1]] = $this->parseBaseline($this->gitShow($root, $ref, $path), $path);
        }
        return $result;
    }

    private function diskBaselines(string $root, ?string $onlyModule): array
    {
        $result = [];
        foreach (glob($root . '/metrics/baseline/*.json') ?: [] as $path) {
            $module = basename($path, '.json');
            if (!preg_match('/^[a-zA-Z0-9_-]+$/', $module)) {
                throw new FrontendMetricsException('Nome de baseline inválido.');
            }
            if ($onlyModule !== null && $module !== $onlyModule) {
                continue;
            }
            $result[$module] = $this->parseBaseline(file_get_contents($path), $path);
        }
        return $result;
    }

    private function reconstructBase(string $root, string $ref, array $current, array $changes, ?string $onlyModule): array
    {
        $base = $current;
        foreach ($changes as $path => $status) {
            $module = $this->moduleFor($path);
            if ($module === null || ($onlyModule !== null && $module !== $onlyModule)) {
                continue;
            }
            if (!isset($base[$module])) {
                $base[$module] = $this->emptyModule();
            }
            $now = $base[$module]['files'][$path] ?? [];
            foreach ($now as $metric => $count) {
                $base[$module]['totals'][$metric] -= $count;
            }
            unset($base[$module]['files'][$path]);
            if ($status !== 'A') {
                $old = $this->metricsFor($path, $this->gitShow($root, $ref, $path));
                if ($old) {
                    $base[$module]['files'][$path] = $old;
                    foreach ($old as $metric => $count) {
                        $base[$module]['totals'][$metric] += $count;
                    }
                }
            }
        }
        return $base;
    }
}
