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

    public function testUpdateShouldAlsoSyncStudentDisorder(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-09/issue-3 — StudentIMCController::actionUpdate atualiza apenas StudentDisorderHistory e nao atualiza StudentDisorder (diferente de actionCreate, que grava ambos).'
        );
    }
}
