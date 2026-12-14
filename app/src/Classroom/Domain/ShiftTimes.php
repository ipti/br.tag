<?php

declare(strict_types=1);

namespace Tag\Classroom\Domain;

use function array_key_exists;
use function is_string;

/**
 * Qual par de colunas de `school_configuration` guarda o horário inicial e final de cada turno da turma, extraído de
 * `DefaultController::actionUpdateTime` (R4-CLASSROOM-16). Os turnos são `M` (manhã), `T` (tarde), `N` (noite) e `I`
 * (integral); a coluna da tarde chama-se `afternoom_*` no banco, com o erro de grafia que o schema tem.
 */
final class ShiftTimes
{
    /** O que a tela recebe quando não há turno conhecido (ou ele não tem horário): `:` nos dois campos. */
    public const string NO_TIME = ':';

    /** @var array<string, array{initial: string, final: string}> */
    private const array COLUMNS = [
        'M' => ['initial' => 'morning_initial', 'final' => 'morning_final'],
        'T' => ['initial' => 'afternoom_initial', 'final' => 'afternoom_final'],
        'N' => ['initial' => 'night_initial', 'final' => 'night_final'],
        'I' => ['initial' => 'allday_initial', 'final' => 'allday_final'],
    ];

    /**
     * As colunas do turno, ou `null` quando o valor não é um dos quatro turnos (inclusive minúsculo, vazio e lista: o
     * legado comparava com `==` e só o texto exato casava).
     *
     * @return array{initial: string, final: string}|null
     */
    public static function columnsFor(mixed $turn): ?array
    {
        if (!is_string($turn) || !array_key_exists($turn, self::COLUMNS)) {
            return null;
        }

        return self::COLUMNS[$turn];
    }
}
