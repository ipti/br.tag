<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Grades;

use DivisionByZeroError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Grades\Domain\FormulaCalculator;
use Tag\Grades\Domain\GradeFormula;

final class FormulaCalculatorTest extends TestCase
{
    private FormulaCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new FormulaCalculator();
    }

    #[DataProvider('formulaIdProvider')]
    public function testGradeFormulaFromIdMapsKnownIdsAndFallsBackToSum(int $id, GradeFormula $expected): void
    {
        self::assertSame($expected, GradeFormula::fromId($id));
    }

    /**
     * @return iterable<string, array{int, GradeFormula}>
     */
    public static function formulaIdProvider(): iterable
    {
        yield 'sum (1)' => [1, GradeFormula::Sum];
        yield 'average (2)' => [2, GradeFormula::Average];
        yield 'weighted average (3)' => [3, GradeFormula::WeightedAverage];
        yield 'max (4)' => [4, GradeFormula::Max];
        yield 'min (5)' => [5, GradeFormula::Min];
        yield 'unknown 0 falls back to sum' => [0, GradeFormula::Sum];
        yield 'unknown 99 falls back to sum' => [99, GradeFormula::Sum];
        yield 'unknown negative falls back to sum' => [-1, GradeFormula::Sum];
    }

    public function testSumAddsGradesAndTruncatesToOneDecimal(): void
    {
        self::assertSame(15.0, $this->calculator->calculate(GradeFormula::Sum, [7.5, 7.5]));
        self::assertSame(12.3, $this->calculator->calculate(GradeFormula::Sum, ['4.15', '8.24']));
    }

    public function testAverageComputesArithmeticMeanAndTruncates(): void
    {
        self::assertSame(8.0, $this->calculator->calculate(GradeFormula::Average, [8.0, 7.0, 9.0, 8.0]));
        self::assertSame(4.7, $this->calculator->calculate(GradeFormula::Average, [4.0, 5.0, 4.5, 5.5]));
    }

    #[DataProvider('truncationProvider')]
    public function testTruncatesInsteadOfRounding(float $grade1, float $grade2, float $expected): void
    {
        self::assertSame($expected, $this->calculator->calculate(GradeFormula::Average, [$grade1, $grade2]));
    }

    /**
     * @return iterable<string, array{float, float, float}>
     */
    public static function truncationProvider(): iterable
    {
        yield '6.95 truncates to 6.9' => [7.0, 6.9, 6.9];
        yield '7.99 truncates to 7.9' => [8.0, 7.98, 7.9];
        yield '5.55 truncates to 5.5' => [5.6, 5.5, 5.5];
        yield '5.95 truncates to 5.9' => [6.0, 5.9, 5.9];
        yield '6.94 truncates to 6.9' => [7.0, 6.88, 6.9];
    }

    public function testMaxAndMinHandleNumericAndNullValuesAsLegacy(): void
    {
        self::assertSame(8.5, $this->calculator->calculate(GradeFormula::Max, [4.0, 8.5]));
        self::assertSame(4.0, $this->calculator->calculate(GradeFormula::Min, [4.0, 9.5]));
        self::assertSame(5.0, $this->calculator->calculate(GradeFormula::Max, [null, 5]));
        // Em PHP 8.3, min([null, 5]) e min([null, -1]) devolvem null -> floor(null * 10) / 10 === 0.0
        self::assertSame(0.0, $this->calculator->calculate(GradeFormula::Min, [null, 5]));
        self::assertSame(0.0, $this->calculator->calculate(GradeFormula::Min, [null, -1]));
    }

    public function testWeightedAverageComputesWeightedMeanAndTruncates(): void
    {
        self::assertSame(
            7.0,
            $this->calculator->calculate(GradeFormula::WeightedAverage, [6.0, 9.0, 7.0], [2, 1, 3])
        );
        self::assertSame(
            5.1,
            $this->calculator->calculate(GradeFormula::WeightedAverage, [4.0, 8.0, 5.0], [2, 1, 3])
        );
    }

    public function testWeightedAverageTreatsNullAndMissingWeightsAsZero(): void
    {
        // Peso nulo na 2a posicao conta como 0 -> (6*2 + 9*0 + 7*3) / (2+0+3) = 33 / 5 = 6.6
        self::assertSame(
            6.6,
            $this->calculator->calculate(GradeFormula::WeightedAverage, [6.0, 9.0, 7.0], [2, null, 3])
        );
        // Peso ausente na 3a posicao conta como 0 -> (6*2 + 9*1 + 10*0) / (2+1+0) = 21 / 3 = 7.0
        self::assertSame(
            7.0,
            $this->calculator->calculate(GradeFormula::WeightedAverage, [6.0, 9.0, 10.0], [2, 1])
        );
    }

    /**
     * @param non-empty-list<float|int|string|null> $grades
     * @param list<float|int|string|null> $weights
     */
    #[DataProvider('zeroWeightProvider')]
    public function testWeightedAverageThrowsDivisionByZeroErrorWhenWeightsSumToZero(array $grades, array $weights): void
    {
        $this->expectException(DivisionByZeroError::class);
        $this->calculator->calculate(GradeFormula::WeightedAverage, $grades, $weights);
    }

    /**
     * @return iterable<string, array{non-empty-list<float|int|string|null>, list<float|int|string|null>}>
     */
    public static function zeroWeightProvider(): iterable
    {
        yield 'explicit zero weights' => [[4.5, 7.0], [0, 0]];
        yield 'null weights' => [[4.5, 7.0], [null, null]];
        yield 'empty weights array' => [[4.5, 7.0], []];
        yield 'opposite weights summing to zero' => [[8.0, 6.0], [2, -2]];
    }

    public function testHandlesNullZeroAndEmptyStringGrades(): void
    {
        self::assertSame(0.0, $this->calculator->calculate(GradeFormula::Sum, [null, 0]));
        self::assertSame(0.0, $this->calculator->calculate(GradeFormula::Average, [null, 0.0]));
        self::assertSame(4.0, $this->calculator->calculate(GradeFormula::Average, [null, 8.0]));
        // Nota vazia '' convertida via (float) vira 0.0 (diferenca documentada no Handoff de R2-GRADES-02)
        self::assertSame(4.0, $this->calculator->calculate(GradeFormula::WeightedAverage, ['', 8.0], [1, 1]));
    }
}
