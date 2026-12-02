<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Shared;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\Scripts\Inventory\ControllerAnalyzer;
use Tag\Scripts\Inventory\InventoryRunner;
use Tag\Shared\Infrastructure\Yii\PublicRoutes;

use function array_diff;
use function array_diff_key;
use function array_filter;
use function array_keys;
use function array_merge;
use function array_values;
use function basename;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function glob;
use function implode;
use function in_array;
use function is_array;
use function is_file;
use function json_decode;
use function json_encode;
use function preg_match;
use function sort;
use function sprintf;
use function str_replace;
use function str_starts_with;
use function strtolower;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

require_once dirname(__DIR__, 3) . '/scripts/lib/Inventory/AccessRuleEvaluator.php';
require_once dirname(__DIR__, 3) . '/scripts/lib/Inventory/ControllerAnalyzer.php';
require_once dirname(__DIR__, 3) . '/scripts/lib/Inventory/InventoryRunner.php';

/**
 * Negar por padrão (R2-SEC-02): toda action do TAG ou é pública (`app/config/public-routes/*.php`), ou está protegida
 * (o controller tem `accessControl` em `filters()` e nenhuma regra libera visitante para ela), ou está na baseline.
 *
 * `tests/_data/access-baseline.json` guarda o que hoje não é nem uma coisa nem outra. Ela só pode **encolher**:
 * - uma rota nova sem proteção e fora da lista pública reprova o teste (proteja a action ou liste-a como pública);
 * - uma rota da baseline que passou a ser protegida ou pública também reprova, para a baseline ser atualizada.
 *
 * Para encolher a baseline depois de proteger controllers:
 *   ACCESS_BASELINE_UPDATE=1 composer test:integration -- --filter AccessPolicyCoverage
 * O modo de atualização só remove rotas e nunca acrescenta (ele falha se a baseline precisaria crescer).
 *
 * Não usa banco nem o app Yii: lê o código dos controllers com o inventário de `scripts/inventory-actions.php`.
 */
final class AccessPolicyCoverageTest extends TestCase
{
    private const BASELINE = 'tests/_data/access-baseline.json';

    /** Classificações do inventário em que um visitante pode chegar à action. */
    private const REACHABLE_BY_GUEST = ['none', 'public', 'unknown'];

    public function testTheRealPublicRoutesFilesLoad(): void
    {
        $routes = $this->publicRoutes();

        self::assertNotSame([], $routes->all());
        // Rotas de que o login e as páginas de erro dependem: sem elas, ligar o enforce trancaria o sistema.
        foreach (['site/login', 'site/error', 'schoolreport/default/login', 'schoolreport/default/error'] as $route) {
            self::assertTrue($routes->matches($route), sprintf('A rota "%s" precisa estar na lista pública.', $route));
        }
    }

    public function testEveryPublicRouteExistsInTheCode(): void
    {
        $known = array_keys($this->guestReachableRoutes() + $this->protectedRoutes());
        $missing = [];

        foreach ($this->publicRoutes()->all() as $pattern) {
            $matcher = new PublicRoutes([$pattern]);
            $found = false;
            foreach ($known as $route) {
                if ($matcher->matches($route)) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $missing[] = $pattern;
            }
        }

        self::assertSame(
            [],
            $missing,
            'Rotas públicas que não existem em nenhum controller (erro de digitação ou action removida): '
            . implode(', ', $missing),
        );
    }

    public function testNoActionIsLeftUnprotectedOutsideThePublicListAndTheBaseline(): void
    {
        $uncovered = $this->uncoveredRoutes();
        $baseline = $this->baselineRoutes();

        $new = array_values(array_diff($uncovered, $baseline));
        self::assertSame(
            [],
            $new,
            "Actions que um visitante alcança, que não estão na lista pública nem na baseline.\n"
            . "Proteja a action (accessControl em filters() e regra para '@') ou, se for pública de verdade, liste em app/config/public-routes:\n  "
            . implode("\n  ", $new),
        );
    }

    public function testTheBaselineOnlyShrinks(): void
    {
        $uncovered = $this->uncoveredRoutes();
        $baseline = $this->baselineRoutes();

        $stale = array_values(array_diff($baseline, $uncovered));

        if (getenv('ACCESS_BASELINE_UPDATE') === '1') {
            $this->writeBaseline($uncovered);
            self::assertTrue(true);

            return;
        }

        self::assertSame(
            [],
            $stale,
            "Rotas da baseline que já estão protegidas, públicas ou removidas. Tire da " . self::BASELINE
            . " (ACCESS_BASELINE_UPDATE=1 faz isso):\n  " . implode("\n  ", $stale),
        );
    }

    public function testEveryControllerExtendsTheBaseController(): void
    {
        $baseline = $this->baselineData();
        $allowed = $baseline['controllersOutsideBase'] ?? [];
        self::assertIsArray($allowed);

        $outside = [];
        foreach ($this->controllerParents() as $path => $parent) {
            if ($parent !== 'Controller' && !in_array($path, $allowed, true)) {
                // pai que não é o Controller: precisa ser outro controller do projeto que chegue nele
                if (!$this->reachesBaseController($parent)) {
                    $outside[] = $path;
                }
            }
        }
        sort($outside);

        self::assertSame(
            [],
            $outside,
            "Controllers que não estendem app/components/Controller escapam da AccessPolicy:\n  " . implode("\n  ", $outside),
        );

        // e a lista de exceções da baseline não pode guardar controller que já foi corrigido
        $stale = [];
        foreach ($allowed as $path) {
            $parent = $this->controllerParents()[$path] ?? null;
            if ($parent === null || $parent === 'Controller' || $this->reachesBaseController((string) $parent)) {
                $stale[] = $path;
            }
        }
        self::assertSame([], $stale, 'Tire da baseline (controllersOutsideBase) o que já estende o Controller.');
    }

