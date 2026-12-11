<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\GoldenMaster;

use PHPUnit\Framework\TestCase;

/**
 * Defeitos conhecidos caracterizados no golden master de `StudentIMCController` (R4-STUDENT-09).
 *
 * Cada teste descreve o comportamento ESPERADO e permanece marcado como incompleto ate a
 * correcao ser aprovada e implementada em card dedicado (R4-STUDENT-18).
 */
final class StudentImcKnownBugsTest extends TestCase
{
    public function testIndexWithoutImcShouldNotReadPropertyOnNull(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-09/issue-1 — StudentIMCController::actionIndex acessa $highest->IMC e $lowest->IMC sem verificar null quando o aluno ainda nao possui nenhum IMC cadastrado.'
        );
    }

    public function testUpdateShouldRunInsideTransactionWithoutPartialSaves(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-09/issue-2 — StudentIMCController::actionUpdate salva $model, $modelStudentDisorderHistory e $modelStudentIdentification em curto-circuito fora de transacao; se a identificacao falhar na validacao, o IMC e o historico permanecem alterados no banco.'
        );
    }

    public function testUpdateShouldAlsoSyncStudentDisorder(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-09/issue-3 — StudentIMCController::actionUpdate atualiza apenas StudentDisorderHistory e nao atualiza StudentDisorder (diferente de actionCreate, que grava ambos).'
        );
    }

    public function testCreateAndUpdateShouldGuardMissingDeficiencyTypeAutismIndex(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-09/issue-4 — StudentIMCController::actionCreate e actionUpdate leem $_POST["StudentIdentification"]["deficiency_type_autism"] sem isset()/??, gerando aviso de indice indefinido quando o campo nao e enviado.'
        );
    }
}
