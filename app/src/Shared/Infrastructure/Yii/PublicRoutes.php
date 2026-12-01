<?php

declare(strict_types=1);

namespace Tag\Shared\Infrastructure\Yii;

use InvalidArgumentException;

use function array_unique;
use function array_values;
use function count;
use function explode;
use function glob;
use function is_array;
use function is_file;
use function is_string;
use function preg_match;
use function rtrim;
use function sort;
use function sprintf;
use function strtolower;
use function trim;

/**
 * As rotas que um visitante pode abrir sem login.
 *
 * Cada arquivo de `app/config/public-routes/*.php` devolve uma lista de rotas no formato `modulo/controller/action`
 * (ou `controller/action`, para os controllers da raiz). O último segmento pode ser `*` e vale para exatamente um
 * segmento: `farmer/default/*` cobre todas as actions daquele controller, e `site/*` cobre as actions do SiteController,
 * mas nenhum dos dois cobre uma rota com mais segmentos. Tudo é comparado em minúsculas, porque o `urlManager` do TAG
 * não diferencia caixa.
 *
 * Um arquivo inválido derruba a carga: uma lista pública quebrada não pode virar uma lista vazia ou frouxa sem aviso.
 */
final class PublicRoutes
{
    /** Segmentos `[a-z0-9_-]`, ao menos dois, com `*` só no último. */
    private const ROUTE_PATTERN = '#^[a-z0-9_-]+(?:/[a-z0-9_-]+)+$|^[a-z0-9_-]+(?:/[a-z0-9_-]+)*/\*$#D';

    /** @var list<string> */
    private readonly array $routes;

    /**
     * @param list<string> $routes
     *
     * @throws InvalidArgumentException se alguma rota não seguir o formato
     */
    public function __construct(array $routes)
    {
        $normalized = [];
        foreach ($routes as $route) {
            $normalized[] = self::normalize($route);
        }

        $unique = array_values(array_unique($normalized));
        sort($unique);
        $this->routes = $unique;
    }

    /**
     * @throws InvalidArgumentException se a pasta não existir ou não tiver arquivos, ou se algum arquivo não devolver uma lista de rotas válidas
     */
    public static function fromDirectory(string $directory): self
    {
        $directory = rtrim($directory, '/\\');
        $files = glob($directory . '/*.php');
        if ($files === false) {
            throw new InvalidArgumentException(sprintf('Não foi possível ler a pasta de rotas públicas "%s".', $directory));
        }

        if ($files === []) {
            // Pasta ausente ou sem nenhum arquivo: com o enforce ligado isso trancaria até o login. Falha em vez de
            // virar uma lista vazia.
            throw new InvalidArgumentException(sprintf('Nenhum arquivo de rotas públicas em "%s".', $directory));
        }

        sort($files);

        $routes = [];
        foreach ($files as $file) {
            if (!is_file($file)) {
                continue;
            }

            // `require` e não `require_once`: o `require_once` devolve `true` a partir da segunda leitura, e cada
            // chamada precisa do valor devolvido pelo arquivo de configuração.
            $list = (static fn (string $path): mixed => require $path)($file); // NOSONAR
            if (!is_array($list)) {
                throw new InvalidArgumentException(sprintf('O arquivo "%s" deve devolver uma lista de rotas.', $file));
            }

            foreach ($list as $route) {
                if (!is_string($route)) {
                    throw new InvalidArgumentException(sprintf('O arquivo "%s" tem uma rota que não é texto.', $file));
                }
                $routes[] = $route;
            }
        }

        return new self($routes);
    }

    public function matches(string $route): bool
    {
        $segments = explode('/', strtolower(trim($route, '/')));

        foreach ($this->routes as $pattern) {
            if (self::patternMatches(explode('/', $pattern), $segments)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string> as rotas e os padrões carregados, normalizados, sem repetição e em ordem
     */
    public function all(): array
    {
        return $this->routes;
    }

    /**
     * @param list<string> $pattern
     * @param list<string> $segments
     */
    private static function patternMatches(array $pattern, array $segments): bool
    {
        if (count($pattern) !== count($segments)) {
            return false;
        }

        foreach ($pattern as $index => $part) {
            if ($part !== '*' && $part !== $segments[$index]) {
                return false;
            }
        }

        return true;
    }

    private static function normalize(string $route): string
    {
        $normalized = strtolower(trim($route, '/'));

        if (preg_match(self::ROUTE_PATTERN, $normalized) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'Rota pública inválida: "%s". Use modulo/controller/action (ou controller/action), com * só no último segmento.',
                $route,
            ));
        }

        return $normalized;
    }
}