    public function testNoControllerOverridesTheHookTheAccessPolicyRunsIn(): void
    {
        $overrides = [];
        foreach (array_keys($this->controllerParents()) as $path) {
            $source = (string) file_get_contents(dirname(__DIR__, 3) . '/' . $path);
            if (preg_match('/function\s+(runActionWithFilters|run)\s*\(/', $source) === 1) {
                $overrides[] = $path;
            }
        }
        sort($overrides);

        self::assertSame(
            [],
            $overrides,
            "Controllers que sobrescrevem run() ou runActionWithFilters() podem escapar da AccessPolicy:\n  " . implode("\n  ", $overrides),
        );
    }

    /**
     * @return array<string, array<string, mixed>> rota em minúsculas para a action do inventário
     */
    private function inventory(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $root = dirname(__DIR__, 3);
        $data = (new InventoryRunner(new ControllerAnalyzer()))->run($root);
        $routes = [];
        foreach ($data['controllers'] ?? [] as $controller) {
            foreach ($controller['actions'] ?? [] as $action) {
                $routes[strtolower((string) $action['route'])] = $action;
            }
        }

        return $cache = $routes;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function guestReachableRoutes(): array
    {
        return array_filter(
            $this->inventory(),
            static fn (array $action): bool => in_array($action['access'] ?? null, self::REACHABLE_BY_GUEST, true),
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function protectedRoutes(): array
    {
        return array_diff_key($this->inventory(), $this->guestReachableRoutes());
    }

    /**
     * @return list<string> rotas que um visitante alcança, fora da lista pública, ordenadas
     */
    private function uncoveredRoutes(): array
    {
        $public = $this->publicRoutes();
        $uncovered = [];
        foreach (array_keys($this->guestReachableRoutes()) as $route) {
            if (!$public->matches($route)) {
                $uncovered[] = $route;
            }
        }
        sort($uncovered);

        return $uncovered;
    }

    private function publicRoutes(): PublicRoutes
    {
        return PublicRoutes::fromDirectory(dirname(__DIR__, 3) . '/app/config/public-routes');
    }

    /**
     * @return array<string, mixed>
     */
    private function baselineData(): array
    {
        $path = dirname(__DIR__, 3) . '/' . self::BASELINE;
        if (!is_file($path)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        return is_array($data) ? $data : [];
    }

    /**
     * @return list<string>
     */
    private function baselineRoutes(): array
    {
        $routes = $this->baselineData()['unprotectedRoutes'] ?? [];
        if (!is_array($routes)) {
            throw new RuntimeException('A baseline precisa ter "unprotectedRoutes" como lista.');
        }

        $list = [];
        foreach ($routes as $route) {
            $list[] = strtolower((string) $route);
        }

        return $list;
    }

    /**
     * @param list<string> $uncovered
     */
    private function writeBaseline(array $uncovered): void
    {
        $existing = $this->baselineRoutes();
        $path = dirname(__DIR__, 3) . '/' . self::BASELINE;

        if ($existing !== []) {
            $grows = array_values(array_diff($uncovered, $existing));
            if ($grows !== []) {
                throw new RuntimeException(
                    "A baseline não pode crescer. Proteja ou liste como pública:\n  " . implode("\n  ", $grows),
                );
            }
        }

        $data = $this->baselineData();
        $data['_comment'] = 'Actions que um visitante alcança hoje e que não estão na lista pública (app/config/public-routes). '
            . 'Só pode encolher (AccessPolicyCoverageTest). ACCESS_BASELINE_UPDATE=1 remove o que foi protegido.';
        $data['unprotectedRoutes'] = $uncovered;
        $data['controllersOutsideBase'] = $data['controllersOutsideBase'] ?? [];

        file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
    }

    /**
     * @return array<string, string> caminho do arquivo do controller para o nome da classe pai
     */
    private function controllerParents(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $root = dirname(__DIR__, 3);
        $files = array_merge(
            glob($root . '/app/controllers/*Controller.php') ?: [],
            glob($root . '/app/modules/*/controllers/*Controller.php') ?: [],
            glob($root . '/app/modules/*/controllers/*/*Controller.php') ?: [],
        );

        $parents = [];
        foreach ($files as $file) {
            $rel = str_replace($root . '/', '', str_replace('\\', '/', $file));
            // O módulo `api` (B4, R3-API-02) só existe em `app/config/api.php` (entrada `api.php`), tem autenticação
            // própria (`ApiController extends CController`) e não passa pela `AccessPolicy` web.
            if (str_starts_with($rel, 'app/modules/api/controllers/')) {
                continue;
            }
            $source = (string) file_get_contents($file);
            if (preg_match('/^\s*(?:abstract\s+|final\s+)?class\s+\w+\s+extends\s+\\\\?(\w+)/m', $source, $match) === 1) {
                $parents[$rel] = $match[1];
            }
        }

        return $cache = $parents;
    }

    private function reachesBaseController(string $parent): bool
    {
        $byClass = [];
        foreach ($this->controllerParents() as $path => $parentName) {
            $byClass[$this->className($path)] = $parentName;
        }

        $seen = [];
        while (isset($byClass[$parent]) && !in_array($parent, $seen, true)) {
            $seen[] = $parent;
            $parent = $byClass[$parent];
        }

        return $parent === 'Controller';
    }

    private function className(string $path): string
    {
        return str_replace('.php', '', basename($path));
    }
}
