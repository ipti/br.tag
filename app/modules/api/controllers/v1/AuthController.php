<?php

declare(strict_types=1);

namespace Tag\Api\Controllers\v1;

use CAction;
use Tag\Api\Controllers\ApiController;
use Tag\Shared\Auth\Claims;
use Tag\Shared\Auth\Domain\UserScopes;
use Tag\Shared\Auth\Infrastructure\Yii\UserAuthServiceFactory;
use Tag\Shared\Auth\LoginInfo;
use Tag\Shared\Auth\RateLimit\ClientIpResolver;
use Tag\Shared\Auth\RateLimitExceededException;
use Tag\Shared\Auth\UserAuth\LoginWithPasswordInput;
use Tag\Shared\Auth\UserAuth\LogoutSessionInput;
use Tag\Shared\Auth\UserAuth\RefreshUserTokenInput;
use Tag\Shared\Auth\UserAuth\SwitchUserContextInput;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Http\ApiResponse;
use Tag\Shared\Http\ProblemDetails;
use Tag\Shared\Infrastructure\Yii\ApiWebApplication;
use Yii;

use function constant;
use function defined;
use function getenv;
use function in_array;
use function is_string;
use function trim;

/**
 * Endpoints de autenticação de pessoa da API v1 (`/api/v1/auth/{login,refresh,logout,context}`).
 *
 * Controller magro: lê o JSON, monta o `Input` e delega aos casos de uso de `app/src/Shared/Auth/UserAuth/`.
 * `login` e `refresh` são públicos (credenciais no corpo); `logout` e `context` exigem Bearer de pessoa com o
 * escopo `app:user`. Respostas que carregam tokens saem com `Cache-Control: no-store`.
 */
final class AuthController extends ApiController
{
    private const array NO_STORE_HEADERS = [
        'Cache-Control' => 'no-store',
        'Pragma' => 'no-cache',
    ];

    private const array AUTHENTICATED_ACTIONS = ['logout', 'context'];

    private ?ApiResponse $localResponse = null;

    public function pendingApiResponse(): ?ApiResponse
    {
        return $this->localResponse ?? parent::pendingApiResponse();
    }

    /**
     * @param CAction $action
     */
    protected function beforeAction($action): bool
    {
        $this->localResponse = null;
        $this->requireAuth = in_array($action->getId(), self::AUTHENTICATED_ACTIONS, true);

        return parent::beforeAction($action);
    }

    public function actionLogin(): ApiResponse
    {
        $body = $this->readJson();
        $services = new UserAuthServiceFactory();
        $input = LoginWithPasswordInput::fromPayload(
            $body,
            $this->clientIp(),
            $this->issuerHost(),
            $this->tenant(),
            $services->clock()->now(),
        );

        try {
            $result = $services->login()->handle($input, new UserContext(0, false, null, null, [], []));
        } catch (RateLimitExceededException $exception) {
            return $this->rateLimited($exception);
        }

        return $this->renderJson($result->toArray(), 200, self::NO_STORE_HEADERS);
    }

    public function actionRefresh(): ApiResponse
    {
        $body = $this->readJson();
        $input = RefreshUserTokenInput::fromPayload($body, $this->clientIp(), $this->issuerHost(), $this->tenant());

        try {
            $result = (new UserAuthServiceFactory())->refresh()->handle($input, new UserContext(0, false, null, null, [], []));
        } catch (RateLimitExceededException $exception) {
            return $this->rateLimited($exception);
        }

        return $this->renderJson($result->toArray(), 200, self::NO_STORE_HEADERS);
    }

    public function actionLogout(): ApiResponse
    {
        $this->requireScope(UserScopes::APP_USER);
        $claims = $this->userClaims();

        (new UserAuthServiceFactory())->logout()->handle(new LogoutSessionInput($claims->sessionId), $this->actor($claims));

        return $this->renderNoContent(self::NO_STORE_HEADERS);
    }

    public function actionContext(): ApiResponse
    {
        $this->requireScope(UserScopes::APP_USER);
        $claims = $this->userClaims();

        $body = $this->readJson();
        $services = new UserAuthServiceFactory();
        $input = SwitchUserContextInput::fromPayload(
            $body,
            $claims->sessionId,
            $this->issuerHost(),
            $this->tenant(),
            $services->clock()->now(),
        );

        $result = $services->switchContext()->handle($input, $this->actor($claims));

        return $this->renderJson($result->toArray(), 200, self::NO_STORE_HEADERS);
    }

    public function actionMethodNotAllowed(string $action = 'login'): ApiResponse
    {
        return $this->renderProblem(
            ProblemDetails::fromStatus(
                status: 405,
                detail: 'Método não permitido. Use POST.',
                instance: '/api/v1/auth/' . $action,
            ),
            ['Allow' => 'POST'],
        );
    }

    private function rateLimited(RateLimitExceededException $exception): ApiResponse
    {
        return $this->renderProblem(
            ProblemDetails::fromStatus(status: 429, detail: $exception->getMessage()),
            self::NO_STORE_HEADERS + ['Retry-After' => (string) $exception->retryAfterSeconds],
        );
    }

    /**
     * @throws AccessDeniedException 403 quando o token não é de pessoa
     */
    private function userClaims(): Claims
    {
        $claims = $this->apiUser()->claims();
        if (!$claims instanceof Claims) {
            throw new AccessDeniedException('Autenticação obrigatória.', 401);
        }

        if ($claims->isMachine()) {
            throw new AccessDeniedException('Endpoint exclusivo para sessões de usuários.', 403);
        }

        return $claims;
    }

    private function actor(Claims $claims): UserContext
    {
        $login = $this->apiUser()->getState('loginInfos');

        return new UserContext(
            userId: $login instanceof LoginInfo ? $login->id : 0,
            isMachine: false,
            school: $claims->school,
            year: $claims->year,
            roles: [],
            scopes: $claims->scopes,
        );
    }

    /**
     * @param array<string, string> $headers
     */
    private function renderNoContent(array $headers = []): ApiResponse
    {
        $response = ApiResponse::noContent($headers);
        $this->localResponse = $response;

        $app = Yii::app();
        if ($app instanceof ApiWebApplication) {
            $app->setApiResponse($response);
        }

        return $response;
    }

    private function clientIp(): string
    {
        $resolver = ClientIpResolver::fromEnv(getenv('API_TRUSTED_PROXIES'));

        return $resolver->resolve(
            is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : null,
            is_string($_SERVER['HTTP_X_FORWARDED_FOR'] ?? null) ? $_SERVER['HTTP_X_FORWARDED_FOR'] : null,
        );
    }

    private function issuerHost(): string
    {
        return is_string($_SERVER['HTTP_HOST'] ?? null) ? trim($_SERVER['HTTP_HOST']) : '';
    }

    private function tenant(): string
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
