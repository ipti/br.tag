<?php

use Tag\Grades\Domain\SituationPolicy;

/**
 * Fachada legada que delega a decisão de situação para `Tag\Grades\Domain\SituationPolicy`.
 *
 * @property GradeResults $gradeResult
 * @property GradeRules $gradeRule
 * @property integer $numUnities
 * @property integer $frequency
 * @property integer $stage
 */
class ChageStudentStatusByGradeUsecase
{
    private $gradeResult;
    private $gradeRule;
    private $numUnities;
    private $frequency;
    private $stage;

    public function __construct($gradeResult, $gradeRule, $numUnities, $stage, $frequency = null)
    {
        $this->gradeResult = $gradeResult;
        $this->gradeRule = $gradeRule;
        $this->numUnities = $numUnities;
        $this->frequency = $frequency;
        // Removida a atribuição dinâmica legada `$this->$stage = $stage` (nunca lida e depreciada no PHP 8.2+).
        $this->stage = $stage;
    }

    /**
     * Converte a frequência recebida pelos chamadores legados para `?float` reproduzindo
     * exatamente `$frequency == null` (`null`, `0`, `0.0` e `''` viram `null` = "sem frequência";
     * `'0'` vira `0.0`). O bug permanece isolado neste adaptador até decisão de produto em R2-GRADES-08.
     *
     * @param float|int|string|null $frequency
     */
    public static function normalizeLegacyFrequency($frequency): ?float
    {
        if ($frequency == null) {
            return null;
        }

        return (float) $frequency;
    }

    /**
     * Decide a situação via `SituationPolicy` adaptando os tipos frouxos do ActiveRecord
     * (strings numéricas, floats e nulos) para os parâmetros estritos do domínio.
     *
     * @param float|int|string $finalMedia
     * @param float|int|string|null $approvationMedia
     * @param float|int|string|null $frequency
     * @param bool|int|string|null $hasFinalRecovery
     * @param float|int|string|null $recFinal
     * @param float|int|string|null $finalRecoverMedia
     */
    public static function decideSituationFromLegacyValues(
        $finalMedia,
        $approvationMedia,
        $frequency,
        $hasFinalRecovery,
        $recFinal,
        $finalRecoverMedia
    ): string {
        $hasRecoveryGrade = isset($recFinal) && $recFinal !== '';
        $normalizedRecFinal = $hasRecoveryGrade ? (float) $recFinal : null;

        // No PHP legado, qualquer valor comparado com `null` via `>=` é convertido para bool
        // (`(bool) $x >= false`, sempre verdadeiro inclusive para notas negativas). `-INF`
        // preserva essa semântica exatamente quando a coluna nullable do banco estiver nula.
        $normalizedApprovationMedia = $approvationMedia !== null ? (float) $approvationMedia : -INF;
        $normalizedFinalRecoverMedia = $finalRecoverMedia !== null ? (float) $finalRecoverMedia : -INF;

        return (new SituationPolicy())->decide(
            (float) $finalMedia,
            $normalizedApprovationMedia,
            self::normalizeLegacyFrequency($frequency),
            (bool) $hasFinalRecovery,
            $normalizedRecFinal,
            $normalizedFinalRecoverMedia
        )->value;
    }

    public function exec()
    {
        $enrollment = $this->getStudentEnrollment($this->gradeResult->enrollment_fk);

        TLog::info('Começando o processo de atualizar o status da matricula do aluno', ['enrollment' => $enrollment->id]);

        if (!$this->isEnrollmentStatusAllowed($enrollment)) {
            $this->gradeResult->situation = $enrollment->getCurrentStatus();
            $this->gradeResult->save();
            return;
        }

        if (!$this->hasAllGrades()) {
            $this->gradeResult->situation = StudentEnrollment::STATUS_ACTIVE;
            $this->gradeResult->save();
            return;
        }

        $this->updateStudentSituation();
    }

    private function getStudentEnrollment($enrollmentId)
    {
        return StudentEnrollment::model()->findByPK($enrollmentId);
    }

    /**
     * Verifica se a inscrição do aluno tem um status permitido.
     */
    private function isEnrollmentStatusAllowed($enrollment)
    {
        $allowedStatus = [
            null,
            StudentEnrollment::STATUS_ACTIVE,
            StudentEnrollment::STATUS_APPROVED,
            StudentEnrollment::STATUS_DISAPPROVED
        ];
        return in_array($enrollment->getCurrentStatus(), $allowedStatus);
    }

    /**
     * Verifica se todas as notas estão preenchidas.
     */
    private function hasAllGrades()
    {
        for ($i = 1; $i <= $this->numUnities; $i++) {
            if (!isset($this->gradeResult['grade_' . $i]) || $this->gradeResult['grade_' . $i] === '') {
                return false;
            }
        }
        return true;
    }

    /**
     * Atualiza a situação do aluno com base nas regras definidas.
     */
    private function updateStudentSituation()
    {
        if ($this->gradeResult->final_media === null || $this->gradeResult->final_media === '') {
            throw new Exception('Aluno não tem média final', 1);
        }

        $this->gradeResult->situation = self::decideSituationFromLegacyValues(
            $this->gradeResult->final_media,
            $this->gradeRule->approvation_media,
            $this->frequency,
            $this->gradeRule->has_final_recovery,
            $this->gradeResult->rec_final,
            $this->gradeRule->final_recover_media
        );

        if ($this->gradeResult->save()) {
            $updateEnrollment = new ChangeEnrollmentStatusUsecase($this->gradeResult->enrollment_fk);
            $updateEnrollment->exec();
        }
        TLog::info('Status da matrícula', ['gradeResult' => $this->gradeResult->situation]);
    }
}
