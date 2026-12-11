<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\GoldenMaster;

use PHPUnit\Framework\TestCase;

/**
 * Defeitos conhecidos caracterizados no golden master de `StudentController::actionUpdate` (R4-STUDENT-05).
 *
 * Cada teste descreve o comportamento ESPERADO e permanece marcado como incompleto ate a
 * correcao ser aprovada e implementada em card dedicado (R4-STUDENT-15 / issues registradas no Handoff).
 */
final class StudentUpdateKnownBugsTest extends TestCase
{
    public function testInvalidOrMissingEnrollmentDateShouldNotCrashAfterSavingStudent(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-05/issue-1 — actionUpdate chama DateTime::createFromFormat()->format() sem checar false; data invalida ou ausente (null) lanca Error depois de gravar ficha/documentos/restricoes/transtornos.'
        );
    }

    public function testDuplicateEnrollmentFlashShouldNotBeOverwrittenByGenericError(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-05/issue-2 — actionUpdate define o flash "Aluno já está matriculado nessa turma." e logo em seguida o ramo else de $saved sobrescreve a mesma chave error com "Não foi possível realizar as modificações do aluno: ...".'
        );
    }

    public function testUncheckingAllVaccinesShouldRemoveExistingStudentVaccines(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-05/issue-3 — actionUpdate so executa StudentVaccine::deleteAll() quando $_POST["Vaccine"]["vaccine_id"] vem preenchido com > 0 itens; desmarcar todas as vacinas nao remove nenhuma.'
        );
    }

    public function testUpdateShouldCheckDuplicateCivilCertificationTermNumber(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-05/issue-4 — actionUpdate valida duplicidade apenas de CPF e nao verifica civil_certification_term_number duplicado (diferente de actionCreate).'
        );
    }

    public function testDocumentsStudentFkShouldMatchCreateContract(): void
    {
        self::markTestIncomplete(
            'Bug: https://github.com/ipti/br.tag/issues/1473 — actionUpdate grava StudentDocumentsAndAddress.student_fk com $modelStudentIdentification->id, enquanto actionCreate grava inep_id.'
        );
    }
}
