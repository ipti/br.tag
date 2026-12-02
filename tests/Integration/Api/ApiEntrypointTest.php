<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Api;

use PHPUnit\Framework\TestCase;
use RuntimeException;

use function array_merge;
use function dirname;
use function explode;
use function fclose;
use function file_get_contents;
use function fopen;
use function fsockopen;
use function getenv;
use function implode;
use function is_array;
use function is_resource;
use function is_string;
use function json_decode;
use function microtime;
use function preg_match;
use function proc_close;
use function proc_open;
use function proc_terminate;
use function str_starts_with;
use function stream_context_create;
use function stream_get_contents;
use function stream_get_meta_data;
use function stream_socket_get_name;

use function stream_socket_server;
use function strpos;
use function strtolower;
use function substr;
use function trim;
use function usleep;

use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;

final class ApiEntrypointTest extends TestCase
{
    /** @var resource|null */
    private static $serverProcess = null;

    private static string $baseUrl = '';

    public static function setUpBeforeClass(): void
    {
        $port = self::pickFreePort();
        self::$baseUrl = 'http://127.0.0.1:' . $port;

        $root = dirname(__DIR__, 3);
        $router = __DIR__ . '/router.php';

        /** @var array<string, string> $env */
        $env = [];
        foreach ($_ENV as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $env[$key] = $value;
            }
        }
        $env['API_CORS_ORIGINS'] = 'http://permitida,https://app.tag.ong.br';
        $env['HOST_DB_TAG'] = self::envOrDefault('HOST_DB_TAG', 'mysql');
        $env['USER_DB_TAG'] = self::envOrDefault('USER_DB_TAG', 'root');
        $env['PWD_DB_TAG'] = self::envOrDefault('PWD_DB_TAG', 'root');
        $env['SENTRY_DSN'] = '';

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $root, $router],
            $descriptors,
            $pipes,
            $root,
            $env,
        );

        if (!is_resource($process)) {
            throw new RuntimeException('Não foi possível iniciar o servidor embutido do PHP para os testes da API.');
        }

        foreach ($pipes as $pipe) {
            fclose($pipe);
        }

        self::$serverProcess = $process;
        self::waitForServer($port);
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$serverProcess)) {
            proc_terminate(self::$serverProcess);
            proc_close(self::$serverProcess);
            self::$serverProcess = null;
        }
    }

    public function testPingWithoutTokenReturns401ProblemJsonWithoutCookies(): void
    {
        $response = self::request('GET', '/api/v1/ping');

        self::assertSame(401, $response['status']);
        self::assertStringContainsString('application/problem+json', $response['headers']['content-type'] ?? '');
        self::assertArrayNotHasKey('set-cookie', $response['headers'], 'GET /api/v1/ping sem token não pode emitir PHPSESSID.');

        $body = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame(401, $body['status'] ?? null);
        self::assertSame('Unauthorized', $body['title'] ?? null);
        self::assertSame('/api/v1/ping', $body['instance'] ?? null);
    }

    public function testPingWithTestClaimsReturns200JsonAndNoCookies(): void
    {
        $response = self::request('GET', '/__test/ping-authenticated', [
            'Authorization: Bearer token-valido-teste',
        ]);

        self::assertSame(200, $response['status']);
        self::assertStringContainsString('application/json', $response['headers']['content-type'] ?? '');
        self::assertArrayNotHasKey('set-cookie', $response['headers'], 'GET /api/v1/ping autenticado não pode emitir PHPSESSID.');

        $body = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([
            'status' => 'ok',
            'subject' => 'user:42',
            'kind' => 'user',
            'school' => '28000001',
            'year' => 2026,
        ], $body);

        $invalid = self::request('GET', '/__test/ping-authenticated', [
            'Authorization: Bearer token-invalido',
        ]);
        self::assertSame(401, $invalid['status']);
        self::assertStringContainsString('application/problem+json', $invalid['headers']['content-type'] ?? '');
        self::assertArrayNotHasKey('set-cookie', $invalid['headers']);
    }

    public function testUnknownApiRouteReturns404ProblemJsonWithoutCookies(): void
    {
        $response = self::request('GET', '/api/v1/inexistente', [
            'Origin: http://permitida',
        ]);

        self::assertSame(404, $response['status']);
        self::assertStringContainsString('application/problem+json', $response['headers']['content-type'] ?? '');
        self::assertSame('http://permitida', $response['headers']['access-control-allow-origin'] ?? null);
        self::assertArrayNotHasKey('set-cookie', $response['headers'], 'A API não pode emitir PHPSESSID.');

        $body = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame('about:blank', $body['type'] ?? null);
        self::assertSame('Not Found', $body['title'] ?? null);
        self::assertSame(404, $body['status'] ?? null);
        self::assertSame('Recurso não encontrado.', $body['detail'] ?? null);
        self::assertSame('/api/v1/inexistente', $body['instance'] ?? null);
    }

    public function testWebRoutesViaQueryStringRAndRouteVarAreBlockedWith404(): void
    {
        $paths = [
            '/api.php?r=administrator/index',
            '/api.php?__route=administrator/index',
            '/api.php?__route[]=api/v1/ping',
        ];

        foreach ($paths as $path) {
            $response = self::request('GET', $path);

            self::assertSame(404, $response['status'], 'Rota web não pode ser alcançável em ' . $path);
            self::assertStringContainsString('application/problem+json', $response['headers']['content-type'] ?? '');
            self::assertArrayNotHasKey('set-cookie', $response['headers']);
        }
    }

    public function testOptionsPreflightReturns204WithCorsOnlyForAllowedOrigins(): void
    {
        $allowed = self::request('OPTIONS', '/api/v1/x', [
            'Origin: http://permitida',
            'Access-Control-Request-Method: POST',
        ]);

        self::assertSame(204, $allowed['status']);
        self::assertSame('', $allowed['body']);
        self::assertSame('http://permitida', $allowed['headers']['access-control-allow-origin'] ?? null);
        self::assertStringContainsString('POST', $allowed['headers']['access-control-allow-methods'] ?? '');
        self::assertStringContainsString('Authorization', $allowed['headers']['access-control-allow-headers'] ?? '');
        self::assertArrayNotHasKey('set-cookie', $allowed['headers']);

        $blocked = self::request('OPTIONS', '/api/v1/x', [
            'Origin: http://nao-permitida',
            'Access-Control-Request-Method: POST',
        ]);

        self::assertSame(204, $blocked['status']);
        self::assertSame('', $blocked['body']);
        self::assertArrayNotHasKey('access-control-allow-origin', $blocked['headers']);
        self::assertArrayNotHasKey('set-cookie', $blocked['headers']);
    }

    public function testUnhandledThrowableReturns500ProblemJsonWithoutStackTraceEvenWhenExceptionHandlerIsDisabled(): void
    {
        $response = self::request('GET', '/__test/unhandled-500');

        self::assertSame(500, $response['status']);
        self::assertStringContainsString('application/problem+json', $response['headers']['content-type'] ?? '');
        self::assertArrayNotHasKey('set-cookie', $response['headers']);
        self::assertStringNotContainsString('SQLSTATE', $response['body']);
        self::assertStringNotContainsString('secret.php', $response['body']);
        self::assertStringNotContainsString('Stack trace', $response['body']);

        $body = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame(500, $body['status'] ?? null);
        self::assertSame('Internal Server Error', $body['title'] ?? null);
        self::assertSame('Erro interno do servidor.', $body['detail'] ?? null);
    }

    public function testReportablePhpErrorReturns500ProblemJsonWithoutHtmlOrMessageLeak(): void
    {
        $response = self::request('GET', '/__test/php-error');

        self::assertSame(500, $response['status']);
        self::assertStringContainsString('application/problem+json', $response['headers']['content-type'] ?? '');
        self::assertArrayNotHasKey('set-cookie', $response['headers']);
        self::assertStringNotContainsString('<html', strtolower($response['body']));
        self::assertStringNotContainsString('Segredo PHP warning', $response['body']);
        self::assertStringNotContainsString('internal.php', $response['body']);

        $body = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame(500, $body['status'] ?? null);
        self::assertSame('Internal Server Error', $body['title'] ?? null);
        self::assertSame('Erro interno do servidor.', $body['detail'] ?? null);
    }

    public function testNginxConfigForwardsApiAndAuthorizationWithoutExposingOtherPhpFiles(): void
    {
        $nginx = file_get_contents(dirname(__DIR__, 3) . '/docker/nginx/default.conf');
        self::assertIsString($nginx);

        self::assertStringContainsString('location ^~ /api/', $nginx);
        self::assertStringContainsString('location = /api.php', $nginx);
        self::assertStringContainsString('fastcgi_param SCRIPT_FILENAME $document_root/api.php;', $nginx);
        self::assertStringContainsString('fastcgi_param SCRIPT_NAME /api.php;', $nginx);
        self::assertStringContainsString('fastcgi_param HTTP_AUTHORIZATION $http_authorization;', $nginx);
        self::assertStringContainsString('location ~* \\.(php|phtml|phps|inc)$', $nginx);
    }

    /**
     * @param list<string> $extraHeaders
     *
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private static function request(string $method, string $path, array $extraHeaders = []): array
    {
        $headers = array_merge(['Host: localhost', 'Connection: close'], $extraHeaders);

        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers) . "\r\n",
                'ignore_errors' => true,
                'timeout' => 5,
            ],
        ]);

        $stream = fopen(self::$baseUrl . $path, 'rb', false, $context);
        if (!is_resource($stream)) {
            throw new RuntimeException('Falha ao abrir requisição HTTP para ' . $path);
        }

        $body = (string) stream_get_contents($stream);
        /** @var array<string, mixed> $meta */
        $meta = stream_get_meta_data($stream);
        fclose($stream);

        $rawHeaders = is_array($meta['wrapper_data'] ?? null) ? $meta['wrapper_data'] : [];
        $status = 0;
        $parsedHeaders = [];

        foreach ($rawHeaders as $line) {
            if (!is_string($line)) {
                continue;
            }
            if (str_starts_with($line, 'HTTP/') && preg_match('/^HTTP\/\S+\s+(\d{3})/', $line, $match) === 1) {
                $status = (int) $match[1];
                continue;
            }
            $colonPos = strpos($line, ':');
            if ($colonPos !== false) {
                $name = strtolower(trim(substr($line, 0, $colonPos)));
                $value = trim(substr($line, $colonPos + 1));
                $parsedHeaders[$name] = $value;
            }
        }

        return [
            'status' => $status,
            'headers' => $parsedHeaders,
            'body' => $body,
        ];
    }

    private static function envOrDefault(string $name, string $default): string
    {
        $value = getenv($name);

        return is_string($value) && $value !== '' ? $value : $default;
    }

    private static function pickFreePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if (!is_resource($socket)) {
            throw new RuntimeException('Não foi possível alocar porta TCP livre.');
        }

        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        $parts = explode(':', $name);

        return (int) $parts[1];
    }

    private static function waitForServer(int $port): void
    {
        $deadline = microtime(true) + 5.0;
        while (microtime(true) < $deadline) {
            $conn = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
            if (is_resource($conn)) {
                fclose($conn);

                return;
            }
            usleep(50_000);
        }

        throw new RuntimeException('Servidor embutido do PHP não respondeu na porta ' . $port . ' em 5s.');
    }
}
