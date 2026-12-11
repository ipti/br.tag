<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\GoldenMaster;

use PHPUnit\Framework\TestCase;

/**
 * Defeitos conhecidos caracterizados nos golden masters de transferencia e exclusao (R4-STUDENT-07).
 *
 * Cada teste descreve o comportamento ESPERADO e permanece marcado como incompleto ate a
 * correcao ser aprovada e implementada em card dedicado (R4-STUDENT-16 / R4-STUDENT-17).
 */
final class StudentTransferDeleteKnownBugsTest extends TestCase
{
    public function testTransferShouldNotReportSuccessWhenDestinationEnrollmentFailsValidation(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-07/issue-1 — StudentController::actionTransfer exibe flash success ("transferred enrollment") e redireciona para update mesmo quando $modelEnrollment->validate() falha no destino, deixando a origem transferida e o aluno sem matricula nova.'
        );
    }

    public function testTransferWithInvalidDateShouldNotLeaveOrphanHistoryRecord(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-07/issue-2 — StudentController::actionTransfer grava StudentEnrollmentHistory da origem ANTES de validar transfer_date; data invalida lanca Error e deixa o historico gravado fora de transacao.'
        );
    }

    public function testTransferShouldValidateDestinationClassroomCapacityAndSchoolYear(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-07/issue-3 — StudentController::actionTransfer aceita transferir aluno para turma lotada (capacity atingida) ou de outro ano letivo sem verificacao.'
        );
    }

    public function testDeleteStudentShouldRollbackPartialDeletionsOnFailure(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-07/issue-4 — StudentController::actionDelete apaga matriculas, documentos, restricoes e ficha fora de transacao; quando uma matricula falha por FK, as matriculas ja apagadas no loop permanecem removidas.'
        );
    }

    public function testGetGradesAndFrequencyShouldAlsoCheckGradeResults(): void
    {
        self::markTestIncomplete(
            'Bug: https://github.com/ipti/br.tag/issues/1483 — StudentController::actionGetGradesAndFrequency ignora grade_results e exclui a matricula mesmo quando ha resultado final consolidado (divergindo de EnrollmentController::actionCheckEnrollmentDelete).'
        );
    }

    public function testGetGradesAndFrequencyShouldNotDeleteEnrollmentFromReadNamedAction(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-07/issue-5 — StudentController::actionGetGradesAndFrequency tem nome de consulta ("get") mas executa exclusao destrutiva de historico e matricula como efeito colateral.'
        );
    }
}
