<?php

declare(strict_types=1);

namespace Tag\Tests\Api;

use CDbConnection;
use DateTimeImmutable;
use DateTimeZone;
use GuzzleHttp\Client;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Lcobucci\JWT\Token\Parser;
use Lcobucci\JWT\Token\Plain;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\ResponseValidator;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Tag\Shared\Auth\ApiClient\ApiClientManager;
use Tag\Shared\Auth\ApiClient\CreatedApiClient;
use Tag\Shared\Auth\ApiClient\Infrastructure\Yii\YiiApiClientRepository;
use Tag\Shared\Auth\Claims;
use Tag\Shared\Auth\Infrastructure\Yii\YiiPrincipalResolver;
use Tag\Shared\Auth\Jwt\JwtVerifier;
use Tag\Shared\Auth\SubjectKind;
use Tag\Shared\Auth\SystemUtcClock;
use Tag\Shared\Infrastructure\Yii\YiiTransactionManager;
use Yii;

use function base64_encode;
use function dirname;
use function file_get_contents;
use function hash;
use function intdiv;
use function is_array;
use function is_string;
use function json_decode;
use function sprintf;
use function time;

use const JSON_THROW_ON_ERROR;

/**
 * Testes de contrato HTTP de `POST /api/v1/oauth/token` e `GET /api/v1/ping` contra `app/modules/api/openapi/v1.yaml`.
 */
final class OauthTokenContractTest extends TestCase
{
    private static ?ResponseValidator $responseValidator = null;

    private static ?Client $http = null;

    private static int $ipSequence = 10;

    /** @var list<int> */
    private array $createdServiceUserIds = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$responseValidator = (new ValidatorBuilder())
            ->fromYamlFile(dirname(__DIR__, 2) . '/app/modules/api/openapi/v1.yaml')
            ->getResponseValidator();

