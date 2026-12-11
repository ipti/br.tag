<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\GoldenMaster;

use PHPUnit\Framework\TestCase;

/**
 * Defeitos conhecidos caracterizados no golden master do `EnrollmentController` (R4-STUDENT-06).
 *
 * Cada teste descreve o comportamento ESPERADO e permanece marcado como incompleto ate a
 * correcao ser aprovada e implementada em card dedicado (R4-STUDENT-12 / R4-STUDENT-13).
 */
final class EnrollmentKnownBugsTest extends TestCase
{
    public function testUpdateStatusChangeShouldRecordEnrollmentHistory(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-06/issue-1 — EnrollmentController::actionUpdate compara $model->status != $_POST["StudentEnrollment"]["status"] DEPOIS de atribuir $model->attributes = $_POST["StudentEnrollment"], tornando a condicao sempre falsa e nunca gravando StudentEnrollmentHistory.'
        );
    }

    public function testCheckEnrollmentDeleteShouldQueryClassFaultsByStudentIdNotEnrollmentId(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-06/issue-2 — EnrollmentController::actionCheckEnrollmentDelete consulta ClassFaults por ["student_fk" => $enrollmentId] usando o id da matricula no lugar do id do aluno, deixando excluir matriculas com faltas e bloqueando falsamente quando outro aluno tem id igual ao id da matricula.'
        );
    }

    public function testEnrollmentDeletionRulesShouldBeUnifiedBetweenControllers(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-06/issue-3 — EnrollmentController::actionCheckEnrollmentDelete (checa ClassFaults errado, Grade e GradeResults) e StudentController::actionGetGradesAndFrequency (checa ClassFaults via schedule e Grade != 0, ignora GradeResults) implementam duas regras divergentes de exclusao de matricula.'
        );
    }

    public function testCreateCatchBlockShouldNotAssumeEveryExceptionIsDuplicateEnrollment(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-06/issue-4 — EnrollmentController::actionCreate captura qualquer Exception no save() e adiciona erro fixo "already enrolled in this classroom", mascarando falhas de banco ou integridade distintas de duplicidade.'
        );
    }

    public function testUpdateWithInvalidEnrollmentDateShouldValidateInsteadOfThrowingError(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-06/issue-5 — EnrollmentController::actionUpdate chama DateTime::createFromFormat("d/m/Y", $model->enrollment_date)->format("Y-m-d") sem verificar false, lancando Error com data invalida.'
        );
    }

    public function testGetDailyOrderShouldBeProtectedAgainstConcurrentDuplicates(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-06/issue-6 — StudentEnrollment::getDailyOrder() calcula contagem + 1 sem trava/transacao (race condition em matriculas concorrentes) e EnrollmentController::actionCreate nem preenche daily_order.'
        );
    }
}
