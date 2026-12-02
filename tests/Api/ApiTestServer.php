<?php

declare(strict_types=1);

namespace Tag\Tests\Api;

use RuntimeException;
use Tag\Shared\Auth\Jwt\KeyRing;

use function bin2hex;
use function dirname;
use function explode;
use function fclose;
use function fsockopen;
use function getenv;
use function is_resource;
use function is_string;
use function json_encode;
use function microtime;
use function proc_close;
use function proc_open;
use function proc_terminate;
use function random_bytes;
use function stream_socket_get_name;
use function stream_socket_server;
use function strtoupper;
use function usleep;

use const JSON_THROW_ON_ERROR;
use const PHP_BINARY;

/**
 * Gerencia o servidor embutido do PHP (`php -S`) iniciado pelo `tests/Api/bootstrap.php`
 * para a suíte de testes de contrato da API (`composer test:api`).
 */
final class ApiTestServer
{
    /** @var resource|null */
    private static $process = null;

    private static string $baseUrl = '';

    private static string $issuerHost = '';

    private static string $tenant = '';

    private static ?KeyRing $keyRing = null;

    public static function start(): void
    {
        if (is_resource(self::$process)) {
            return;
        }

        $port = self::pickFreePort();
        self::$baseUrl = 'http://127.0.0.1:' . $port;

        $dbHost = self::envOrDefault('TEST_DB_HOST', 'mysql-test');
        $dbName = self::envOrDefault('TEST_DB_NAME', 'test.tag.ong.br');
        $dbUser = self::envOrDefault('TEST_DB_USER', 'root');
        $dbPass = self::envOrDefault('TEST_DB_PASSWORD', 'root');

        self::$issuerHost = $dbName === 'demo.tag.ong.br' ? 'localhost' : $dbName;
        $hostParts = explode('.', self::$issuerHost);
        self::$tenant = strtoupper($hostParts[0]);

        $ephemeralKey = bin2hex(random_bytes(32));
        $activeKid = 'api-test-k1';
        self::$keyRing = new KeyRing([$activeKid => $ephemeralKey], $activeKid);

        $root = dirname(__DIR__, 2);
        $router = __DIR__ . '/router.php';

        /** @var array<string, string> $env */
        $env = [];
        foreach ($_ENV as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $env[$key] = $value;
            }
        }
        $env['HOST_DB_TAG'] = $dbHost;
        $env['USER_DB_TAG'] = $dbUser;
        $env['PWD_DB_TAG'] = $dbPass;
        $env['TEST_API_HOST'] = self::$issuerHost;
        $env['JWT_KEYS'] = json_encode([$activeKid => $ephemeralKey], JSON_THROW_ON_ERROR);
        $env['JWT_ACTIVE_KID'] = $activeKid;
        $env['API_CORS_ORIGINS'] = 'https://app.tag.ong.br';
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
            throw new RuntimeException('Não foi possível iniciar o servidor embutido da suíte tests/Api.');
        }

        foreach ($pipes as $pipe) {
            fclose($pipe);
        }

        self::$process = $process;
        self::waitForServer($port);
    }

    public static function stop(): void
    {
        if (is_resource(self::$process)) {
            proc_terminate(self::$process);
            proc_close(self::$process);
            self::$process = null;
        }
    }

    public static function baseUrl(): string
    {
        return self::$baseUrl;
    }

    public static function issuerHost(): string
    {
        return self::$issuerHost;
    }

    public static function tenant(): string
    {
        return self::$tenant;
    }

    public static function keyRing(): KeyRing
    {
        if (self::$keyRing === null) {
            throw new RuntimeException('ApiTestServer ainda não foi iniciado pelo bootstrap.');
        }

        return self::$keyRing;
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
            throw new RuntimeException('Não foi possível alocar porta TCP livre para o servidor da API.');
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

        throw new RuntimeException('Servidor embutido de tests/Api não respondeu na porta ' . $port . ' em 5s.');
    }
}
