<?php

declare(strict_types=1);

namespace Tag\Classroom\Application;

use Tag\Classroom\Domain\ShiftTimes;
use Tag\Classroom\Infrastructure\Yii\ClassroomLookupQuery;
use Tag\Shared\Auth\UserContext;

use function is_string;

/**
 * Horário inicial e final de um turno da turma, lido da configuração da escola da sessão, extraído de
 * `DefaultController::actionUpdateTime` (R4-CLASSROOM-16).
 *
 * Preserva o legado (issue do card 09, decisão do usuário): turno conhecido numa escola sem `SchoolConfiguration` lê
 * a propriedade de `null`, o que emite o E_WARNING nativo do PHP 8 ('Attempt to read property "morning_initial" on null',
 * um por campo) e devolve `null` nos dois horários, sem lançar exceção (o modo YII_DEBUG do config.php silencia o aviso,
 * como na precedente #1440 do card 10). Turno ausente ou desconhecido nunca consulta o banco e devolve `:` nos dois campos.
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

        // Preserva o defeito do legado (issue do card 09); golden master do card 09 (cenario e10); remover quando a issue for corrigida.
        // Sem configuração, `$config` é `null` e cada leitura abaixo emite o E_WARNING nativo do PHP 8 e devolve `null`.
        // O nome da coluna depende do turno (ShiftTimes::columnsFor); a leitura com nome dinâmico é a única forma de
        // reproduzir o E_WARNING nativo do legado, que o PHPStan não aceita sem a justificativa abaixo.
        // @phpstan-ignore property.dynamicName (preserva o legado do cenário e10; remover junto com a issue do card 09)
        $first = $config->{$columns['initial']};
        // @phpstan-ignore property.dynamicName (idem)
        $last = $config->{$columns['final']};

        return new GetShiftTimesResult(is_string($first) ? $first : null, is_string($last) ? $last : null);
    }
}
