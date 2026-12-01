<?php

declare(strict_types=1);

namespace Tag\Shared\Http;

use function is_string;
use function preg_match;
use function str_contains;
use function str_starts_with;
use function strtolower;
use function substr;
use function trim;

/**
 * Trava de rota da API: garante que a entrada `api.php` só despache rotas sob o módulo `api/`.
 *
 * Sem esta trava, um cliente poderia passar `?r=administrator/index` ou `?__route=site/login`
 * (ou explorar o comportamento do `CUrlManager` que prioriza `$_GET[$routeVar]`) e alcançar
 * controllers web por dentro da entrada da API.
 */
final class ApiRouteGuard
{
    public static function isAllowed(mixed $route): bool
    {
        if (!is_string($route)) {
            return false;
        }

        $normalized = strtolower(trim($route, '/'));

        if ($normalized === '' || !str_starts_with($normalized, 'api/')) {
            return false;
        }

        if (str_contains($normalized, '..') || str_contains($normalized, '\\')) {
            return false;
        }

        $remainder = substr($normalized, 4);
        if ($remainder === '') {
            return false;
        }

        return preg_match('/^[a-z0-9_]+(?:\/[a-z0-9_]+)*$/D', $remainder) === 1;
    }
}
