<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Foods\GoldenMaster;

use PDO;
use RuntimeException;
use Throwable;

use function array_merge;
use function array_pad;
use function bin2hex;
use function explode;
use function fclose;
use function file_get_contents;
use function getenv;
use function http_build_query;
use function in_array;
use function is_dir;
use function is_resource;
use function json_decode;
use function microtime;
use function mkdir;
use function preg_match;
use function proc_close;
use function proc_get_status;
use function proc_open;
use function proc_terminate;
use function random_bytes;
use function rtrim;
use function sprintf;
use function str_contains;
use function str_ends_with;
use function stream_context_create;
use function stream_socket_client;
use function stream_socket_get_name;
use function stream_socket_server;
use function strlen;
use function strrpos;
use function strtolower;
use function substr;
use function sys_get_temp_dir;
use function tempnam;
use function trim;
use function unlink;
use function usleep;

use const PHP_BINARY;

/**
 * Sobe o `index.php` legado no servidor embutido do PHP (`php -S`) em um processo filho e faz requisicoes HTTP.
 *
 * Necessario porque o FoodrequestController termina cada resposta com `Yii::app()->end()` (`exit`) e usa
 * `Yii::app()->request`/`user`, que nao existem na CConsoleApplication da suite Integration.
 *
 * O processo filho recebe (por variavel de ambiente) o MESMO banco de teste do PHPUnit (TEST_DB_*) e um token de
 * teste gerado em tempo de execucao em `FOODS_API_TOKEN_IN`. Roda com YII_DEBUG=false, como em producao.
 */
final class FoodsHttpServer
{
    /** @var resource|null */
    private $process;

    private ?int $port = null;

    private ?string $logFile = null;

    private function __construct(
        private readonly string $rootDir,
        private readonly string $tenantHost,
        private readonly string $validToken,
    ) {
    }

    /**
     * @return array{host: string, port: string, name: string, user: string, password: string}
     */
    public static function databaseConfig(): array
    {
        $password = getenv('TEST_DB_PASSWORD');

        return [
            'host' => getenv('TEST_DB_HOST') ?: 'mysql-test',
            'port' => getenv('TEST_DB_PORT') ?: '3306',
            'name' => getenv('TEST_DB_NAME') ?: 'test.tag.ong.br',
            'user' => getenv('TEST_DB_USER') ?: 'root',
            'password' => $password === false ? 'root' : $password,
        ];
    }

    public static function connectPdo(): PDO
    {
        $config = self::databaseConfig();

        return new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $config['host'], $config['port'], $config['name']),
            $config['user'],
            $config['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
    }

    /**
     * Token de teste aleatorio por execucao. Nunca entra em snapshot nem em fixture.
     */
    public static function generateToken(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function start(string $rootDir, string $validToken): self
    {
        $config = self::databaseConfig();

        // instance.php usa o 1o rotulo do Host como tenant e abre o banco "<tenant>.tag.ong.br".
        $suffix = '.tag.ong.br';
        if (!str_ends_with($config['name'], $suffix) || str_contains(substr($config['name'], 0, -strlen($suffix)), '.')) {
            throw new RuntimeException(sprintf(
                'TEST_DB_NAME "%s" precisa ter a forma "<tenant>%s" para o instance.php escolher o banco pelo Host.',
                $config['name'],
                $suffix
            ));
        }
        $tenant = substr($config['name'], 0, -strlen($suffix));

        self::ensureWritableDirectories($rootDir);

        $server = new self($rootDir, $tenant . '.localhost', $validToken);
        try {
            $server->boot($config);
        } catch (Throwable $e) {
            // Se a subida falhar (timeout, porta), nao deixa o php -S nem o arquivo de log orfaos.
            $server->stop();

            throw $e;
        }

        return $server;
    }

    /**
     * O app web exige `assets/` e `app/runtime/` gravaveis (CAssetManager e runtimePath). Nenhum dos dois vem no
     * checkout limpo do CI (`assets/` nao e versionado): sem eles toda requisicao vira 500, e a pagina de erro, que
     * depende do manifest do Vite, esconde a causa. Criar as pastas aqui deixa o teste independente do ambiente.
     */
    private static function ensureWritableDirectories(string $rootDir): void
    {
        foreach (['assets', 'app/runtime'] as $relative) {
            $path = rtrim($rootDir, '/\\') . '/' . $relative;
            if (!is_dir($path) && !mkdir($path, 0775, true) && !is_dir($path)) {
                throw new RuntimeException(sprintf('Nao foi possivel criar a pasta "%s" que o app web precisa para responder.', $path));
            }
        }
    }

    public function stop(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
        }
        $this->process = null;

        if ($this->logFile !== null) {
            @unlink($this->logFile);
            $this->logFile = null;
        }
    }

