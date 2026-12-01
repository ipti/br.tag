<?php

declare(strict_types=1);

namespace Tag\Grades\Domain;

use Tag\Shared\Exception\BusinessRuleException;

use function count;
use function is_numeric;
use function max;

/**
 * Política pura de cálculo de média final e recuperação final, extraída de
 * `CalculateFinalMediaUsecase`.
 *
 * Preserva integralmente os comportamentos legados registrados no golden master (R2-GRADES-01):
 * - escolha de estratégia via `CalculationKind` (mapeamento único por nome);
 * - `max($semAverage, $semRecPartial)` preservando `max(null, 0) === null` do PHP 8.3;
 * - pesos nulos/zero/vazios em `grade_unity` valendo 1 no cálculo `Weighted`;
 * - ausência de `$unitSpecs` (`$gradesStudent === null`) ignorando recuperação parcial;
 * - ordem `[weightFinalRecovery, weightFinalMedia]` na RF por Peso (compatível com os rótulos
 *   invertidos em `gradesStructure.php:155-160`);
 * - regra com `hasFinalRecovery = true` e `finalRecovery === null` caindo em `Sum` com nota nula.
 */
final class FinalMediaPolicy
{
    public const string FINAL_RECOVERY_SEMESTER_AVERAGES_FORMULA = 'Médias dos Semestres';

    public function __construct(
        private readonly FormulaCalculator $formulaCalculator = new FormulaCalculator()
    ) {
    }

    public function calculate(FinalMediaInput $input): FinalMediaResult
    {
        $finalMedia = $this->calculateBaseFinalMedia($input);
        $recFinal = $this->calculateFinalRecovery($input, $finalMedia);

        return new FinalMediaResult($finalMedia, $recFinal);
    }

    public function calculateBaseFinalMedia(FinalMediaInput $input): float
    {
        if ($input->calculationKind === CalculationKind::SemesterAverage) {
            $grades = $this->buildSemesterGrades($input);

            return $this->applyCalculation(GradeFormula::Average, $grades);
        }

        if ($input->calculationKind === CalculationKind::Weighted) {
            $grades = $this->extractGrades($input);
            $weights = [];
            foreach ($input->ruleUnitWeights as $weight) {
                // Reproduz `$unity->weight != null ? $unity->weight : 1` (CalculateFinalMediaUsecase:55)
                $isNullLike = $weight === null || $weight === 0 || $weight === 0.0 || $weight === '';
                $weights[] = $isNullLike ? 1 : $weight;
            }

            return $this->applyCalculation($input->formula, $grades, $weights);
        }

        $grades = $this->extractGrades($input);

        return $this->applyCalculation($input->formula, $grades);
    }

    public function shouldApplyFinalRecovery(FinalMediaInput $input, float $finalMedia): bool
    {
        return $input->hasFinalRecovery && $finalMedia < $input->approvationMedia;
    }

    public function calculateFinalRecovery(FinalMediaInput $input, float $finalMedia): ?float
    {
        if (!$this->shouldApplyFinalRecovery($input, $finalMedia)) {
            return null;
        }

        return $this->applyFinalRecovery($input, $finalMedia);
    }

    private function applyFinalRecovery(FinalMediaInput $input, float $finalMedia): float
    {
        $rf = $input->finalRecovery;
        if ($rf === null) {
            // Regra com has_final_recovery = 1 e sem unidade RF: legado cai no default OP_SUM com [$finalMedia, null].
            return $this->applyCalculation(GradeFormula::Sum, [$finalMedia, null]);
        }

        $gradesFinalRecovery = [$finalMedia];
        if (
            $rf['calculationKind'] === CalculationKind::SemesterAverage
            && $rf['averageFormula'] === self::FINAL_RECOVERY_SEMESTER_AVERAGES_FORMULA
        ) {
            $gradesFinalRecovery = $this->buildSemesterGrades($input);
        }

        $gradesFinalRecovery[] = $rf['grade'];

        if ($rf['calculationKind'] === CalculationKind::SemesterAverage) {
            return $this->applyCalculation(GradeFormula::Average, $gradesFinalRecovery);
        }

        if ($rf['calculationKind'] === CalculationKind::Weighted) {
            return $this->applyCalculation(
                $rf['formula'],
                $gradesFinalRecovery,
                [$rf['weightFinalRecovery'], $rf['weightFinalMedia']]
            );
        }

        return $this->applyCalculation($rf['formula'], $gradesFinalRecovery);
    }

