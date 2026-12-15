<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Classroom\Domain\ClassroomChangeAudit;

final class ClassroomChangeAuditTest extends TestCase
{
    /**
     * A comparação é a frouxa do legado (`!=`): o id lido do banco (inteiro) contra o texto do POST.
     *
     * @return iterable<string, array{int|string|null, int|string|null, bool}>
     */
    public static function comparisonProvider(): iterable
    {
        yield 'nothing stored, nothing posted' => [null, null, false];
        yield 'nothing stored, a value posted' => [null, '3', true];
        yield 'a value stored, nothing posted' => [3, null, true];
        yield 'same id as integer and text' => [5, '5', false];
        yield 'same id as text' => ['5', '5', false];
        yield 'same id as integers' => [5, 5, false];
        yield 'different ids' => [5, '6', true];
        yield 'different text ids' => ['5', '6', true];
        yield 'numeric strings are compared as numbers' => ['1', '01', false];
        yield 'null equals the empty text' => [null, '', false];
        yield 'zero is not the empty text' => [0, '', true];
        yield 'null is not zero' => [null, 0, true];
        yield 'an id is not a text that merely starts with it' => [1, '1abc', true];
    }

    #[DataProvider('comparisonProvider')]
    public function testCalendarChangedComparesNormalizedValuesStrictly(int|string|null $stored, int|string|null $posted, bool $expected): void
    {
        self::assertSame($expected, ClassroomChangeAudit::calendarChanged($stored, $posted));
    }

    #[DataProvider('comparisonProvider')]
    public function testGradeRuleChangedComparesNormalizedValuesStrictly(int|string|null $stored, int|string|null $posted, bool $expected): void
    {
        self::assertSame($expected, ClassroomChangeAudit::gradeRuleChanged($stored, $posted));
    }

    public function testGradeRulesChangedComparesFullMultiStageSets(): void
    {
        self::assertFalse(ClassroomChangeAudit::gradeRulesChanged([10, 20], ['20', '10']));
        self::assertFalse(ClassroomChangeAudit::gradeRulesChanged([10], ['10', '', null]));
        self::assertTrue(ClassroomChangeAudit::gradeRulesChanged([10, 20], ['10', '21']));
        self::assertTrue(ClassroomChangeAudit::gradeRulesChanged([10], ['10', '20']));
    }
}
