<?php

declare(strict_types=1);

namespace Tag\Grades\Domain;

/**
 * Fórmulas de cálculo de notas correspondentes às constantes `GradeCalculation::OP_*`.
 */
enum GradeFormula: int
{
    case Sum = 1;
    case Average = 2;
    case WeightedAverage = 3;
    case Max = 4;
    case Min = 5;

    /**
     * Mapeia um identificador de `grade_calculation.id` para a fórmula correspondente.
     *
     * Preserva o `default` do `switch` legado em `ApplyFormulaOnGradesUsecase`:
     * qualquer identificador desconhecido (incluindo 0/nulo) cai em `Sum`.
     */
    public static function fromId(int $id): self
    {
        return self::tryFrom($id) ?? self::Sum;
    }
}
