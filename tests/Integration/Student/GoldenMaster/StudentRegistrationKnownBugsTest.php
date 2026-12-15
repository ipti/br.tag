<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\GoldenMaster;

use PHPUnit\Framework\TestCase;

/**
 * Defeitos conhecidos caracterizados no golden master de `StudentController::actionCreate` (R4-STUDENT-04).
 *
 * Cada teste descreve o comportamento ESPERADO e permanece marcado como incompleto ate a
 * correcao ser aprovada e implementada em card dedicado (R4-STUDENT-14 / issues registradas no Handoff).
 */
final class StudentRegistrationKnownBugsTest extends TestCase
{
    public function testDocumentsStudentFkShouldStoreStudentIdConsistentWithUpdate(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-04/issue-3 — actionCreate grava StudentDocumentsAndAddress.student_fk com $modelStudentIdentification->inep_id, enquanto actionUpdate grava $modelStudentIdentification->id.'
        );
    }

    public function testDuplicateCpfMessageShouldReferToStudentNotResponsable(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-04/issue-4 — actionCreate exibe o flash "O CPF do responsável informado já está cadastrado", embora a consulta verifique StudentDocumentsAndAddress.cpf (CPF do aluno).'
        );
    }
}
