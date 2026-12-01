<?php

use Tag\Grades\Domain\CalculationKind;
use Tag\Grades\Domain\FinalMediaInput;
use Tag\Grades\Domain\FinalMediaPolicy;
use Tag\Grades\Domain\GradeFormula;

/**
 * Fachada legada que carrega dados do ActiveRecord, delega a decisão de média final e
 * recuperação final para `Tag\Grades\Domain\FinalMediaPolicy` e persiste `final_media` / `rec_final`.
 *
 * @property GradeResults $gradesResult
 * @property GradeRules $gradeRule
 * @property GradeUnity[] $gradesStudent
 * @property int $countUnities
 */
class CalculateFinalMediaUsecase
{
    private $gradesResult;
    private $gradeRule;
    private $gradesStudent;
    private $countUnities;
    private FinalMediaPolicy $policy;

    public function __construct($gradesResult, $gradeRule, $countUnities, $gradesStudent = null)
    {
        $this->gradesResult = $gradesResult;
        $this->gradeRule = $gradeRule;
        $this->countUnities = $countUnities;
        $this->gradesStudent = $gradesStudent;
        $this->policy = new FinalMediaPolicy();
    }

    public function exec()
    {
        $baseInput = $this->buildInput();
        $finalMedia = $this->policy->calculateBaseFinalMedia($baseInput);

        // Persiste `final_media` antes da recuperação final (preserva o estado salvo
        // caso a recuperação final lance `DivisionByZeroError`, ex.: cenário 14b).
        $this->saveFinalMedia($this->gradesResult, $finalMedia);

        if ($this->policy->shouldApplyFinalRecovery($baseInput, $finalMedia)) {
            $finalRecoveryInput = $baseInput->withFinalRecovery($this->loadFinalRecoverySpec());
            $recFinal = $this->policy->calculateFinalRecovery($finalRecoveryInput, $finalMedia);
            if ($recFinal !== null) {
                $finalMedia = $recFinal;
                $this->saveFinalRecoveryMedia($this->gradesResult, $finalMedia);
            }
        }

        TLog::info('Média final calculada', ['finalMedia' => $finalMedia]);
    }

    private function buildInput(): FinalMediaInput
    {
        $calculation = $this->gradeRule->gradeCalculationFk;
        $calculationKind = CalculationKind::fromName($calculation !== null ? $calculation->name : null);
        $formula = GradeFormula::fromId($calculation !== null ? (int) $calculation->id : 0);

        return new FinalMediaInput(
            calculationKind: $calculationKind,
            formula: $formula,
            unitGrades: $this->extractUnitGrades(),
            unitSpecs: $this->extractUnitSpecs(),
            ruleUnitWeights: $this->loadRuleUnitWeights($calculationKind),
            partialRecoveryGrades: $this->extractPartialRecoveries(),
            semAverage1: $this->gradesResult['sem_avarage_1'],
            semAverage2: $this->gradesResult['sem_avarage_2'],
            semRecPartial1: $this->gradesResult['sem_rec_partial_1'],
            semRecPartial2: $this->gradesResult['sem_rec_partial_2'],
            approvationMedia: (float) $this->gradeRule->approvation_media,
            hasFinalRecovery: isset($this->gradeRule->has_final_recovery) && (bool) $this->gradeRule->has_final_recovery,
        );
    }

    /**
     * @return list<float|int|string|null>
     */
    private function extractUnitGrades(): array
    {
        $unitGrades = [];
        for ($i = 0; $i < $this->countUnities; $i++) {
            $unitGrades[] = $this->gradesResult->attributes['grade_' . ($i + 1)] ?? null;
        }

        return $unitGrades;
    }

    /**
     * @return ?list<array{semester: ?int, weight: float|int|string|null, partialRecoveryOrder: ?int}>
     */
    private function extractUnitSpecs(): ?array
    {
        if (!is_array($this->gradesStudent)) {
            return null;
        }

        $unitSpecs = [];
        for ($i = 0; $i < $this->countUnities; $i++) {
            $unity = $this->gradesStudent[$i] ?? null;
            if ($unity === null) {
                $unitSpecs[] = [
                    'semester' => null,
                    'weight' => null,
                    'partialRecoveryOrder' => null,
                ];
                continue;
            }

            $order = $unity->parcialRecoveryFk !== null
                ? (int) $unity->parcialRecoveryFk->order_partial_recovery
                : null;

            $unitSpecs[] = [
                'semester' => $unity->semester !== null ? (int) $unity->semester : null,
                'weight' => $unity->weight ?? null,
                'partialRecoveryOrder' => $order,
            ];
        }

        return $unitSpecs;
    }

