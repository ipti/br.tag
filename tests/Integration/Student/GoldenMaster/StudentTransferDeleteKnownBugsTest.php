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
    public function testGetGradesAndFrequencyShouldNotDeleteEnrollmentFromReadNamedAction(): void
    {
        self::markTestIncomplete(
            'Bug: R4-STUDENT-07/issue-5 — StudentController::actionGetGradesAndFrequency tem nome de consulta ("get") mas executa exclusao destrutiva de historico e matricula como efeito colateral.'
        );
    }
}