        self::$http = new Client([
            'base_uri' => ApiTestServer::baseUrl(),
            'http_errors' => false,
            'allow_redirects' => false,
            'timeout' => 5.0,
        ]);
    }

    protected function tearDown(): void
    {
        $db = $this->db();
        foreach ($this->createdServiceUserIds as $userId) {
            $db->createCommand()->delete('api_client', 'service_user_fk = :id', [':id' => $userId]);
            $db->createCommand()->delete('users', 'id = :id', [':id' => $userId]);
        }
        $this->createdServiceUserIds = [];
        $db->createCommand()->delete('api_auth_attempt');

        parent::tearDown();
    }

    public function testIssuesValidClientCredentialsTokenAndAuthenticatesPingEndpoint(): void
    {
        $created = $this->createClient('Contrato M2M', ['foods.requests:write', 'ping:read'], ['28000001']);
        $ip = self::nextTestIp();

        $response = $this->sendAndValidate(
            'POST',
            '/api/v1/oauth/token',
            new OperationAddress('/oauth/token', 'post'),
            [
                'headers' => [
                    'Authorization' => self::basicHeader($created->client->clientId, $created->rawSecret),
                    'X-Forwarded-For' => $ip,
                ],
                'form_params' => [
                    'grant_type' => 'client_credentials',
                    'scope' => 'foods.requests:write',
                ],
            ],
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('no-cache', $response->getHeaderLine('Pragma'));
        self::assertSame('', $response->getHeaderLine('Set-Cookie'));

        $payload = self::decodeJson($response);
        self::assertSame('Bearer', $payload['token_type'] ?? null);
        self::assertSame(900, $payload['expires_in'] ?? null);
        self::assertSame('foods.requests:write', $payload['scope'] ?? null);
        self::assertIsString($payload['access_token'] ?? null);

        $rawJwt = $payload['access_token'];
        $verifier = new JwtVerifier(ApiTestServer::keyRing(), new SystemUtcClock());
        $claims = $verifier->verify($rawJwt, ApiTestServer::issuerHost(), ApiTestServer::tenant());

        self::assertSame('client:' . $created->client->clientId, $claims->subject);
        self::assertSame(SubjectKind::Client, $claims->kind);
        self::assertSame(['foods.requests:write'], $claims->scopes);
        self::assertNull($claims->school);
        self::assertNull($claims->year);

        // Confere diretamente o payload JWT: exp - iat == 900 e sem claim `roles`.
        $parsed = (new Parser(new JoseEncoder()))->parse($rawJwt);
        self::assertInstanceOf(Plain::class, $parsed);
        $iat = $parsed->claims()->get('iat');
        $exp = $parsed->claims()->get('exp');
        self::assertInstanceOf(DateTimeImmutable::class, $iat);
        self::assertInstanceOf(DateTimeImmutable::class, $exp);
        self::assertSame(900, $exp->getTimestamp() - $iat->getTimestamp());

        // Confirma postura fail-closed do `YiiPrincipalResolver` (`hardfoot: true` para cliente M2M).
        $resolvedPrincipal = (new YiiPrincipalResolver($this->db()))->resolve(
            new Claims('client:' . $created->client->clientId, SubjectKind::Client, ['foods.requests:write']),
        );
        self::assertNotNull($resolvedPrincipal);
        self::assertTrue($resolvedPrincipal->hardfoot);
        self::assertFalse($parsed->claims()->has('roles'));
        self::assertFalse($parsed->claims()->has('school'));
        self::assertFalse($parsed->claims()->has('year'));

        // `last_used_at` atualizado no banco.
        $lastUsedAt = $this->db()
            ->createCommand('SELECT last_used_at FROM api_client WHERE client_id = :cid')
            ->queryScalar([':cid' => $created->client->clientId]);
        self::assertIsString($lastUsedAt);
        self::assertNotSame('', $lastUsedAt);

        // `GET /api/v1/ping` com o token emitido → 200 (validado contra OpenAPI).
        $pingOk = $this->sendAndValidate(
            'GET',
            '/api/v1/ping',
            new OperationAddress('/ping', 'get'),
            [
                'headers' => [
                    'Authorization' => 'Bearer ' . $rawJwt,
                ],
            ],
        );
        self::assertSame(200, $pingOk->getStatusCode());
        self::assertSame([
            'status' => 'ok',
            'subject' => 'client:' . $created->client->clientId,
            'kind' => 'client',
            'school' => null,
            'year' => null,
        ], self::decodeJson($pingOk));

        // `GET /api/v1/ping` sem token → 401 `application/problem+json` (validado contra OpenAPI).
        $pingNoToken = $this->sendAndValidate(
            'GET',
            '/api/v1/ping',
            new OperationAddress('/ping', 'get'),
        );
        self::assertSame(401, $pingNoToken->getStatusCode());
        self::assertStringContainsString('application/problem+json', $pingNoToken->getHeaderLine('Content-Type'));

        // Omitir `scope` concede todos os escopos cadastrados no cliente.
        $defaultScopes = $this->sendAndValidate(
            'POST',
            '/api/v1/oauth/token',
            new OperationAddress('/oauth/token', 'post'),
            [
                'headers' => [
                    'Authorization' => self::basicHeader($created->client->clientId, $created->rawSecret),
                    'X-Forwarded-For' => $ip,
                ],
                'form_params' => [
                    'grant_type' => 'client_credentials',
                ],
            ],
        );
        self::assertSame(200, $defaultScopes->getStatusCode());
        self::assertSame('foods.requests:write ping:read', self::decodeJson($defaultScopes)['scope'] ?? null);

        // Revogar o cliente faz `GET /api/v1/ping` com o token antigo passar a responder 401.
        $this->clientManager()->revoke($created->client->clientId);
        $pingAfterRevoke = $this->sendAndValidate(
            'GET',
            '/api/v1/ping',
            new OperationAddress('/ping', 'get'),
            [
                'headers' => [
                    'Authorization' => 'Bearer ' . $rawJwt,
                ],
            ],
        );
        self::assertSame(401, $pingAfterRevoke->getStatusCode());
    }

    public function testWrongSecretMissingClientInactiveClientAndMissingAuthReturnIndistinguishable401(): void
    {
        $active = $this->createClient('Ativo', ['foods.requests:write']);
        $inactive = $this->createClient('Inativo', ['foods.requests:write']);
        $this->clientManager()->revoke($inactive->client->clientId);

        $op = new OperationAddress('/oauth/token', 'post');

        $wrongSecret = $this->sendAndValidate('POST', '/api/v1/oauth/token', $op, [
            'headers' => [
                'Authorization' => self::basicHeader($active->client->clientId, 'segredo-errado'),
                'X-Forwarded-For' => self::nextTestIp(),
            ],
            'form_params' => ['grant_type' => 'client_credentials'],
        ]);

        $missingClient = $this->sendAndValidate('POST', '/api/v1/oauth/token', $op, [
            'headers' => [
                'Authorization' => self::basicHeader('00000000-0000-4000-8000-000000000000', 'x'),
                'X-Forwarded-For' => self::nextTestIp(),
            ],
            'form_params' => ['grant_type' => 'client_credentials'],
        ]);

        $inactiveClient = $this->sendAndValidate('POST', '/api/v1/oauth/token', $op, [
            'headers' => [
                'Authorization' => self::basicHeader($inactive->client->clientId, $inactive->rawSecret),
                'X-Forwarded-For' => self::nextTestIp(),
            ],
            'form_params' => ['grant_type' => 'client_credentials'],
        ]);

        $noAuth = $this->sendAndValidate('POST', '/api/v1/oauth/token', $op, [
            'headers' => [
                'X-Forwarded-For' => self::nextTestIp(),
            ],
            'form_params' => ['grant_type' => 'client_credentials'],
        ]);

        foreach ([$wrongSecret, $missingClient, $inactiveClient, $noAuth] as $res) {
            self::assertSame(401, $res->getStatusCode());
            self::assertSame('Basic realm="TAG API"', $res->getHeaderLine('WWW-Authenticate'));
            self::assertSame('no-store', $res->getHeaderLine('Cache-Control'));
            self::assertSame('no-cache', $res->getHeaderLine('Pragma'));
        }

        // Cliente inexistente e segredo errado são 100% indistinguíveis (status, corpo e cabeçalhos).
        self::assertSame((string) $wrongSecret->getBody(), (string) $missingClient->getBody());
        self::assertSame($wrongSecret->getHeaderLine('WWW-Authenticate'), $missingClient->getHeaderLine('WWW-Authenticate'));
        self::assertSame('invalid_client', self::decodeJson($wrongSecret)['error'] ?? null);
    }

    public function testGrantTypeErrorsInvalidScopeAndGet405(): void
    {
        $client = $this->createClient('Validacao OAuth', ['foods.requests:write']);
        $auth = self::basicHeader($client->client->clientId, $client->rawSecret);
        $op = new OperationAddress('/oauth/token', 'post');

        $missingGrant = $this->sendAndValidate('POST', '/api/v1/oauth/token', $op, [
            'headers' => ['Authorization' => $auth, 'X-Forwarded-For' => self::nextTestIp()],
            'form_params' => [],
        ]);
        self::assertSame(400, $missingGrant->getStatusCode());
        self::assertSame('invalid_request', self::decodeJson($missingGrant)['error'] ?? null);

        $unsupportedGrant = $this->sendAndValidate('POST', '/api/v1/oauth/token', $op, [
            'headers' => ['Authorization' => $auth, 'X-Forwarded-For' => self::nextTestIp()],
            'form_params' => ['grant_type' => 'password'],
        ]);
        self::assertSame(400, $unsupportedGrant->getStatusCode());
        self::assertSame('unsupported_grant_type', self::decodeJson($unsupportedGrant)['error'] ?? null);

        $invalidScope = $this->sendAndValidate('POST', '/api/v1/oauth/token', $op, [
            'headers' => ['Authorization' => $auth, 'X-Forwarded-For' => self::nextTestIp()],
            'form_params' => ['grant_type' => 'client_credentials', 'scope' => 'admin:all'],
        ]);
        self::assertSame(400, $invalidScope->getStatusCode());
        self::assertSame('invalid_scope', self::decodeJson($invalidScope)['error'] ?? null);

        // Corpo com Content-Type diferente de application/x-www-form-urlencoded é rejeitado (400 invalid_request).
        $wrongContentType = $this->sendAndValidate('POST', '/api/v1/oauth/token', $op, [
            'headers' => [
                'Authorization' => $auth,
                'Content-Type' => 'text/plain',
                'X-Forwarded-For' => self::nextTestIp(),
            ],
            'body' => 'grant_type=client_credentials',
        ]);
        self::assertSame(400, $wrongContentType->getStatusCode());
        self::assertSame('invalid_request', self::decodeJson($wrongContentType)['error'] ?? null);

        // `GET /api/v1/oauth/token` → 405 Method Not Allowed com Allow: POST e problem+json.
        $getResponse = self::http()->request('GET', '/api/v1/oauth/token');
        self::assertSame(405, $getResponse->getStatusCode());
        self::assertSame('POST', $getResponse->getHeaderLine('Allow'));
        self::assertStringContainsString('application/problem+json', $getResponse->getHeaderLine('Content-Type'));
    }

    public function testEleventhAttemptWithinSameMinuteReturns429WithRetryAfterAndPrunesOldWindows(): void
    {
        $op = new OperationAddress('/oauth/token', 'post');
        $ip = self::nextTestIp();
        $auth = self::basicHeader('rate-limit-client-id', 'segredo-invalido');

        // Insere registro com > 1 dia para provar que a limpeza automática em `api_auth_attempt` realmente roda no MySQL.
        $staleBucket = hash('sha256', 'stale-window-probe');
        $staleTime = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-2 days')->format('Y-m-d H:i:s');
        $this->db()->createCommand()->insert('api_auth_attempt', [
            'bucket' => $staleBucket,
            'window_start' => $staleTime,
            'attempts' => 5,
        ]);

        $windowBefore = intdiv(time(), 60);
        $rateLimitedResponse = null;
        $attemptsInCurrentWindow = 0;

        // Sem `sleep()`: se o relógio virar o minuto no meio da rajada, continua na nova janela até atingir 429.
        for ($i = 1; $i <= 22; $i++) {
            $nowWindow = intdiv(time(), 60);
            if ($nowWindow !== $windowBefore) {
                $windowBefore = $nowWindow;
                $attemptsInCurrentWindow = 0;
            }

            $res = $this->sendAndValidate('POST', '/api/v1/oauth/token', $op, [
                'headers' => [
                    'Authorization' => $auth,
                    'X-Forwarded-For' => $ip,
                ],
                'form_params' => ['grant_type' => 'client_credentials'],
            ]);
            ++$attemptsInCurrentWindow;

            if ($i === 1) {
                $staleLeft = (int) $this->db()
                    ->createCommand('SELECT COUNT(*) FROM api_auth_attempt WHERE bucket = :b')
                    ->queryScalar([':b' => $staleBucket]);
                self::assertSame(0, $staleLeft, 'Registros com mais de 1 dia devem ser removidos automaticamente.');
            }

            if ($res->getStatusCode() === 429) {
                $rateLimitedResponse = $res;
                break;
            }

            self::assertSame(401, $res->getStatusCode(), "Tentativa {$attemptsInCurrentWindow} da janela deveria responder 401.");
            self::assertLessThanOrEqual(10, $attemptsInCurrentWindow, 'A 11ª tentativa dentro da mesma janela de 60 s deveria devolver 429.');
        }

        self::assertNotNull($rateLimitedResponse, 'Deveria receber 429 na 11ª tentativa dentro da mesma janela.');
        self::assertSame(11, $attemptsInCurrentWindow);
        self::assertSame('rate_limit_exceeded', self::decodeJson($rateLimitedResponse)['error'] ?? null);
        self::assertGreaterThanOrEqual(1, (int) $rateLimitedResponse->getHeaderLine('Retry-After'));
        self::assertLessThanOrEqual(60, (int) $rateLimitedResponse->getHeaderLine('Retry-After'));
        self::assertSame('no-store', $rateLimitedResponse->getHeaderLine('Cache-Control'));
    }

    public function testNginxConfigProtectsOauthTokenRouteWithLimitReqAndRealIp(): void
    {
        $nginx = file_get_contents(dirname(__DIR__, 2) . '/docker/nginx/default.conf');
        self::assertIsString($nginx);

        self::assertStringContainsString('limit_req_zone $binary_remote_addr zone=api_oauth_token:10m rate=30r/m;', $nginx);
        self::assertStringContainsString('location ~* ^/api/v1/oauth/token/?$', $nginx);
        self::assertStringContainsString('limit_req zone=api_oauth_token burst=10 nodelay;', $nginx);
        self::assertStringContainsString('limit_req_status 429;', $nginx);
        self::assertStringContainsString('error_page 429 = @api_oauth_rate_limited;', $nginx);
        self::assertStringContainsString('location @api_oauth_rate_limited', $nginx);
        self::assertStringContainsString('add_header Retry-After "60" always;', $nginx);
        self::assertStringContainsString('add_header Cache-Control "no-store" always;', $nginx);
        self::assertStringContainsString('add_header Pragma "no-cache" always;', $nginx);
        self::assertStringContainsString('"error":"rate_limit_exceeded"', $nginx);
        self::assertStringContainsString('set_real_ip_from 10.0.0.0/8;', $nginx);
        self::assertStringContainsString('set_real_ip_from 172.16.0.0/12;', $nginx);
        self::assertStringContainsString('set_real_ip_from 192.168.0.0/16;', $nginx);
        self::assertStringContainsString('real_ip_header X-Forwarded-For;', $nginx);
        self::assertStringContainsString('real_ip_recursive on;', $nginx);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function sendAndValidate(
        string $method,
        string $path,
        OperationAddress $operation,
        array $options = [],
    ): ResponseInterface {
        $response = self::http()->request($method, $path, $options);
        self::assertSame('', $response->getHeaderLine('Set-Cookie'), 'Nenhuma rota da API pode emitir cookie de sessão.');

        self::validator()->validate($operation, $response);
        $response->getBody()->rewind();

        return $response;
    }

    /**
     * @param list<string>      $scopes
     * @param list<string>|null $allowedSchools
     */
    private function createClient(string $name, array $scopes, ?array $allowedSchools = null): CreatedApiClient
    {
        $created = $this->clientManager()->create($name, $scopes, $allowedSchools);
        $this->createdServiceUserIds[] = $created->client->serviceUserId;

        return $created;
    }

    private function clientManager(): ApiClientManager
    {
        return new ApiClientManager(
            new YiiApiClientRepository($this->db()),
            new YiiTransactionManager($this->db()),
            new SystemUtcClock(),
        );
    }

    private function db(): CDbConnection
    {
        return Yii::app()->getDb();
    }

    /**
     * @return array<string, mixed>
     */
    private static function decodeJson(ResponseInterface $response): array
    {
        $decoded = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private static function basicHeader(string $clientId, string $secret): string
    {
        return 'Basic ' . base64_encode($clientId . ':' . $secret);
    }

    private static function nextTestIp(): string
    {
        $octet = self::$ipSequence++;

        return sprintf('203.0.113.%d', $octet);
    }

    private static function http(): Client
    {
        self::assertNotNull(self::$http);

        return self::$http;
    }

    private static function validator(): ResponseValidator
    {
        self::assertNotNull(self::$responseValidator);

        return self::$responseValidator;
    }
}
