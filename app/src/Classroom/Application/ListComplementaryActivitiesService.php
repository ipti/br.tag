<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Classroom\Infrastructure\Yii\ClassroomLookupQuery;
use Tag\Shared\Auth\UserContext;

/**
 * Atividades complementares ainda disponíveis para o formulário da turma, extraídas de
 * `DefaultController::actionUpdateComplementaryActivity` (R4-CLASSROOM-16): o catálogo menos o que o formulário já escolheu.
 * Só lê.
 */
final class ListComplementaryActivitiesService
{
    public function __construct(private readonly ClassroomLookupQuery $query)
    {
    }

    public function handle(ListComplementaryActivitiesInput $input, UserContext $user): ListComplementaryActivitiesResult
    {
        return new ListComplementaryActivitiesResult($this->query->complementaryActivitiesExcept($input->selectedIds));
    }
}
