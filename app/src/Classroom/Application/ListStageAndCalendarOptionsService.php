<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Classroom\Infrastructure\Yii\ClassroomLookupQuery;
use Tag\Shared\Auth\UserContext;

/**
 * Componentes curriculares e calendários de uma etapa de ensino para o formulário da turma, extraídos de
 * `DefaultController::actionUpdateDisciplinesAndCalendars` (R4-CLASSROOM-16). Só lê; o ano é o da sessão.
 */
final class ListStageAndCalendarOptionsService
{
    public function __construct(private readonly ClassroomLookupQuery $query)
    {
    }

    public function handle(ListStageAndCalendarOptionsInput $input, UserContext $user): ListStageAndCalendarOptionsResult
    {
        if ($user->year === null) {
            return new ListStageAndCalendarOptionsResult([], []);
        }

        return new ListStageAndCalendarOptionsResult(
            $this->query->disciplinesOfStage($input->stageId, $user->year),
            $this->query->calendarsOfStage($input->stageId, $user->year),
        );
    }
}
