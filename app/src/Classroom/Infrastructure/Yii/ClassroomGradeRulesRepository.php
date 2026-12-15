<?php

declare(strict_types=1);

namespace Tag\Classroom\Infrastructure\Yii;

use CDbConnection;
use ClassroomVsGradeRules;
use Tag\Shared\Auth\SqlRowMapper;
use TagUtils;
use Yii;

use function is_array;
use function is_int;
use function is_string;

/**
 * Vínculos entre a turma e as regras de avaliação (`classroom_vs_grade_rules`). Nenhum ActiveRecord sai desta classe.
 *
 * Não é `final` para o teste unitário do service poder substituí-la por um dublê.
 */
class ClassroomGradeRulesRepository
{
    public function __construct(private readonly ?CDbConnection $connection = null)
    {
    }

    /**
     * Apaga os vínculos da turma e grava de novo: a regra principal e, se a etapa for multietapa, a regra de cada etapa
     * das matrículas da turma (o antigo `saveClassroomVsGradeRules` do controller, usado pela criação e pela atualização). Cada gravação só é tentada: um vínculo
     * recusado pela validação (regra ausente) é ignorado, como no legado.
     *
     * @param array<int, string> $stageRules regra de avaliação por id de etapa (`grade_rules_<id>` do POST)
     */
    public function replace(int $classroomId, string|int|null $stageFk, ?string $mainRule, array $stageRules): void
    {
        foreach (ClassroomVsGradeRules::model()->findAllByAttributes(['classroom_fk' => $classroomId]) as $existing) {
            $existing->delete();
        }

        $this->link($classroomId, $mainRule);

        if (TagUtils::isMultiStage($stageFk) === true) {
            foreach ($this->enrollmentStageIds($classroomId) as $stageId) {
                $this->link($classroomId, $stageRules[$stageId] ?? null);
            }
        }
    }

    /**
     * Todas as regras de avaliação vinculadas à turma (`grade_rules_fk`), para comparação completa no log de auditoria (#1446).
     *
     * @return list<int|string|null>
     */
    public function allRulesOf(int $classroomId): array
    {
        $rules = [];
        foreach (ClassroomVsGradeRules::model()->findAllByAttributes(['classroom_fk' => $classroomId]) as $existing) {
            $rule = $existing->getAttribute('grade_rules_fk');
            $rules[] = is_int($rule) || is_string($rule) ? $rule : null;
        }

        return $rules;
    }

    /**
     * Conjunto de regras que `replace()` aplicará (regra principal + regras por etapa quando multietapa).
     *
     * @param array<int, string> $stageRules
     *
     * @return list<int|string|null>
     */
    public function plannedRulesFor(int $classroomId, string|int|null $stageFk, ?string $mainRule, array $stageRules): array
    {
        $planned = [$mainRule];
        if (TagUtils::isMultiStage($stageFk) === true) {
            foreach ($this->enrollmentStageIds($classroomId) as $stageId) {
                $planned[] = $stageRules[$stageId] ?? null;
            }
        }

        return $planned;
    }

    /**
     * A regra de avaliação que o legado comparava para decidir o log da atualização: o primeiro vínculo gravado da turma
     * (sem ordem definida, como `findByAttributes`), ou `null` sem vínculo.
     */
    public function firstRuleOf(int $classroomId): int|string|null
    {
        $existing = ClassroomVsGradeRules::model()->findByAttributes(['classroom_fk' => $classroomId]);
        if (!$existing instanceof ClassroomVsGradeRules) {
            return null;
        }

        $rule = $existing->getAttribute('grade_rules_fk');

        return is_int($rule) || is_string($rule) ? $rule : null;
    }

    /**
     * Regra de avaliação escolhida para cada etapa da turma (a primeira que casa), ou `null` sem vínculo.
     *
     * @param list<int> $stageIds
     *
     * @return array<int, int|null> id da etapa => id da regra
     */
    public function selectedRuleByStage(?int $classroomId, array $stageIds): array
    {
        $selected = [];
        foreach ($stageIds as $stageId) {
            $row = $this->db()
                ->createCommand(
                    'SELECT gr.id FROM grade_rules gr '
                    . 'INNER JOIN grade_rules_vs_edcenso_stage_vs_modality grvesvm ON grvesvm.grade_rules_fk = gr.id '
                    . 'INNER JOIN classroom_vs_grade_rules cvgr ON cvgr.grade_rules_fk = gr.id '
                    . 'WHERE cvgr.classroom_fk = :classroomId AND grvesvm.edcenso_stage_vs_modality_fk = :stageId '
                    . 'LIMIT 1',
                )
                ->queryRow(true, [':classroomId' => $classroomId, ':stageId' => $stageId]);

            $selected[$stageId] = is_array($row) ? SqlRowMapper::asInt($row['id'] ?? null) : null;
        }

        return $selected;
    }

    private function link(int $classroomId, ?string $gradeRuleId): void
    {
        $link = new ClassroomVsGradeRules();
        $link->setAttribute('classroom_fk', $classroomId);
        $link->setAttribute('grade_rules_fk', $gradeRuleId);
        $link->save();
    }

    /**
     * Etapas (`edcenso_stage_vs_modality`) das matrículas da turma, uma por nome.
     *
     * @return list<int>
     */
    private function enrollmentStageIds(int $classroomId): array
    {
        $rows = $this->db()
            ->createCommand(
                'SELECT stages.id FROM edcenso_stage_vs_modality stages '
                . 'INNER JOIN student_enrollment se ON se.edcenso_stage_vs_modality_fk = stages.id '
                . 'INNER JOIN classroom c ON c.id = se.classroom_fk '
                . 'WHERE c.id = :classroomId GROUP BY stages.name',
            )
            ->queryAll(true, [':classroomId' => $classroomId]);

        $ids = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $ids[] = SqlRowMapper::asInt($row['id'] ?? null);
            }
        }

        return $ids;
    }

    private function db(): CDbConnection
    {
        return $this->connection ?? Yii::app()->getDb();
    }
}