    /**
     * @return list<float|int|string|null>
     */
    private function loadRuleUnitWeights(CalculationKind $calculationKind): array
    {
        if ($calculationKind !== CalculationKind::Weighted) {
            return [];
        }

        $criteria = new CDbCriteria();
        $criteria->alias = 'gu';
        $criteria->condition = 'gu.grade_rules_fk = :gradeRulesId';
        $criteria->params = [':gradeRulesId' => $this->gradeRule->id];

        $weights = [];
        foreach (GradeUnity::model()->findAll($criteria) as $unity) {
            $weights[] = $unity->weight;
        }

        return $weights;
    }

    /**
     * @return array<int, float|int|string|null>
     */
    private function extractPartialRecoveries(): array
    {
        $recoveries = [];
        for ($order = 1; $order <= 8; $order++) {
            $key = 'rec_partial_' . $order;
            if (array_key_exists($key, $this->gradesResult->attributes)) {
                $recoveries[$order] = $this->gradesResult->attributes[$key];
            }
        }

        return $recoveries;
    }

    /**
     * @return ?array{
     *     calculationKind: CalculationKind,
     *     formula: GradeFormula,
     *     averageFormula: ?string,
     *     weightFinalRecovery: float|int|string|null,
     *     weightFinalMedia: float|int|string|null,
     *     grade: float|int|string|null
     * }
     */
    private function loadFinalRecoverySpec(): ?array
    {
        $finalRecovery = GradeUnity::model()->findByAttributes([
            'grade_rules_fk' => $this->gradeRule->id,
            'type' => 'RF',
        ]);

        if ($finalRecovery === null) {
            return null;
        }

        $rfCalculation = $finalRecovery->gradeCalculationFk;
        $rfGrade = $this->getFinalRevoveryGrade(
            $this->gradesResult->enrollment_fk,
            $this->gradesResult->discipline_fk,
            $finalRecovery->id
        );

        return [
            'calculationKind' => CalculationKind::fromName($rfCalculation !== null ? $rfCalculation->name : null),
            'formula' => GradeFormula::fromId($rfCalculation !== null ? (int) $rfCalculation->id : 0),
            'averageFormula' => $finalRecovery->final_recovery_avarage_formula,
            'weightFinalRecovery' => $finalRecovery->weight_final_recovery,
            'weightFinalMedia' => $finalRecovery->weight_final_media,
            'grade' => $rfGrade,
        ];
    }

    private function saveFinalMedia($gradesResult, $finalMedia)
    {
        $gradesResult->setAttribute('final_media', $finalMedia);
        $gradesResult->save();
    }

    private function saveFinalRecoveryMedia($gradesResult, $finalMedia)
    {
        $gradesResult->setAttribute('rec_final', $finalMedia);
        $gradesResult->save();
    }

    private function getFinalRevoveryGrade($enrollmentId, $discipline, $finalRecoveryId)
    {
        $criteria = new CDbCriteria();
        $criteria->alias = 'g';
        $criteria->select = 'distinct g.id, g.*';
        $criteria->join = ' join grade_unity_modality gum1 on g.grade_unity_modality_fk = gum1.id';
        $criteria->join .= ' join grade_unity gu on gum1.grade_unity_fk = gu.id';
        $criteria->condition = 'g.discipline_fk = :discipline_fk and g.enrollment_fk = :enrollment_fk and gu.id = :finalRecoveryId';
        $criteria->params = [
            ':discipline_fk' => $discipline,
            ':enrollment_fk' => $enrollmentId,
            ':finalRecoveryId' => $finalRecoveryId
        ];
        $criteria->order = 'g.id';

        $grade = Grade::model()->find($criteria);

        return $grade !== null ? $grade->grade : null;
    }
}
