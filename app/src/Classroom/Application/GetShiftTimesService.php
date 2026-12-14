<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use RuntimeException;
use Tag\Classroom\Domain\ShiftTimes;
use Tag\Classroom\Infrastructure\Yii\ClassroomLookupQuery;
use Tag\Shared\Auth\UserContext;

/**
 * Horário inicial e final de um turno da turma, lido da configuração da escola da sessão, extraído de
 * `DefaultController::actionUpdateTime` (R4-CLASSROOM-16).
 *
 * Preserva o legado (issue do card 09): turno conhecido numa escola sem `SchoolConfiguration` derruba a consulta (o legado
 * lia propriedade de `null`, e o Yii transformava o aviso em erro 500). Aqui o service lança `RuntimeException`, que
 * a action não captura, e o resultado para o usuário continua o mesmo. Turno ausente ou desconhecido nunca consulta o banco
 * e devolve `:` nos dois campos.
 */
final class GetShiftTimesService
{
    public function __construct(private readonly ClassroomLookupQuery $query)
    {
    }

    /**
     * @throws RuntimeException o turno é conhecido e a escola da sessão não tem configuração de horários
     */
    public function handle(GetShiftTimesInput $input, UserContext $user): GetShiftTimesResult
    {
        $columns = ShiftTimes::columnsFor($input->turn);
        if ($columns === null) {
            return new GetShiftTimesResult(ShiftTimes::NO_TIME, ShiftTimes::NO_TIME);
        }

        $times = $user->school === null ? null : $this->query->shiftTimesOf($user->school);
        if ($times === null) {
            throw new RuntimeException('A escola da sessão não tem configuração de horários (SchoolConfiguration).');
        }

        return new GetShiftTimesResult($times[$columns['initial']] ?? null, $times[$columns['final']] ?? null);
    }
}
