<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Application;

use Tag\ClassDiary\Infrastructure\Yii\ClassContentRepository;
use Tag\Shared\Auth\UserContext;

/**
 * Cria uma nova aula em um plano de curso (`course_class` + `course_class_has_class_ability`)
 * com `order = MAX(order) + 1`.
 */
final class CreateCourseClassService
{
    public function __construct(
        private readonly ClassContentRepository $repository,
    ) {
    }

    public function handle(CreateCourseClassInput $input, UserContext $user): ?int
    {
        return $this->repository->createCourseClass(
            coursePlanId: $input->coursePlanId,
            content: $input->content,
            methodology: $input->methodology,
            abilityIds: $input->abilityIds,
        );
    }
}
