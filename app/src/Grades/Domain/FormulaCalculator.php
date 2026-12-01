<?php

declare(strict_types=1);

namespace Tag\Grades\Domain;

use function count;
use function floor;
use function max;
use function min;

/**
 * Calcula a nota agregada segundo a fórmula configurada, preservando
 * exatamente a semântica legada de `ApplyFormulaOnGradesUsecase`:
 * - truncamento para 1 casa decimal via `floor($result * 10) / 10` (R2-GRADES-08);
 * - divisão por zero não suprimida em `WeightedAverage` (`DivisionByZeroError`);
 * - pesos ausentes ou nulos tratados como 0.0;
 * - `max()` e `min()` avaliados sobre os valores originais antes da conversão para float.
 */
final class FormulaCalculator
{
    /**
     * @param non-empty-list<float|int|string|null> $grades
     * @param list<float|int|string|null> $weights
     */
    public function calculate(GradeFormula $formula, array $grades, array $weights = []): float
    {
        $result = match ($formula) {
            GradeFormula::Sum => $this->sum($grades),
            GradeFormula::Average => $this->sum($grades) / count($grades),
            GradeFormula::Max => (float) max($grades),
            GradeFormula::Min => (float) min($grades),
            GradeFormula::WeightedAverage => $this->weightedAverage($grades, $weights),
        };

        return floor($result * 10) / 10;
    }

    /**
     * @param non-empty-list<float|int|string|null> $grades
     */
    private function sum(array $grades): float
    {
        $total = 0.0;
        foreach ($grades as $grade) {
            $total += (float) $grade;
        }

        return $total;
    }

    /**
     * @param non-empty-list<float|int|string|null> $grades
     * @param list<float|int|string|null> $weights
     */
    private function weightedAverage(array $grades, array $weights): float
    {
        $weightedSum = 0.0;
        $weightTotal = 0.0;

        foreach ($grades as $index => $grade) {
            $weight = (float) ($weights[$index] ?? 0.0);
            $weightedSum += (float) $grade * $weight;
            $weightTotal += $weight;
        }

        return $weightedSum / $weightTotal;
    }
}
