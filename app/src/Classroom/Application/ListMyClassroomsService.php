<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Classroom\Infrastructure\Yii\ClassroomQuery;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\AccessDeniedException;

use function in_array;

/**
 * Lista as turmas visíveis para o usuário autenticado na escola e no ano do token (`GET /api/v1/me/classrooms`).
 *
 * Regras (R4-API-02):
 * - perfis de gestão/consulta escolar (`superuser`, `admin`, `manager`, `coordinator`, `reader`): todas as turmas
 *   da escola e do ano informados;
 * - professor (`instructor`): apenas as turmas distintas em que leciona na escola e no ano informados;
 * - qualquer outro perfil (ou sem papel) ou cliente M2M: negado com 403 (fail-closed).
 */
final class ListMyClassroomsService
{
    /** @var list<string> */
    public const array SCHOOL_WIDE_ROLES = [
        'superuser',
        'admin',
        'manager',
        'coordinator',
        'reader',
    ];

    public const string INSTRUCTOR_ROLE = 'instructor';

    public function __construct(
        private readonly ClassroomQuery $query,
    ) {
    }

    /**
     * @throws AccessDeniedException 401 sem usuário autenticado ou 403 para M2M / perfil sem permissão
     */
    public function handle(ListMyClassroomsInput $input, UserContext $actor): ListMyClassroomsResult
    {
        if ($actor->isMachine) {
            throw new AccessDeniedException('Endpoint exclusivo para sessões de usuários.', 403);
        }

        if ($actor->userId <= 0) {
            throw new AccessDeniedException('Autenticação obrigatória.', 401);
        }

        if ($actor->userId !== $input->userId) {
            throw new AccessDeniedException('Usuário do contexto diverge do usuário autenticado.', 403);
        }

        if ($this->hasSchoolWideRole($input->roles)) {
            return new ListMyClassroomsResult($this->query->findForSchool($input->schoolInep, $input->year));
        }

        if (in_array(self::INSTRUCTOR_ROLE, $input->roles, true)) {
            return new ListMyClassroomsResult($this->query->findForInstructor($input->userId, $input->schoolInep, $input->year));
        }

        throw new AccessDeniedException('Perfil sem permissão para listar turmas.', 403);
    }

    /**
     * @param list<string> $roles
     */
    private function hasSchoolWideRole(array $roles): bool
    {
        foreach ($roles as $role) {
            if (in_array($role, self::SCHOOL_WIDE_ROLES, true)) {
                return true;
            }
        }

        return false;
    }
}
