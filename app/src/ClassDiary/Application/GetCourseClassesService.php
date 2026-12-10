<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\ClassDiary\Infrastructure\Yii\ClassContentQueryRepository;

/**
 * Retorna os dados das aulas de um plano de curso (`GetCourseClasses::exec` / `actionRenderAccordion`).
 *
 * Nao imprime diretamente: devolve o array `['data' => ...]` para a action/fachada apresentar.
 */
final class GetCourseClassesService
{
    public function __construct(
        private readonly ClassContentQueryRepository $repository,
    ) {
    }

    /**
     * @return array{data: array<int, array<string, mixed>>}
     */
    public function handle(int $coursePlanId): array
    {
        return [
            'data' => $this->repository->findCourseClassesForAccordion($coursePlanId),
        ];
    }
}
