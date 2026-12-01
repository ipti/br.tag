<?php

use Tag\Grades\Domain\FormulaCalculator;
use Tag\Grades\Domain\GradeFormula;

/**
 * Fachada legada que delega o cálculo de fórmula para `Tag\Grades\Domain\FormulaCalculator`.
 *
 * @property GradeCalculation $calculation
 * @property float[] $grades
 * @property int[] $weights
 */
class ApplyFormulaOnGradesUsecase
{
    private $calculation;
    private $grades;
    private $weights;
    private FormulaCalculator $calculator;

    public function __construct($calculation, $weights = [], ?FormulaCalculator $calculator = null)
    {
        $this->calculation = $calculation;
        $this->weights = $weights;
        $this->calculator = $calculator ?? new FormulaCalculator();
    }

    public function setGrades($grades)
    {
        $this->grades = $grades;
        return $this;
    }

    public function setWeights($weights)
    {
        $this->weights = $weights;
        return $this;
    }

    public function exec()
    {
        if (empty($this->grades)) {
            throw new Exception('Não foram adicionadas notas antes de excutar o caso de uso', 1);
        }

        $formulaId = is_object($this->calculation) && isset($this->calculation->id)
            ? (int) $this->calculation->id
            : 0;

        return $this->calculator->calculate(
            GradeFormula::fromId($formulaId),
            array_values($this->grades),
            is_array($this->weights) ? array_values($this->weights) : []
        );
    }
}