    /**
     * @return list<float|int|string>
     */
    private function buildSemesterGrades(FinalMediaInput $input): array
    {
        $semRecPartial1 = is_numeric($input->semRecPartial1) ? $input->semRecPartial1 : 0;
        $semRecPartial2 = is_numeric($input->semRecPartial2) ? $input->semRecPartial2 : 0;

        $semAvg1 = max($input->semAverage1, $semRecPartial1);
        $semAvg2 = max($input->semAverage2, $semRecPartial2);

        $grades = [];
        if ($semAvg1 !== null) {
            $grades[] = $semAvg1;
        }
        if ($semAvg2 !== null) {
            $grades[] = $semAvg2;
        }

        return $grades;
    }

    /**
     * @return list<float|int|string|null>
     */
    private function extractGrades(FinalMediaInput $input): array
    {
        $unitSpecs = $input->unitSpecs;
        if ($unitSpecs === null) {
            // Preserva chamadores que omitem `$gradesStudent` (ex.: actionSaveGradesRelease): sem recuperação parcial.
            return $input->unitGrades;
        }

        $grades = [];
        $currentSemester = 1;
        $countUnities = count($input->unitGrades);

        for ($i = 0; $i < $countUnities; $i++) {
            $grade = $input->unitGrades[$i];
            $spec = $unitSpecs[$i] ?? null;

            if ($spec !== null && $spec['semester'] !== null && $spec['semester'] > $currentSemester) {
                $currentSemester = $spec['semester'];
            }

            $order = $spec['partialRecoveryOrder'] ?? null;
            if (
                $order !== null
                && $spec !== null
                && $input->calculationKind === CalculationKind::Weighted
                && $this->isLowestGradeOnSemester($input->unitGrades, $unitSpecs, $spec['weight'], $grade, $currentSemester)
            ) {
                $grade = $this->applyPartialRecovery($input, $order, $grade);
            }

            $grades[] = $grade;
        }

        return $grades;
    }

    private function applyPartialRecovery(
        FinalMediaInput $input,
        int $order,
        float|int|string|null $grade
    ): float|int|string|null {
        $partialRecoveryGrade = $input->partialRecoveryGrades[$order] ?? null;

        return max($grade, $partialRecoveryGrade);
    }

    /**
     * @param list<float|int|string|null> $unitGrades
     * @param list<array{semester: ?int, weight: float|int|string|null, partialRecoveryOrder: ?int}> $unitSpecs
     */
    private function isLowestGradeOnSemester(
        array $unitGrades,
        array $unitSpecs,
        float|int|string|null $studentWeight,
        float|int|string|null $grade,
        int $currentSemester
    ): bool {
        $countUnities = count($unitGrades);
        for ($j = 0; $j < $countUnities; $j++) {
            $otherSpec = $unitSpecs[$j] ?? null;
            if ($otherSpec === null || $otherSpec['semester'] !== $currentSemester) {
                continue;
            }

            if ($this->isStrictlyBetterCandidate($unitGrades[$j], $otherSpec['weight'], $grade, $studentWeight)) {
                return false;
            }
        }

        return true;
    }

    private function isStrictlyBetterCandidate(
        float|int|string|null $otherGrade,
        float|int|string|null $otherWeight,
        float|int|string|null $grade,
        float|int|string|null $studentWeight
    ): bool {
        if ((float) $otherGrade < (float) $grade) {
            return true;
        }

        if ((float) $otherGrade !== (float) $grade) {
            return false;
        }

        return $otherWeight === null || (float) $otherWeight > (float) $studentWeight;
    }

    /**
     * @param list<float|int|string|null> $grades
     * @param list<float|int|string|null> $weights
     */
    private function applyCalculation(GradeFormula $formula, array $grades, array $weights = []): float
    {
        if ($grades === []) {
            throw new BusinessRuleException('Não foram adicionadas notas antes de excutar o caso de uso', 1);
        }

        return $this->formulaCalculator->calculate($formula, $grades, $weights);
    }
}
