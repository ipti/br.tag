<?php

declare(strict_types=1);

/**
 * Router do servidor embutido (`php -S`) usado pelos testes de contrato em `tests/Api/`.
 *
 * `instance.php` extrai o tenant de `$_SERVER['HTTP_HOST']` (e só cai em `demo.tag.ong.br` quando o host
 * é exatamente `localhost`, sem `:porta`). Este router fixa `HTTP_HOST` para o valor configurado em
 * `TEST_API_HOST` (padrão `localhost`) antes de incluir `api.php` e despacha apenas `/api/*` e `/api.php`.
 */

$root = dirname(__DIR__, 2);
$uri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
$path = parse_url($uri, PHP_URL_PATH);
$path = is_string($path) ? $path : '/';

if (!str_starts_with($path, '/api/') && $path !== '/api.php') {
    http_response_code(404);
    header('Content-Type: application/problem+json; charset=utf-8');
    echo json_encode([
        'type' => 'about:blank',
        'title' => 'Not Found',
        'status' => 404,
        'detail' => 'Recurso não encontrado.',
        'instance' => $path,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    return true;
}

$configuredHost = getenv('TEST_API_HOST');
$targetHost = is_string($configuredHost) && trim($configuredHost) !== '' ? trim($configuredHost) : 'localhost';

// Se a requisição já veio com Host explícito sem porta (ex.: teste de outro tenant), preserva;
// caso contrário (127.0.0.1:<porta> ou localhost:<porta>), fixa no host de teste configurado.
$incomingHost = is_string($_SERVER['HTTP_HOST'] ?? null) ? trim($_SERVER['HTTP_HOST']) : '';
if ($incomingHost === '' || str_contains($incomingHost, ':') || str_starts_with($incomingHost, '127.0.0.1')) {
    $_SERVER['HTTP_HOST'] = $targetHost;
}

$_SERVER['SCRIPT_FILENAME'] = $root . '/api.php';
$_SERVER['SCRIPT_NAME'] = '/api.php';
$_SERVER['PHP_SELF'] = '/api.php';

require $root . '/api.php';

return true;
