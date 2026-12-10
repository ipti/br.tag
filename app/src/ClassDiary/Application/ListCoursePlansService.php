<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\ClassDiary\Infrastructure\Yii\ClassContentQueryRepository;
use Tag\Shared\Auth\UserContext;

/**
 * Lista os planos de curso do usuario logado no ano e escola da sessao (`GetCoursePlans::exec`).
 */
final class ListCoursePlansService
{
    public function __construct(
        private readonly ClassContentQueryRepository $repository,
    ) {
    }

    /**
     * @return array<int, string> mapa [coursePlanId => name]
     */
    public function handle(?int $disciplineId, int $stageId, UserContext $user): array
    {
        return $this->repository->listCoursePlans(
            userId: $user->userId,
            year: $user->year ?? 0,
            schoolInep: $user->school ?? '',
            disciplineId: $disciplineId,
            stageId: $stageId,
        );
    }
}
