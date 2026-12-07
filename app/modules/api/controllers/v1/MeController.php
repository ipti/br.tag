<?php

declare(strict_types=1);

namespace Tag\Api\Controllers\v1;

use CAction;
use LogicException;
use Tag\Api\Controllers\ApiController;
use Tag\Classroom\Application\ListMyClassroomsInput;
use Tag\Classroom\Application\ListMyClassroomsService;
use Tag\Shared\Auth\Application\PasswordAuthenticator;
use Tag\Shared\Auth\Claims;
use Tag\Shared\Auth\Domain\AuthenticatedUser;
use Tag\Shared\Auth\Domain\UserScopes;
use Tag\Shared\Auth\Infrastructure\Yii\YiiUserAccountRepository;
use Tag\Shared\Auth\LoginInfo;
use Tag\Shared\Auth\SchoolRef;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Http\ApiResponse;
use Tag\Shared\Http\ProblemDetails;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;
use Yii;

use function array_map;
use function strtolower;

/**
 * Endpoints de identidade e turmas da pessoa autenticada (`GET /api/v1/me` e `GET /api/v1/me/classrooms`).
 *
 * Exigem token Bearer de pessoa com escopo `app:user`, consultam os papéis em tempo real no `authManager`
 * (nunca do JWT) e validam que a escola do token continua no conjunto permitido do usuário (403 se não estiver).
 */
final class MeController extends ApiController
{
    /**
     * @param CAction $action
     */
    protected function beforeAction($action): bool
    {
        $this->requireAuth = strtolower($action->getId()) !== 'methodnotallowed';

        return parent::beforeAction($action);
    }

    public function actionIndex(): ApiResponse
    {
        [$claims, $user] = $this->resolveAuthenticatedPerson();

        return $this->renderJson([
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'roles' => $user->roles,
            'school' => self::formatCurrentSchool($claims->school, $user->allowedSchools),
            'year' => $claims->year,
            'allowed_schools' => array_map(
                static fn (SchoolRef $school): array => [
                    'inep_id' => $school->inep,
                    'name' => $school->name,
                ],
                $user->allowedSchools,
            ),
        ], 200);
    }

    public function actionClassrooms(): ApiResponse
    {
        [$claims, $user] = $this->resolveAuthenticatedPerson();
        if ($claims->school === null || $claims->year === null) {
            throw new AccessDeniedException('Token sem contexto de escola e ano para listar turmas.', 403);
        }

        $actor = new UserContext(
            userId: $user->id,
            isMachine: false,
            school: $claims->school,
            year: $claims->year,
            roles: $user->roles,
            scopes: $claims->scopes,
        );

        $input = new ListMyClassroomsInput(
            userId: $user->id,
            roles: $user->roles,
            schoolInep: $claims->school,
            year: $claims->year,
        );

        $result = $this->resolveService(ListMyClassroomsService::class)->handle($input, $actor);

        return $this->renderJson($result->toArray(), 200);
    }

    public function actionMethodNotAllowed(): ApiResponse
    {
        return $this->renderProblem(
            ProblemDetails::fromStatus(
                status: 405,
                detail: 'Método não permitido. Use GET.',
            ),
            ['Allow' => 'GET'],
        );
    }

    /**
     * @return array{0: Claims, 1: AuthenticatedUser}
     */
    private function resolveAuthenticatedPerson(): array
    {
        $this->requireScope(UserScopes::APP_USER);

        $claims = $this->apiUser()->claims();
        if (!$claims instanceof Claims) {
            throw new AccessDeniedException('Autenticação obrigatória.', 401);
        }

        if ($claims->isMachine()) {
            throw new AccessDeniedException('Endpoint exclusivo para sessões de usuários.', 403);
        }

        $login = $this->apiUser()->getState('loginInfos');
        $userId = $login instanceof LoginInfo ? $login->id : 0;

        $authenticator = new PasswordAuthenticator(new YiiUserAccountRepository());
        $user = $authenticator->resolveActiveUser($userId);
        if ($user === null) {
            throw new AccessDeniedException('Usuário inativo ou inexistente.', 401);
        }

        if ($claims->school !== null && !$user->allowsSchool($claims->school)) {
            throw new AccessDeniedException('Escola do token não é permitida para este usuário.', 403);
        }

        return [$claims, $user];
    }

    /**
     * @param list<SchoolRef> $allowedSchools
     *
     * @return array{inep_id: string, name: string}|null
     */
    private static function formatCurrentSchool(?string $schoolInep, array $allowedSchools): ?array
    {
        if ($schoolInep === null) {
            return null;
        }

        foreach ($allowedSchools as $school) {
            if ($school->inep === $schoolInep) {
                return ['inep_id' => $school->inep, 'name' => $school->name];
            }
        }

        return null;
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
