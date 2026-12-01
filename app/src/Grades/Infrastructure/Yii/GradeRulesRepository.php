<?php

declare(strict_types=1);

namespace Tag\Grades\Infrastructure\Yii;

use CDbConnection;
use CDbCriteria;
use GradeCalculation;
use GradeRules;
use GradeUnity;
use Tag\Grades\Domain\CalculationKind;
use Tag\Grades\Domain\ClassroomStageContext;
use Tag\Grades\Domain\GradeFormula;
use Tag\Grades\Domain\GradeRulesData;
use TagUtils;
use Yii;

use function count;
use function is_array;
use function is_float;
use function is_int;
use function is_numeric;
use function is_string;

/**
 * Repositório Yii de regras de avaliação, unidades e contexto de turma/etapa.
 *
 * Não retorna ActiveRecord fora de `Infrastructure/Yii`: converte tudo em DTOs `readonly`.
 * Não é `final` para permitir dublês em memória nos testes unitários dos services mantendo
 * o autowiring direto no container PHP-DI.
 */
class GradeRulesRepository
{
    public function findClassroomContext(int $classroomId): ?ClassroomStageContext
    {
        $row = $this->db()->createCommand()
            ->select('c.id, c.edcenso_stage_vs_modality_fk, esvm.edcenso_associated_stage_id')
            ->from('classroom c')
            ->leftJoin('edcenso_stage_vs_modality esvm', 'esvm.id = c.edcenso_stage_vs_modality_fk')
            ->where('c.id = :classroomId', [':classroomId' => $classroomId])
            ->queryRow();

        if (!is_array($row) || !isset($row['id'], $row['edcenso_stage_vs_modality_fk'])) {
            return null;
        }

        $classroomStageId = $this->toInt($row['edcenso_stage_vs_modality_fk']);
        $associatedStageId = $this->toNullableInt($row['edcenso_associated_stage_id'] ?? null);

        return new ClassroomStageContext(
            classroomId: $this->toInt($row['id']),
            classroomStageId: $classroomStageId,
            isMultiStage: (bool) TagUtils::isMultiStage($classroomStageId),
            isMinorEducation: (bool) TagUtils::isStageMinorEducation($associatedStageId),
        );
    }

    /**
     * Consulta única e parametrizada da regra de avaliação por turma e etapa
     * (equivalente a `DefaultController::actionCalculateFinalMedia` / `actionClassClosure`).
     */
    public function forClassroomStage(int $classroomId, int $stageId): ?GradeRulesData
    {
        $criteria = new CDbCriteria();
        $criteria->alias = 'gr';
        $criteria->join = 'INNER JOIN grade_rules_vs_edcenso_stage_vs_modality grvesvm ON grvesvm.grade_rules_fk = gr.id ';
        $criteria->join .= 'INNER JOIN classroom_vs_grade_rules cvgr ON cvgr.grade_rules_fk = gr.id';
        $criteria->condition = 'cvgr.classroom_fk = :classroomId and grvesvm.edcenso_stage_vs_modality_fk = :stageId';
        $criteria->params = [':classroomId' => $classroomId, ':stageId' => $stageId];

        $gradeRules = GradeRules::model()->find($criteria);
        if (!$gradeRules instanceof GradeRules) {
            return null;
        }

        return $this->hydrateGradeRulesData($gradeRules);
    }

    /**
     * Consulta legada direta pela coluna `grade_rules.edcenso_stage_vs_modality_fk`
     * (usada exclusivamente por `actionSaveGradesRelease`).
     *
     * ATENÇÃO: esta consulta é DIFERENTE de `forClassroomStage()` (que usa os joins
     * `classroom_vs_grade_rules` e `grade_rules_vs_edcenso_stage_vs_modality`).
     * Mantida separada de propósito para não alterar comportamento silenciosamente.
     */
    public function forStageDirectLegacy(int $stageId): ?GradeRulesData
    {
        $gradeRules = GradeRules::model()->findByAttributes([
            'edcenso_stage_vs_modality_fk' => $stageId,
        ]);
        if (!$gradeRules instanceof GradeRules) {
            return null;
        }

        return $this->hydrateGradeRulesData($gradeRules);
    }

    private function hydrateGradeRulesData(GradeRules $gradeRules): GradeRulesData
    {
        $ruleId = $this->toInt($gradeRules->getAttribute('id'));
        [$calculationKind, $formula] = $this->extractCalculation($gradeRules->gradeCalculationFk);

        $unitSpecs = $this->loadUnitSpecs($ruleId);
        $ruleUnitWeights = $calculationKind === CalculationKind::Weighted
            ? $this->loadRuleUnitWeights($ruleId)
            : [];
        $hasFinalRecovery = (bool) $gradeRules->getAttribute('has_final_recovery');
        $finalRecovery = $hasFinalRecovery ? $this->loadFinalRecoveryConfig($ruleId) : null;
        $ruleTypeRaw = $gradeRules->getAttribute('rule_type');

        return new GradeRulesData(
            id: $ruleId,
            ruleType: is_string($ruleTypeRaw) ? $ruleTypeRaw : '',
            calculationKind: $calculationKind,
            formula: $formula,
            approvationMedia: $this->toNullableFloat($gradeRules->getAttribute('approvation_media')),
            finalRecoverMedia: $this->toNullableFloat($gradeRules->getAttribute('final_recover_media')),
            hasFinalRecovery: $hasFinalRecovery,
            ruleUnitWeights: $ruleUnitWeights,
            unitSpecs: $unitSpecs,
            countUnities: count($unitSpecs),
            finalRecovery: $finalRecovery,
        );
    }