    /**
     * POST em uma action do FoodrequestController.
     *
     * @param array<string, string> $fields
     * @param string|null $authorization valor do header Authorization; null omite o header, '' envia vazio
     * @return array{status: int, contentType: string|null, body: string}
     */
    public function post(string $action, array $fields, ?string $authorization): array
    {
        $headers = [
            'Host: ' . $this->tenantHost,
            'Content-Type: application/x-www-form-urlencoded',
            'Connection: close',
        ];
        if ($authorization !== null) {
            $headers[] = 'Authorization: ' . $authorization;
        }

        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => $headers,
            'content' => http_build_query($fields),
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 30,
        ]]);

        $url = sprintf('http://127.0.0.1:%d/?r=foods/foodrequest/%s', (int) $this->port, $action);
        $body = @file_get_contents($url, false, $context);
        /** @var list<string> $responseHeaders */
        $responseHeaders = $http_response_header ?? [];

        if ($body === false || $responseHeaders === []) {
            throw new RuntimeException(sprintf("Sem resposta do servidor embutido em %s.\n%s", $url, $this->logTail()));
        }

        $status = 0;
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $responseHeaders[0], $matches) === 1) {
            $status = (int) $matches[1];
        }

        $contentType = null;
        foreach ($responseHeaders as $line) {
            [$name, $value] = array_pad(explode(':', $line, 2), 2, '');
            if (strtolower($name) === 'content-type') {
                $contentType = trim($value);
            }
        }

        return ['status' => $status, 'contentType' => $contentType, 'body' => $body];
    }

    /**
     * Decodifica o corpo como JSON; se nao for JSON devolve o texto para o snapshot registrar como esta.
     */
    public static function decodeBody(string $body): mixed
    {
        $decoded = json_decode($body, true);

        return $decoded === null && rtrim($body) !== 'null' ? ['non_json_body' => rtrim($body)] : $decoded;
    }

    /**
     * @param array{host: string, port: string, name: string, user: string, password: string} $config
     */
    private function boot(array $config): void
    {
        $this->logFile = tempnam(sys_get_temp_dir(), 'foods-gm-');
        $this->port = self::freePort();

        $host = $config['host'] . ($config['port'] !== '3306' ? ';port=' . $config['port'] : '');

        // Herda o ambiente do PHPUnit, mas sem segredos ou integracoes externas que o app web possa ler.
        $environment = [];
        foreach (getenv() as $name => $value) {
            if (in_array($name, ['SENTRY_DSN', 'FOODS_API_TOKEN_IN', 'FOODS_API_TOKEN_OUT', 'YII_DEBUG'], true)) {
                continue;
            }
            $environment[$name] = (string) $value;
        }
        $environment = array_merge($environment, [
            'HOST_DB_TAG' => $host,
            'USER_DB_TAG' => $config['user'],
            'PWD_DB_TAG' => $config['password'],
            'FOODS_API_TOKEN_IN' => $this->validToken,
            'YII_DEBUG' => 'false',
        ]);

        $this->process = proc_open(
            [
                PHP_BINARY,
                // Sem cobertura nem debugger no processo filho: so o PHPUnit mede cobertura.
                '-d', 'pcov.enabled=0',
                '-d', 'xdebug.mode=off',
                '-S', '127.0.0.1:' . $this->port,
                '-t', $this->rootDir,
                $this->rootDir . '/index.php',
            ],
            [0 => ['pipe', 'r'], 1 => ['file', (string) $this->logFile, 'a'], 2 => ['file', (string) $this->logFile, 'a']],
            $pipes,
            $this->rootDir,
            $environment
        );

        if (!is_resource($this->process)) {
            throw new RuntimeException('Nao foi possivel iniciar o servidor embutido do PHP (proc_open falhou).');
        }
        if (isset($pipes[0]) && is_resource($pipes[0])) {
            fclose($pipes[0]);
        }

        $this->waitUntilListening();
    }

    private function waitUntilListening(): void
    {
        $deadline = microtime(true) + 15.0;
        while (microtime(true) < $deadline) {
            $status = proc_get_status($this->process);
            if (!$status['running']) {
                throw new RuntimeException("O servidor embutido do PHP encerrou ao iniciar.\n" . $this->logTail());
            }

            $socket = @stream_socket_client('tcp://127.0.0.1:' . $this->port, $errorCode, $errorMessage, 0.2);
            if ($socket !== false) {
                fclose($socket);

                return;
            }
            usleep(50_000);
        }

        throw new RuntimeException("O servidor embutido do PHP nao respondeu em 15s.\n" . $this->logTail());
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
        if ($socket === false) {
            throw new RuntimeException('Nao foi possivel reservar uma porta local: ' . $errorMessage);
        }
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, (int) strrpos($name, ':') + 1);
    }

    private function logTail(): string
    {
        if ($this->logFile === null) {
            return '';
        }
        $log = (string) @file_get_contents($this->logFile);

        return 'Log do servidor: ' . substr($log, -1500);
    }
}
