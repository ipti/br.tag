<?php

declare(strict_types=1);

namespace Tag\Classroom\Domain;

/**
 * Quando a atualização da turma registra no log a troca do calendário (`classroom_calendar`) e da regra de nota
 * (`classroom_grade_rules`).
 *
 * Preserva a comparação FROUXA do legado (`!=` entre o id gravado, lido do banco, e o texto do POST): `5` e `'5'` são
 * iguais, `null` e `''` também. O operador `<=>` aplica as mesmas regras de comparação do `==` do PHP, sem o `!=` que o
 * PHPStan estrito proíbe. Defeito preservado (issue #1446): só a primeira regra de nota gravada entra na comparação; as
 * regras por etapa da turma multietapa são ignoradas.
 */
final class ClassroomChangeAudit
{
    public static function calendarChanged(int|string|null $stored, int|string|null $posted): bool
    {
        return ($stored <=> $posted) !== 0;
    }

    public static function gradeRuleChanged(int|string|null $storedMainRule, int|string|null $postedRule): bool
    {
        return ($storedMainRule <=> $postedRule) !== 0;
    }
}
