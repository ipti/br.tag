<?php

use Tag\Shared\Auth\ApiClient\ApiClientManager;
use Tag\Shared\Auth\ApiClient\Infrastructure\PdoApiClientRepository;
use Tag\Shared\Auth\RefreshToken\Infrastructure\PdoTransactionManager;
use Tag\Shared\Auth\SystemUtcClock;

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

    public function run($args)
    {
        if (!is_array($args) || $args === [] || $args[0] === 'help' || $args[0] === '--help') {
            echo $this->getHelp();
            return 0;
        }

        $subcommand = (string) array_shift($args);
        $options = $this->parseOptions($args);

        $tenant = $options['tenant'] ?? '';
        if ($tenant === '') {
            echo "Erro: informe o tenant com --tenant=<subdominio>.\n";
            return 1;
        }

        try {
            $pdo = $this->openTenantConnection($tenant);
            $manager = new ApiClientManager(
                new PdoApiClientRepository($pdo),
                new PdoTransactionManager($pdo),
                new SystemUtcClock()
            );

            switch ($subcommand) {
                case 'create':
                    return $this->handleCreate($manager, $options, $tenant);
                case 'list':
                    return $this->handleList($manager, $tenant);
                case 'revoke':
                    return $this->handleRevoke($manager, $options, $tenant);
                default:
                    echo "Erro: subcomando desconhecido '{$subcommand}'.\n\n";
                    echo $this->getHelp();
                    return 1;
            }
        } catch (Throwable $exception) {
            echo 'Erro: ' . $exception->getMessage() . "\n";
            return 1;
        }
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
     * @param array<string, string> $options
     */
    private function handleCreate(ApiClientManager $manager, array $options, string $tenant): int
    {
        $name = $options['name'] ?? '';
        $rawScopes = $options['scopes'] ?? '';
        $rawSchools = $options['allowed-schools'] ?? null;

        $scopes = $this->splitCsv($rawScopes);
        $allowedSchools = $rawSchools !== null && trim($rawSchools) !== ''
            ? $this->splitCsv($rawSchools)
            : null;

        $created = $manager->create($name, $scopes, $allowedSchools);
        $client = $created->client;

        echo "Cliente M2M criado no tenant '{$tenant}' ({$tenant}.tag.ong.br):\n";
        echo '  client_id:       ' . $client->clientId . "\n";
        echo '  client_secret:   ' . $created->rawSecret . "\n";
        echo '  name:            ' . $client->name . "\n";
        echo '  scopes:          ' . implode(', ', $client->scopes) . "\n";
        echo '  allowed_schools: ' . ($client->allowedSchools !== null ? implode(', ', $client->allowedSchools) : '(todas)') . "\n";
        echo '  service_user:    ' . $client->serviceUsername . ' (id=' . $client->serviceUserId . ")\n";
        echo "\nATENCAO: guarde o client_secret agora. Ele nao sera exibido novamente.\n";

        return 0;
    }

    private function handleList(ApiClientManager $manager, string $tenant): int
    {
        $clients = $manager->list();
        if ($clients === []) {
            echo "Nenhum cliente M2M cadastrado no tenant '{$tenant}'.\n";
            return 0;
        }

        echo "Clientes M2M no tenant '{$tenant}' ({$tenant}.tag.ong.br):\n";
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
    }

    /**
     * @param array<string, string> $options
     */
    private function handleRevoke(ApiClientManager $manager, array $options, string $tenant): int
    {
        $clientId = $options['client-id'] ?? '';
        $revoked = $manager->revoke($clientId);

        echo sprintf(
            "Cliente M2M revogado no tenant '%s': %s (%s) — usuario de servico %s (id=%d) desativado.\n",
            $tenant,
            $revoked->clientId,
            $revoked->name,
            $revoked->serviceUsername,
            $revoked->serviceUserId
        );

        return 0;
    }

    private function openTenantConnection(string $tenant): PDO
    {
        $cleanTenant = strtolower(trim($tenant));
        if (preg_match('/^[a-z0-9][a-z0-9_-]*$/', $cleanTenant) !== 1) {
            throw new InvalidArgumentException("Tenant inválido: '{$tenant}'. Use apenas letras, números, hífen ou sublinhado.");
        }

        $database = $cleanTenant . '.tag.ong.br';
        $serverPdo = new PDO("mysql:host={$this->host}", $this->username, $this->password);
        $serverPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $stmt = $serverPdo->prepare('SHOW DATABASES LIKE :db');
        $stmt->execute([':db' => $database]);
        if ($stmt->fetchColumn() === false) {
            throw new RuntimeException("Banco de dados do tenant não encontrado: {$database}");
        }

        $pdo = new PDO("mysql:host={$this->host};dbname={$database};charset=utf8mb4", $this->username, $this->password);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        return $pdo;
    }

    /**
     * @param array<int, mixed> $args
     * @return array<string, string>
     */
    private function parseOptions(array $args): array
    {
        $options = [];
        foreach ($args as $arg) {
            if (!is_string($arg) || strpos($arg, '--') !== 0) {
                continue;
            }
            $withoutDashes = substr($arg, 2);
            $eqPos = strpos($withoutDashes, '=');
            if ($eqPos === false) {
                $options[$withoutDashes] = '1';
                continue;
            }
            $key = substr($withoutDashes, 0, $eqPos);
            $value = substr($withoutDashes, $eqPos + 1);
            $options[$key] = $value;
        }

        return $options;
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
