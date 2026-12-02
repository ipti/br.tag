<?php

use Tag\Shared\Auth\ApiClient\ApiClientManager;
use Tag\Shared\Auth\ApiClient\Infrastructure\Yii\YiiApiClientRepository;
use Tag\Shared\Auth\SystemUtcClock;
use Tag\Shared\Infrastructure\Yii\YiiTransactionManager;

/**
 * Comando de console para gestão de clientes M2M da API (`api_client` + usuário de serviço) por tenant.
 *
 * Uso:
 *   php app/yiic apiclient create --name=<nome> --scopes=<s1,s2> [--allowed-schools=<inep1,inep2>] --tenant=<subdominio>
 *   php app/yiic apiclient list --tenant=<subdominio>
 *   php app/yiic apiclient revoke --client-id=<uuid> --tenant=<subdominio>
 */
class ApiClientCommand extends CConsoleCommand
{
    private string $host = '';

    private string $username = '';

    private string $password = '';

    public function init(): void
    {
        parent::init();

        // Lê direto das variáveis de ambiente (mesmas do console.php) para não abrir `demo.tag.ong.br` via Yii::app()->db
        // em servidores onde esse banco não existe (ex.: produção só com tenants municipais ou mysql-test).
        $this->host = (string) getenv('HOST_DB_TAG');
        $this->username = (string) getenv('USER_DB_TAG');
        $this->password = (string) getenv('PWD_DB_TAG');
    }

    public function actionIndex(): int
    {
        echo $this->getHelp();
        return 0;
    }

    /**
     * Cria um cliente M2M e seu usuário de serviço no tenant informado.
     *
     * @param mixed $name           Nome descritivo do cliente
     * @param mixed $scopes         Lista CSV de scopes permitidos
     * @param mixed $tenant         Subdomínio do tenant (<tenant>.tag.ong.br)
     * @param mixed $allowedSchools Lista CSV opcional de códigos INEP de escolas (nulo = todas)
     */
    public function actionCreate($name, $scopes, $tenant, $allowedSchools = null): int
    {
        try {
            $cleanName = $this->requireStringOption($name, '--name');
            $rawScopes = $this->requireStringOption($scopes, '--scopes');
            $scopeList = $this->splitCsv($rawScopes);

            $schoolList = null;
            if ($allowedSchools !== null) {
                if (!is_string($allowedSchools) || trim($allowedSchools) === '') {
                    throw new InvalidArgumentException(
                        'A opção --allowed-schools exige ao menos um código de escola (ex.: --allowed-schools=28000001). Omita a opção para permitir todas as escolas.'
                    );
                }
                $schoolList = $this->splitCsv($allowedSchools);
            }
        } catch (InvalidArgumentException $exception) {
            echo 'Erro: ' . $exception->getMessage() . "\n";
            return 1;
        }

        return $this->withTenantManager($tenant, function (ApiClientManager $manager, string $cleanTenant) use ($cleanName, $scopeList, $schoolList): int {
            $created = $manager->create($cleanName, $scopeList, $schoolList);
            $client = $created->client;

            echo "Cliente M2M criado no tenant '{$cleanTenant}' ({$cleanTenant}.tag.ong.br):\n";
            echo '  client_id:       ' . $client->clientId . "\n";
            echo '  client_secret:   ' . $created->rawSecret . "\n";
            echo '  name:            ' . $client->name . "\n";
            echo '  scopes:          ' . implode(', ', $client->scopes) . "\n";
            echo '  allowed_schools: ' . ($client->allowedSchools !== null ? implode(', ', $client->allowedSchools) : '(todas)') . "\n";
            echo '  service_user:    ' . $client->serviceUsername . ' (id=' . $client->serviceUserId . ")\n";
            echo "\nATENCAO: guarde o client_secret agora. Ele nao sera exibido novamente.\n";

            return 0;
        });
    }

    /**
     * Lista todos os clientes M2M cadastrados no tenant informado (nunca exibe segredos).
     *
     * @param mixed $tenant Subdomínio do tenant (<tenant>.tag.ong.br)
     */
    public function actionList($tenant): int
    {
        return $this->withTenantManager($tenant, function (ApiClientManager $manager, string $cleanTenant): int {
            $clients = $manager->list();
            if ($clients === []) {
                echo "Nenhum cliente M2M cadastrado no tenant '{$cleanTenant}'.\n";
                return 0;
            }

            echo "Clientes M2M no tenant '{$cleanTenant}' ({$cleanTenant}.tag.ong.br):\n";
            foreach ($clients as $client) {
                $status = $client->active ? 'ativo' : 'revogado';
                $schools = $client->allowedSchools !== null ? implode(',', $client->allowedSchools) : '*';
                echo sprintf(
                    "  [%s] %s | %s | scopes=%s | schools=%s | user=%s(%d)\n",
                    $status,
                    $client->clientId,
                    $client->name,
                    implode(',', $client->scopes),
                    $schools,
                    $client->serviceUsername,
                    $client->serviceUserId
                );
            }

            return 0;
        });
    }

