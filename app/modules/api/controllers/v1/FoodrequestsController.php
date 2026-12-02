<?php

declare(strict_types=1);

namespace Tag\Api\Controllers\v1;

use LogicException;
use Tag\Api\Controllers\ApiController;
use Tag\Foods\Application\AuthorizeFoodRequestAccessInput;
use Tag\Foods\Application\AuthorizeFoodRequestAccessService;
use Tag\Foods\Application\RegisterAcceptedItemInput;
use Tag\Foods\Application\RegisterAcceptedItemService;
use Tag\Foods\Application\RegisterReceivedItemInput;
use Tag\Foods\Application\RegisterReceivedItemService;
use Tag\Shared\Auth\ApiClient\Infrastructure\Yii\YiiApiClientRepository;
use Tag\Shared\Auth\Claims;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Http\ApiResponse;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;
use Yii;

use function array_merge;
use function ob_end_clean;
use function ob_get_level;
use function ob_start;
use function str_starts_with;
use function substr;

/**
 * Endpoints M2M de solicitações de alimentos (`POST /api/v1/food-requests/{id}/accepted-items` e `/received-items`).
 *
 * Delega integralmente aos services de `app/src/Foods/Application/` via container PHP-DI, validando:
 * - escopo `foods.requests:write` e sujeito estritamente M2M (`fail-closed` para tokens de usuário);
 * - autorização por `api_client.allowed_schools` contra `food_request_vs_school_identification`;
 * - corpo JSON via `readJson()` e `Input::fromArray()` com `{id}` (`FoodRequest.reference_id`) vindo do caminho.
 */
final class FoodrequestsController extends ApiController
{
    private const string REQUIRED_SCOPE = 'foods.requests:write';

    public function actionAcceptedItems(string $id): ApiResponse
    {
        return $this->runBuffered(function () use ($id): ApiResponse {
            [$body, $actor] = $this->authorizeAndReadPayload($id);
            $input = RegisterAcceptedItemInput::fromArray(array_merge($body, ['requestId' => $id]));
            $result = $this->resolveService(RegisterAcceptedItemService::class)->handle($input, $actor);

            return $this->renderJson([
                'requestId' => $id,
                'status' => $result->requestStatus->value,
                'itemId' => $result->itemId,
            ], 201);
        });
    }

    public function actionReceivedItems(string $id): ApiResponse
    {
        return $this->runBuffered(function () use ($id): ApiResponse {
            [$body, $actor] = $this->authorizeAndReadPayload($id);
            $input = RegisterReceivedItemInput::fromArray(array_merge($body, ['requestId' => $id]));
            $result = $this->resolveService(RegisterReceivedItemService::class)->handle($input, $actor);

            return $this->renderJson([
                'requestId' => $id,
                'status' => $result->requestStatus,
                'itemId' => $result->itemId,
                'completed' => $result->requestFinished,
            ], 201);
        });
    }

    /**
     * @return array{0: array<mixed>, 1: UserContext}
     */
    private function authorizeAndReadPayload(string $referenceId): array
    {
        $this->requireScope(self::REQUIRED_SCOPE);

        $claims = $this->apiUser()->claims();
        if (!$claims instanceof Claims) {
            throw new AccessDeniedException('Autenticação obrigatória.', 401);
        }

        if (!$claims->isMachine()) {
            throw new AccessDeniedException('Endpoint exclusivo para clientes M2M.', 403);
        }

        $allowedSchools = $this->resolveMachineAllowedSchools($claims);
        $actor = new UserContext(
            userId: 0,
            isMachine: true,
            school: $claims->school,
            year: $claims->year,
            roles: [],
            scopes: $claims->scopes,
        );

        $this->resolveService(AuthorizeFoodRequestAccessService::class)->handle(
            new AuthorizeFoodRequestAccessInput($referenceId, $allowedSchools),
            $actor,
        );

        return [$this->readJson(), $actor];
    }

    /**
     * @return list<string>|null
     */
    private function resolveMachineAllowedSchools(Claims $claims): ?array
    {
        $clientId = str_starts_with($claims->subject, 'client:') ? substr($claims->subject, 7) : '';
        $summary = $clientId !== '' ? (new YiiApiClientRepository())->findByClientId($clientId) : null;
        if ($summary === null || !$summary->active) {
            throw new AccessDeniedException('Cliente M2M inativo ou inválido.', 401);
        }

        return $summary->allowedSchools;
    }

    /**
     * Captura e descarta qualquer saída acidental de models legados (ex.: linha em branco antes de `<?php` em
     * `FarmerRegister.php`), evitando que `headers_sent()` impeça a `ApiWebApplication` de emitir 201/422.
     *
     * @param callable(): ApiResponse $action
     */
    private function runBuffered(callable $action): ApiResponse
    {
        $baseLevel = ob_get_level();
        ob_start();
        try {
            return $action();
        } finally {
            while (ob_get_level() > $baseLevel && ob_end_clean()) {
                // descarta apenas buffers abertos por esta action
            }
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function resolveService(string $class): object
    {
        $container = Yii::app()->getComponent('container');
        if (!$container instanceof ContainerComponent) {
            throw new LogicException('Componente "container" não configurado para a API.');
        }

        return $container->get($class);
    }
}
