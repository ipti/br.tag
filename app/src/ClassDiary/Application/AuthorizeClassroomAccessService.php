<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\ClassDiary\Domain\ClassroomAccessFacts;
use Tag\ClassDiary\Domain\ClassroomAccessPolicy;
use Tag\ClassDiary\Infrastructure\Yii\ClassroomAccessRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\NotFoundException;

/**
 * Responde "este usuário pode agir sobre esta turma?".
 *
 * Lança NotFoundException (404) se a turma não existe, AccessDeniedException (403) se o usuário não pode acessar.
 * Devolve os fatos da turma (escola, ano, vínculo do professor) para o chamador usar se precisar.
 *
 * Sem Yii::app(), sem sessão, sem superglobal.
 */
final class AuthorizeClassroomAccessService
{
    public function __construct(
        private readonly ClassroomAccessRepository $repository,
        private readonly ClassroomAccessPolicy $policy,
    ) {
    }

    /**
     * @throws NotFoundException     quando a turma não existe (404)
     * @throws AccessDeniedException quando o usuário não pode acessar a turma (403)
     */
    public function handle(AuthorizeClassroomAccessInput $input, UserContext $user): ClassroomAccessFacts
    {
        $facts = $this->repository->findFacts($input->classroomId, $user->userId);

        if ($facts === null) {
            throw new NotFoundException('Turma não encontrada.');
        }

        if (!$this->policy->isAllowed($user, $facts)) {
            throw new AccessDeniedException('Você não tem permissão para acessar esta turma.');
        }

        return $facts;
    }
}
