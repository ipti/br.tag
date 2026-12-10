<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\ClassDiary\Infrastructure\Yii\ClassContentQueryRepository;

/**
 * Lista as habilidades disponiveis por disciplina/etapa (`GetAbilities::exec`).
 */
final class ListCourseAbilitiesService
{
    public function __construct(
        private readonly ClassContentQueryRepository $repository,
    ) {
    }

    /**
     * @return array<int, string> mapa [abilityId => "(code) description"]
     */
    public function handle(?int $disciplineId, int $stageId): array
    {
        return $this->repository->listCourseAbilities($disciplineId, $stageId);
    }
}