    /**
     * Revoga um cliente M2M e desativa seu usuário de serviço.
     *
     * @param mixed $clientId UUID do cliente M2M
     * @param mixed $tenant   Subdomínio do tenant (<tenant>.tag.ong.br)
     */
    public function actionRevoke($clientId, $tenant): int
    {
        try {
            $cleanClientId = $this->requireStringOption($clientId, '--client-id');
        } catch (InvalidArgumentException $exception) {
            echo 'Erro: ' . $exception->getMessage() . "\n";
            return 1;
        }

        return $this->withTenantManager($tenant, function (ApiClientManager $manager, string $cleanTenant) use ($cleanClientId): int {
            $revoked = $manager->revoke($cleanClientId);

            echo sprintf(
                "Cliente M2M revogado no tenant '%s': %s (%s) — usuario de servico %s (id=%d) desativado.\n",
                $cleanTenant,
                $revoked->clientId,
                $revoked->name,
                $revoked->serviceUsername,
                $revoked->serviceUserId
            );

            return 0;
        });
    }

    public function getHelp(): string
    {
        return <<<EOD
USAGE
  yiic apiclient create --name=<nome> --scopes=<s1,s2> [--allowed-schools=<inep1,inep2>] --tenant=<subdominio>
  yiic apiclient list --tenant=<subdominio>
  yiic apiclient revoke --client-id=<uuid> --tenant=<subdominio>

DESCRIPTION
  Gerencia clientes M2M da API v1 no banco <tenant>.tag.ong.br.
  O segredo do cliente e exibido uma unica vez no comando create; no banco fica apenas o password_hash.

EOD;
    }

    /**
     * Converte opções em kebab-case (`--allowed-schools`, `--client-id`) para o camelCase esperado pelo
     * dispatcher nativo do `CConsoleCommand::run()` (que só casa `/^--(\w+)/`).
     *
     * @param array<int, mixed> $args
     * @return array{0: string, 1: array<string, mixed>, 2: array<int, mixed>}
     */
    protected function resolveRequest($args)
    {
        $aliases = [
            '--allowed-schools' => '--allowedSchools',
            '--client-id' => '--clientId',
        ];

        $normalized = [];
        foreach ($args as $arg) {
            if (!is_string($arg)) {
                $normalized[] = $arg;
                continue;
            }

            foreach ($aliases as $kebab => $camel) {
                if ($arg === $kebab || strpos($arg, $kebab . '=') === 0) {
                    $arg = $camel . substr($arg, strlen($kebab));
                    break;
                }
            }
            $normalized[] = $arg;
        }

        return parent::resolveRequest($normalized);
    }

    /**
     * @param mixed                                  $tenant
     * @param callable(ApiClientManager, string): int $callback
     */
    private function withTenantManager($tenant, callable $callback): int
    {
        $connection = null;
        try {
            $cleanTenant = $this->validateTenant($this->requireStringOption($tenant, '--tenant'));
            $connection = $this->openTenantConnection($cleanTenant);
            $manager = new ApiClientManager(
                new YiiApiClientRepository($connection),
                new YiiTransactionManager($connection),
                new SystemUtcClock()
            );

            return $callback($manager, $cleanTenant);
        } catch (Throwable $exception) {
            echo 'Erro: ' . $exception->getMessage() . "\n";
            return 1;
        } finally {
            if ($connection instanceof CDbConnection && $connection->getActive()) {
                $connection->setActive(false);
            }
        }
    }

    /**
     * @param mixed $value
     */
    private function requireStringOption($value, string $flagName): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException("A opção {$flagName} exige um valor (ex.: {$flagName}=valor).");
        }

        return trim($value);
    }

    private function validateTenant(string $tenant): string
    {
        $cleanTenant = strtolower(trim($tenant));
        if ($cleanTenant === '' || preg_match('/^[a-z0-9][a-z0-9_-]*$/', $cleanTenant) !== 1) {
            throw new InvalidArgumentException("Tenant inválido: '{$tenant}'. Use apenas letras, números, hífen ou sublinhado.");
        }

        return $cleanTenant;
    }

    private function openTenantConnection(string $cleanTenant): CDbConnection
    {
        $database = $cleanTenant . '.tag.ong.br';

        $serverConnection = new CDbConnection("mysql:host={$this->host};charset=utf8mb4", $this->username, $this->password);
        $serverConnection->charset = 'utf8mb4';
        $serverConnection->emulatePrepare = true;
        $serverConnection->setActive(true);

        try {
            $found = $serverConnection
                ->createCommand('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = :db')
                ->queryScalar([':db' => $database]);
            if (!is_string($found) || strcasecmp($found, $database) !== 0) {
                throw new RuntimeException("Banco de dados do tenant não encontrado: {$database}");
            }
        } finally {
            $serverConnection->setActive(false);
        }

        $connection = new CDbConnection("mysql:host={$this->host};dbname={$database};charset=utf8mb4", $this->username, $this->password);
        $connection->charset = 'utf8mb4';
        $connection->emulatePrepare = true;
        $connection->setActive(true);

        return $connection;
    }

    /**
     * @return list<string>
     */
    private function splitCsv(string $raw): array
    {
        $result = [];
        foreach (explode(',', $raw) as $part) {
            $trimmed = trim($part);
            if ($trimmed !== '') {
                $result[] = $trimmed;
            }
        }

        return $result;
    }
}
