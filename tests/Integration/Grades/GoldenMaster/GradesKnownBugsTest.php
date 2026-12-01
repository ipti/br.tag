<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Grades\GoldenMaster;

use PHPUnit\Framework\TestCase;

/**
 * Testes de comportamento esperado para os bugs conhecidos do modulo `grades`.
 *
 * O golden master (`GradesGoldenMasterTest`) grava o comportamento ATUAL (com os bugs).
 * Cada teste abaixo documenta o comportamento esperado apos decisao de produto no card R2-GRADES-08.
 *
 * Nota: o 4o bug da secao 2 do plano (`actionCalculateFinalMedia` engolir `Exception` e responder HTTP 200)
 * e de borda HTTP (fora do runner de usecases do golden master) e sera coberto em R2-GRADES-05/R2-GRADES-08.
 */
final class GradesKnownBugsTest extends TestCase
{
    public function testSaveGradesReleaseShouldRespectStudentFrequencyInsteadOfPassingItAsStage(): void
    {
        // DefaultController::actionSaveGradesRelease (L386-391) chama
        // ChageStudentStatusByGradeUsecase($gradeResult, $gradeRules, count($std['grades']), $frequency)
        // omitindo o parametro $stage e deixando $frequency = null (logo frequencia 20% sai APROVADO).
        $this->markTestIncomplete('Bug: R2-GRADES-08 — actionSaveGradesRelease passa $frequency na posicao de $stage e ignora frequencia.');
    }

    public function testZeroNumericFrequencyShouldDisapproveInsteadOfBeingTreatedAsNull(): void
    {
        // ChageStudentStatusByGradeUsecase (L103, L105) compara `$frequency == null`,
        // tratando `0` (int) e `0.0` (float retornado por round() em StudentEnrollment) como "sem frequencia".
        // Alem disso, L28 escreve propriedade dinamica `$this->$stage = $stage` e
        // ChangeEnrollmentStatusUsecase (L39) loga propriedade inexistente `$this->gradeResult->status`.
        $this->markTestIncomplete('Bug: R2-GRADES-08 — frequencia 0 (int) e 0.0 (float) sao tratadas como null por == null.');
    }

    public function testWeightedFinalMediaWithZeroSumWeightsShouldNotThrowDivisionByZeroError(): void
    {
        // ApplyFormulaOnGradesUsecase (L69) faz `$acc[0] / $acc[1]` sem checar `$acc[1] == 0`,
        // lancando DivisionByZeroError, enquanto CalculateNumericGradeUsecase (L349) devolve 0.
        $this->markTestIncomplete('Bug: R2-GRADES-08 — ApplyFormulaOnGradesUsecase divide por zero quando pesos somam 0.');
    }

    public function testFinalMediaRoundingAndFinalRecoveryWeightOrderShouldBeConsistent(): void
    {
        // ApplyFormulaOnGradesUsecase (L73) trunca via `floor($result * 10) / 10` (6.95 -> 6.9),
        // divergindo de `round($unityMedia, 1)` nas unidades (6.95 -> 7.0).
        // Em CalculateFinalMediaUsecase (L131-135), a recuperacao final por peso monta
        // `[weight_final_recovery, weight_final_media]` para `[finalMedia, finalRecoveryGrade]`,
        // e quando `has_final_recovery = 1` sem unidade RF (L75, L125) gera warnings e cai no default OP_SUM.
        $this->markTestIncomplete('Bug: R2-GRADES-08 — truncamento floor() vs round(), ordem de pesos da RF e ausencia de unidade RF.');
    }

    public function testGetGradeUnitiesByDisciplineShouldOrderByIdAscForMysql8Determinism(): void
    {
        // GetGradeUnitiesByDisciplineUsecase (L38) define apenas `$criteria->group = 'gu.id'` sem `ORDER BY`.
        // No MySQL 8.0 (TempTable), a ordem retornada varia conforme o hash dos IDs, podendo inverter
        // `grade_1..N` e desalinhar notas x pesos em `CalculateFinalMediaUsecase` (L52-58).
        // CalculateConceptGradeUsecase (L158) ja contorna com `usort` por `id`, mas o fluxo numerico nao.
        $this->markTestIncomplete('Bug: R2-GRADES-08 — GetGradeUnitiesByDisciplineUsecase sem ORDER BY gu.id ASC gera ordem nao deterministica no MySQL 8.0.');
    }
}