    /**
     * Passa a relação por `mixed` porque o PHPDoc de `GradeRules` não marca `@property GradeCalculation|null`.
     *
     * @return array{CalculationKind, GradeFormula}
     */
    private function extractCalculation(mixed $calculation): array
    {
        if (!$calculation instanceof GradeCalculation) {
            return [CalculationKind::Other, GradeFormula::Sum];
        }

        $nameRaw = $calculation->getAttribute('name');

        return [
            CalculationKind::fromName(is_string($nameRaw) ? $nameRaw : null),
            GradeFormula::fromId($this->toInt($calculation->getAttribute('id'))),
        ];
    }

    /**
     * @return list<array{semester: ?int, weight: float|int|string|null, partialRecoveryOrder: ?int}>
     */
    private function loadUnitSpecs(int $ruleId): array
    {
        $rows = $this->db()->createCommand()
            ->select('gu.id, gu.semester, gu.weight, gpr.order_partial_recovery')
            ->from('grade_unity gu')
            ->leftJoin('grade_partial_recovery gpr', 'gpr.id = gu.parcial_recovery_fk')
            ->where('gu.grade_rules_fk = :ruleId', [':ruleId' => $ruleId])
            ->andWhere(['in', 'gu.type', [
                GradeUnity::TYPE_UNITY,
                GradeUnity::TYPE_UNITY_BY_CONCEPT,
                GradeUnity::TYPE_UNITY_WITH_RECOVERY,
            ]])
            ->order('gu.id ASC')
            ->queryAll();

        $specs = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $specs[] = [
                'semester' => $this->toNullableInt($row['semester'] ?? null),
                'weight' => $this->toScalarOrNull($row['weight'] ?? null),
                'partialRecoveryOrder' => $this->toNullableInt($row['order_partial_recovery'] ?? null),
            ];
        }

        return $specs;
    }

    /**
     * @return list<float|int|string|null>
     */
    private function loadRuleUnitWeights(int $ruleId): array
    {
        $rows = $this->db()->createCommand()
            ->select('gu.weight')
            ->from('grade_unity gu')
            ->where('gu.grade_rules_fk = :ruleId', [':ruleId' => $ruleId])
            ->order('gu.id ASC')
            ->queryAll();

        $weights = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $weights[] = $this->toScalarOrNull($row['weight'] ?? null);
        }

        return $weights;
    }

    /**
     * @return ?array{
     *     unityId: int,
     *     calculationKind: CalculationKind,
     *     formula: GradeFormula,
     *     averageFormula: ?string,
     *     weightFinalRecovery: float|int|string|null,
     *     weightFinalMedia: float|int|string|null
     * }
     */
    private function loadFinalRecoveryConfig(int $ruleId): ?array
    {
        $row = $this->db()->createCommand()
            ->select('gu.id, gu.grade_calculation_fk, gu.final_recovery_avarage_formula, gu.weight_final_recovery, gu.weight_final_media, gc.name AS calculation_name')
            ->from('grade_unity gu')
            ->leftJoin('grade_calculation gc', 'gc.id = gu.grade_calculation_fk')
            ->where('gu.grade_rules_fk = :ruleId AND gu.type = :type', [
                ':ruleId' => $ruleId,
                ':type' => GradeUnity::TYPE_FINAL_RECOVERY,
            ])
            ->order('gu.id ASC')
            ->limit(1)
            ->queryRow();

        if (!is_array($row) || !isset($row['id'])) {
            return null;
        }

        $calcName = is_string($row['calculation_name'] ?? null) ? $row['calculation_name'] : null;
        $calcId = $this->toNullableInt($row['grade_calculation_fk'] ?? null) ?? 0;
        $avgFormula = is_string($row['final_recovery_avarage_formula'] ?? null)
            ? $row['final_recovery_avarage_formula']
            : null;

        return [
            'unityId' => $this->toInt($row['id']),
            'calculationKind' => CalculationKind::fromName($calcName),
            'formula' => GradeFormula::fromId($calcId),
            'averageFormula' => $avgFormula,
            'weightFinalRecovery' => $this->toScalarOrNull($row['weight_final_recovery'] ?? null),
            'weightFinalMedia' => $this->toScalarOrNull($row['weight_final_media'] ?? null),
        ];
    }

    private function db(): CDbConnection
    {
        return Yii::app()->getDb();
    }

    private function toInt(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (int) $value;
        }

        return 0;
    }

    private function toNullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $this->toInt($value);
    }

    private function toNullableFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_float($value) || is_int($value) || is_numeric($value)) {
            return (float) $value;
        }

        return null;
    }

    private function toScalarOrNull(mixed $value): float|int|string|null
    {
        if (is_float($value) || is_int($value) || is_string($value)) {
            return $value;
        }

        return null;
    }
}
