<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Classroom\Domain\ShiftTimes;
use Tag\Classroom\Infrastructure\Yii\ClassroomLookupQuery;
use Tag\Shared\Auth\UserContext;

/**
 * Horário inicial e final de um turno da turma, lido da configuração da escola da sessão, extraído de
 * `DefaultController::actionUpdateTime` (R4-CLASSROOM-16).
 *
 * Turno ausente ou desconhecido nunca consulta o banco e devolve `:` nos dois campos. Quando a escola não possui
 * `SchoolConfiguration`, devolve `null` nos dois horários sem emitir avisos (#1466).
 */
final class GetShiftTimesService
{
    public function __construct(private readonly ClassroomLookupQuery $query)
    {
    }

    public function handle(GetShiftTimesInput $input, UserContext $user): GetShiftTimesResult
    {
        $columns = ShiftTimes::columnsFor($input->turn);
        if ($columns === null) {
            return new GetShiftTimesResult(ShiftTimes::NO_TIME, ShiftTimes::NO_TIME);
        }

        $config = $user->school === null ? null : $this->query->shiftTimesOf($user->school);
        if ($config === null) {
            return new GetShiftTimesResult(null, null);
        }

        return new GetShiftTimesResult(
            $config[$columns['initial']] ?? null,
            $config[$columns['final']] ?? null,
        );
    }
}
