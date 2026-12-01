<?php

declare(strict_types=1);

namespace Tag\Api\Controllers;

use CAction;
use CController;
use CHttpException;
use JsonException;
use LogicException;
use Tag\Api\ApiModule;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Http\ApiResponse;
use Tag\Shared\Http\ApiResponseProvider;
use Tag\Shared\Http\ProblemDetails;
use Tag\Shared\Infrastructure\Yii\ApiWebApplication;
use Tag\Shared\Infrastructure\Yii\ApiWebUser;
use TRole;
use Yii;

use function explode;
use function is_array;
use function is_string;
use function json_decode;
use function strtolower;
use function trim;

use const JSON_THROW_ON_ERROR;

/**
 * Controller base dos endpoints da API (`/api/v1/...`).
 *
 * Contratos:
 * - exige autenticação por padrão (`$requireAuth = true`), populando `ApiWebUser` via `ApiAuthenticator`;
 * - nunca escreve direto na saída nem encerra o processo (`echo`/`exit`/`end`): devolve `ApiResponse` para a `ApiWebApplication` emitir;
 * - lê corpo JSON estritamente via `CHttpRequest::getRawBody()` exigindo `Content-Type: application/json`;
 * - autoriza escopos nas claims (`requireScope`) e papéis em tempo real no `authManager` (`requireRole`).
 */
abstract class ApiController extends CController implements ApiResponseProvider
{
    protected bool $requireAuth = true;

    private ?ApiResponse $pendingResponse = null;

    public function pendingApiResponse(): ?ApiResponse
    {
        return $this->pendingResponse;
    }

    /**
     * @param CAction $action
     */
    protected function beforeAction($action): bool
    {
        $this->pendingResponse = null;

        $user = $this->apiUser();
        if ($this->requireAuth && $user->getIsGuest()) {
            $module = $this->getModule();
            $authenticator = $module instanceof ApiModule ? $module->authenticator() : null;
            if ($authenticator !== null) {
                $principal = $authenticator->authenticate($this->authorizationHeader());
                if ($principal !== null) {
                    $user->authenticateFromClaims(
                        $principal->claims,
                        $principal->login,
                        $principal->usersSchools,
                        $principal->hardfoot,
                    );
                }
            }
        }

        if ($this->requireAuth && $user->getIsGuest()) {
            $user->loginRequired();
        }

        return parent::beforeAction($action);
    }

    /**
     * Lê o corpo JSON da requisição. Corpo vazio devolve `[]`; corpo presente exige `Content-Type: application/json`.
     *
     * @return array<mixed>
     *
     * @throws CHttpException 415 para Content-Type diferente de `application/json` ou 400 para JSON inválido
     */
    protected function readJson(): array
    {
        $rawBody = Yii::app()->getRequest()->getRawBody();
        if (trim($rawBody) === '') {
            return [];
        }

        if (!$this->hasJsonContentType()) {
            throw new CHttpException(415, 'Content-Type deve ser application/json.');
        }

        try {
            $decoded = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new CHttpException(400, 'Corpo JSON inválido.');
        }

        if (!is_array($decoded)) {
            throw new CHttpException(400, 'Corpo JSON deve ser um objeto ou lista.');
        }

        return $decoded;
    }

    /**
     * Exige que o token autenticado carregue o escopo informado.
     *
     * @throws AccessDeniedException 401 se não autenticado, 403 se o escopo faltar
     */
    protected function requireScope(string $scope): void
    {
        $user = $this->apiUser();
        if ($user->getIsGuest()) {
            $user->loginRequired();
        }

        $claims = $user->claims();
        if ($claims === null || !$claims->hasScope($scope)) {
            throw new AccessDeniedException('Escopo insuficiente.', 403);
        }
    }

    /**
     * Exige que o usuário autenticado possua o papel no `authManager` (consultado na hora; papéis não vão no token).
     *
     * @throws AccessDeniedException 401 se não autenticado, 403 se o papel faltar
     */
    protected function requireRole(TRole $role): void
    {
        $user = $this->apiUser();
        if ($user->getIsGuest()) {
            $user->loginRequired();
        }

        if (!$user->checkAccess($role->value, [], false)) {
            throw new AccessDeniedException('Permissão insuficiente.', 403);
        }
    }

    /**
     * Prepara e devolve uma resposta JSON para emissão pela `ApiWebApplication`.
     *
     * @param array<string, string> $headers
     */
    protected function renderJson(mixed $data, int $status = 200, array $headers = []): ApiResponse
    {
        return $this->storeResponse(ApiResponse::json($data, $status, $headers));
    }

    /**
     * Prepara e devolve uma resposta RFC 9457 (`application/problem+json`) para emissão pela `ApiWebApplication`.
     *
     * @param array<string, string> $headers
     */
    protected function renderProblem(ProblemDetails $problem, array $headers = []): ApiResponse
    {
        return $this->storeResponse(ApiResponse::problem($problem, $headers));
    }

    protected function apiUser(): ApiWebUser
    {
        $user = Yii::app()->getUser();
        if (!$user instanceof ApiWebUser) {
            throw new LogicException('O componente "user" da API precisa ser uma instância de ApiWebUser.');
        }

        return $user;
    }

    private function storeResponse(ApiResponse $response): ApiResponse
    {
        $this->pendingResponse = $response;

        $app = Yii::app();
        if ($app instanceof ApiWebApplication) {
            $app->setApiResponse($response);
        }

        return $response;
    }

    private function authorizationHeader(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;

        return is_string($header) && trim($header) !== '' ? trim($header) : null;
    }

    private function hasJsonContentType(): bool
    {
        $rawHeader = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? null;
        if (!is_string($rawHeader) || trim($rawHeader) === '') {
            return false;
        }

        $mediaType = strtolower(trim(explode(';', $rawHeader, 2)[0]));

        return $mediaType === 'application/json';
    }
}
