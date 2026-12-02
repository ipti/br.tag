<?php

declare(strict_types=1);

namespace Tag\Api\Controllers\v1;

use Tag\Api\Controllers\ApiController;
use Tag\Shared\Auth\ApiClient\Infrastructure\Yii\YiiApiClientRepository;
use Tag\Shared\Auth\Infrastructure\Yii\YiiTLogAuthAuditLogger;
use Tag\Shared\Auth\IssueClientCredentialsTokenInput;
use Tag\Shared\Auth\IssueClientCredentialsTokenService;
use Tag\Shared\Auth\Jwt\JwtIssuer;
use Tag\Shared\Auth\Jwt\KeyRing;
use Tag\Shared\Auth\OAuthErrorException;
use Tag\Shared\Auth\RateLimit\AuthRateLimiter;
use Tag\Shared\Auth\RateLimit\ClientIpResolver;
use Tag\Shared\Auth\RateLimit\Infrastructure\Yii\YiiAuthAttemptRepository;
use Tag\Shared\Auth\SystemUtcClock;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Http\ApiResponse;
use Tag\Shared\Http\ProblemDetails;
use Yii;

use function base64_encode;
use function constant;
use function defined;
use function explode;
use function getenv;
use function is_string;
use function parse_str;
use function strtolower;
use function trim;

/**
 * Endpoint OAuth 2.0 M2M (`POST /api/v1/oauth/token`, `grant_type=client_credentials`).
 *
 * Exceção documentada no OpenAPI (`v1.yaml`): erros de emissão seguem o formato RFC 6749 seção 5.2
 * (`{"error","error_description"}`), com `Cache-Control: no-store` e `Pragma: no-cache`.
 */
final class OauthController extends ApiController
{
    protected bool $requireAuth = false;

    public function actionToken(): ApiResponse
    {
        try {
            $form = $this->readFormBody();

            $clock = new SystemUtcClock();
            $keyRing = KeyRing::fromEnv(getenv('JWT_KEYS'), getenv('JWT_ACTIVE_KID'));
            $service = new IssueClientCredentialsTokenService(
                clients: new YiiApiClientRepository(),
                rateLimiter: new AuthRateLimiter(new YiiAuthAttemptRepository(), $clock),
                jwtIssuer: new JwtIssuer($keyRing, $clock),
                auditLogger: new YiiTLogAuthAuditLogger(),
            );

            $ipResolver = ClientIpResolver::fromEnv(getenv('API_TRUSTED_PROXIES'));
            $clientIp = $ipResolver->resolve(
                is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : null,
                is_string($_SERVER['HTTP_X_FORWARDED_FOR'] ?? null) ? $_SERVER['HTTP_X_FORWARDED_FOR'] : null,
            );

            $input = new IssueClientCredentialsTokenInput(
                authorizationHeader: $this->readAuthorizationHeader(),
                grantType: $form['grant_type'],
                scope: $form['scope'],
                clientIp: $clientIp,
                issuerHost: is_string($_SERVER['HTTP_HOST'] ?? null) ? trim($_SERVER['HTTP_HOST']) : '',
                tenant: $this->resolveTenant(),
            );

            $actor = new UserContext(
                userId: 0,
                isMachine: true,
                school: null,
                year: null,
                roles: [],
                scopes: [],
            );

            $result = $service->handle($input, $actor);
        } catch (OAuthErrorException $exception) {
            return $this->renderJson($exception->toPayload(), $exception->statusCode, $exception->headers);
        }

        return $this->renderJson($result->toArray(), 200, OAuthErrorException::NO_STORE_HEADERS);
    }

    public function actionMethodNotAllowed(): ApiResponse
    {
        return $this->renderProblem(
            ProblemDetails::fromStatus(
                status: 405,
                detail: 'Método não permitido. Use POST para emitir tokens OAuth.',
                instance: '/api/v1/oauth/token',
            ),
            ['Allow' => 'POST'],
        );
    }

    /**
     * @return array{grant_type: ?string, scope: ?string}
     */
    private function readFormBody(): array
    {
        if (!$this->hasFormUrlEncodedContentType()) {
            throw OAuthErrorException::invalidRequest('Content-Type deve ser application/x-www-form-urlencoded.');
        }

        $request = Yii::app()->getRequest();
        $grantType = $request->getPost('grant_type');
        $scope = $request->getPost('scope');

        if ($grantType === null && $scope === null) {
            $raw = $request->getRawBody();
            if ($raw !== '') {
                $parsed = [];
                parse_str($raw, $parsed);
                $grantType = $parsed['grant_type'] ?? null;
                $scope = $parsed['scope'] ?? null;
            }
        }

        return [
            'grant_type' => is_string($grantType) ? $grantType : null,
            'scope' => is_string($scope) ? $scope : null,
        ];
    }

    private function hasFormUrlEncodedContentType(): bool
    {
        $rawHeader = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? null;
        if (!is_string($rawHeader) || trim($rawHeader) === '') {
            return false;
        }

        $mediaType = strtolower(trim(explode(';', $rawHeader, 2)[0]));

        return $mediaType === 'application/x-www-form-urlencoded';
    }

    private function readAuthorizationHeader(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
        if (is_string($header) && trim($header) !== '') {
            return trim($header);
        }

        $user = $_SERVER['PHP_AUTH_USER'] ?? null;
        if (is_string($user)) {
            $pass = is_string($_SERVER['PHP_AUTH_PW'] ?? null) ? $_SERVER['PHP_AUTH_PW'] : '';

            return 'Basic ' . base64_encode($user . ':' . $pass);
        }

        return null;
    }

    private function resolveTenant(): string
    {
        if (defined('INSTANCE')) {
            /** @var mixed $instance */
            $instance = constant('INSTANCE');
            if (is_string($instance)) {
                return trim($instance);
            }
        }

        return '';
    }
}
