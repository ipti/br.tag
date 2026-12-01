<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Grades;

use DivisionByZeroError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Grades\Domain\CalculationKind;
use Tag\Grades\Domain\FinalMediaInput;
use Tag\Grades\Domain\FinalMediaPolicy;
use Tag\Grades\Domain\GradeFormula;
use Tag\Shared\Exception\BusinessRuleException;

final class FinalMediaPolicyTest extends TestCase
{
    private FinalMediaPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new FinalMediaPolicy();
    }

    #[DataProvider('calculationKindProvider')]
    public function testCalculationKindMapsByNameInSinglePoint(?string $name, CalculationKind $expected): void
    {
        self::assertSame($expected, CalculationKind::fromName($name));
    }

    /**
     * @return iterable<string, array{?string, CalculationKind}>
     */
    public static function calculationKindProvider(): iterable
    {
        yield 'Média Semestral' => ['Média Semestral', CalculationKind::SemesterAverage];
        yield 'Peso' => ['Peso', CalculationKind::Weighted];
        yield 'Média' => ['Média', CalculationKind::Other];
        yield 'Soma' => ['Soma', CalculationKind::Other];
        yield 'Maior' => ['Maior', CalculationKind::Other];
        yield 'Menor' => ['Menor', CalculationKind::Other];
        yield 'null' => [null, CalculationKind::Other];
        yield 'desconhecido' => ['Outra Formula', CalculationKind::Other];
    }

    public function testOtherCalculationKindsAverageSumMaxMin(): void
    {
        $avgResult = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Other,
            formula: GradeFormula::Average,
            unitGrades: [8.0, 7.0, 9.0, 8.0],
        ));
        self::assertSame(8.0, $avgResult->finalMedia);
        self::assertNull($avgResult->recFinal);

        $sumResult = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Other,
            formula: GradeFormula::Sum,
            unitGrades: [7.5, 7.5],
            approvationMedia: 12.0,
        ));
        self::assertSame(15.0, $sumResult->finalMedia);

        $maxResult = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Other,
            formula: GradeFormula::Max,
            unitGrades: [4.0, 8.5],
        ));
        self::assertSame(8.5, $maxResult->finalMedia);

        $minResult = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Other,
            formula: GradeFormula::Min,
            unitGrades: [4.0, 9.5],
        ));
        self::assertSame(4.0, $minResult->finalMedia);
    }

    public function testWeightedCalculationCoercesNullAndZeroWeightsToOne(): void
    {
        // [6, 9, 7] com pesos [2, null -> 1, 3] => (12 + 9 + 21) / 6 = 7.0
        $result = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Weighted,
            formula: GradeFormula::WeightedAverage,
            unitGrades: [6.0, 9.0, 7.0],
            ruleUnitWeights: [2.0, null, 3.0],
        ));
        self::assertSame(7.0, $result->finalMedia);
        self::assertNull($result->recFinal);

        // Pesos 0.0/0/'' viram 1 conforme `$unity->weight != null ? $unity->weight : 1`
        $coerced = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Weighted,
            formula: GradeFormula::WeightedAverage,
            unitGrades: [8.0, 6.0, 4.0],
            ruleUnitWeights: [0.0, 0, ''],
        ));
        self::assertSame(6.0, $coerced->finalMedia);
    }

    public function testSemesterAverageAppliesPartialRecoveryAndPreservesNullMaxBehavior(): void
    {
        // Sem recuperacao parcial: (7.5 + 7.0) / 2 = 7.25 -> floor 7.2
        $noRec = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::SemesterAverage,
            formula: GradeFormula::Average,
            semAverage1: 7.5,
            semAverage2: 7.0,
            semRecPartial1: null,
            semRecPartial2: null,
        ));
        self::assertSame(7.2, $noRec->finalMedia);

        // Recuperacao parcial maior que a media semestral: max(4, 6)=6, max(5, 6)=6 -> 6.0
        $withRec = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::SemesterAverage,
            formula: GradeFormula::Average,
            semAverage1: 4.0,
            semAverage2: 5.0,
            semRecPartial1: 6.0,
            semRecPartial2: 6.0,
        ));
        self::assertSame(6.0, $withRec->finalMedia);

        // max(null, 0) === null no PHP 8.3 -> 1o semestre omitido; 2o semestre 8.0 entra sozinho -> media 8.0
        $nullSem1 = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::SemesterAverage,
            formula: GradeFormula::Average,
            semAverage1: null,
            semAverage2: 8.0,
            semRecPartial1: null,
            semRecPartial2: null,
        ));
        self::assertSame(8.0, $nullSem1->finalMedia);

        // max(null, 5) === 5 -> ambos entram: (5 + 8) / 2 = 6.5
        $nullSem1WithRec = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::SemesterAverage,
            formula: GradeFormula::Average,
            semAverage1: null,
            semAverage2: 8.0,
            semRecPartial1: 5.0,
            semRecPartial2: null,
        ));
        self::assertSame(6.5, $nullSem1WithRec->finalMedia);

        // semRecPartial menor que semAverage, string vazia '' (nao numerica -> 0) e '0' (numerica)
        $recLowerAndEmpty = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::SemesterAverage,
            formula: GradeFormula::Average,
            semAverage1: 7.0,
            semAverage2: 5.0,
            semRecPartial1: 3.0,
            semRecPartial2: '',
        ));
        self::assertSame(6.0, $recLowerAndEmpty->finalMedia);

        $recZeroString = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::SemesterAverage,
            formula: GradeFormula::Average,
            semAverage1: null,
            semAverage2: 6.0,
            semRecPartial1: '0',
            semRecPartial2: '0',
        ));
        // No PHP 8.3, is_numeric('0') e true e max(null, '0') === '0' (diferente de max(null, 0) === null):
        // 1o semestre entra como '0' -> (0 + 6.0) / 2 = 3.0
        self::assertSame(3.0, $recZeroString->finalMedia);
    }

    public function testSemesterAverageThrowsBusinessRuleExceptionWhenBothSemestersAreNullWithoutRecovery(): void
    {
        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Não foram adicionadas notas antes de excutar o caso de uso');

        $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::SemesterAverage,
            formula: GradeFormula::Average,
            semAverage1: null,
            semAverage2: null,
            semRecPartial1: null,
            semRecPartial2: null,
        ));
    }

    public function testWeightedPartialRecoveryReplacesLowestGradeAndRespectsTieBreakers(): void
    {
        $unitSpecs = [
            ['semester' => 1, 'weight' => 2.0, 'partialRecoveryOrder' => 1],
            ['semester' => 1, 'weight' => 3.0, 'partialRecoveryOrder' => 1],
            ['semester' => 2, 'weight' => 1.0, 'partialRecoveryOrder' => 2],
            ['semester' => 2, 'weight' => 4.0, 'partialRecoveryOrder' => 2],
        ];

        // Substitui menor de cada semestre: U1(3->8) e U3(4->7) => (8*2 + 7*3 + 7*1 + 8*4)/10 = 76/10 = 7.6
        $replaced = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Weighted,
            formula: GradeFormula::WeightedAverage,
            unitGrades: [3.0, 7.0, 4.0, 8.0],
            unitSpecs: $unitSpecs,
            ruleUnitWeights: [2.0, 3.0, 1.0, 4.0],
            partialRecoveryGrades: [1 => 8.0, 2 => 7.0],
        ));
        self::assertSame(7.6, $replaced->finalMedia);

        // Empate no sem 1 (U1=5 peso 2 vs U2=5 peso 3): L233-239 escolhe U2 (peso maior) -> (5*2 + 9*3 + 6*1 + 6*4)/10 = 6.7
        $tieHigherWeight = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Weighted,
            formula: GradeFormula::WeightedAverage,
            unitGrades: [5.0, 5.0, 6.0, 6.0],
            unitSpecs: $unitSpecs,
            ruleUnitWeights: [2.0, 3.0, 1.0, 4.0],
            partialRecoveryGrades: [1 => 9.0, 2 => null],
        ));
        self::assertSame(6.7, $tieHigherWeight->finalMedia);

        // Empate onde outra unidade tem peso nulo: L228 retorna false para ambas (nenhuma substituida)
        $tieWithNullWeight = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Weighted,
            formula: GradeFormula::WeightedAverage,
            unitGrades: [5.0, 5.0],
            unitSpecs: [
                ['semester' => 1, 'weight' => null, 'partialRecoveryOrder' => 1],
                ['semester' => 1, 'weight' => 2.0, 'partialRecoveryOrder' => 1],
            ],
            ruleUnitWeights: [null, 2.0],
            partialRecoveryGrades: [1 => 9.0],
        ));
        self::assertSame(5.0, $tieWithNullWeight->finalMedia);

        // Empate de nota E peso igual (U1=5 peso 2 vs U2=5 peso 2): ambas passam em isLowestGradeOnSemester e recebem rec -> (9*2 + 9*2)/4 = 9.0
        $tieEqualGradeAndWeight = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Weighted,
            formula: GradeFormula::WeightedAverage,
            unitGrades: [5.0, 5.0],
            unitSpecs: [
                ['semester' => 1, 'weight' => 2.0, 'partialRecoveryOrder' => 1],
                ['semester' => 1, 'weight' => 2.0, 'partialRecoveryOrder' => 1],
            ],
            ruleUnitWeights: [2.0, 2.0],
            partialRecoveryGrades: [1 => 9.0],
        ));
        self::assertSame(9.0, $tieEqualGradeAndWeight->finalMedia);

        // Menor nota isolada com weight = null: o proprio loop ($j === $i) encontra $otherWeight === null e retorna false
        $soleLowestWithNullWeight = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Weighted,
            formula: GradeFormula::WeightedAverage,
            unitGrades: [3.0, 7.0],
            unitSpecs: [
                ['semester' => 1, 'weight' => null, 'partialRecoveryOrder' => 1],
                ['semester' => 1, 'weight' => 2.0, 'partialRecoveryOrder' => 1],
            ],
            ruleUnitWeights: [null, 2.0],
            partialRecoveryGrades: [1 => 9.0],
        ));
        // Sem substituicao: (3*1 + 7*2) / 3 = 17/3 = 5.666 -> floor 5.6
        self::assertSame(5.6, $soleLowestWithNullWeight->finalMedia);

        // Rec parcial menor que as notas: max() preserva original -> (6*2 + 7*3 + 6.5*1 + 7.5*4)/10 = 6.95 -> floor 6.9
        $recLower = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Weighted,
            formula: GradeFormula::WeightedAverage,
            unitGrades: [6.0, 7.0, 6.5, 7.5],
            unitSpecs: $unitSpecs,
            ruleUnitWeights: [2.0, 3.0, 1.0, 4.0],
            partialRecoveryGrades: [1 => 2.0, 2 => 3.0],
        ));
        self::assertSame(6.9, $recLower->finalMedia);
    }

    public function testOtherCalculationKindDoesNotApplyPartialRecoveryFromUnitSpecs(): void
    {
        // Caracterizacao do legado (CalculateFinalMediaUsecase:183-195):
        // extractGrades so aplica recuperacao parcial para Peso (ramo Media Semestral era inalcancavel);
        // formulas em CalculationKind::Other nao substituem notas por rec_partial.
        $result = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Other,
            formula: GradeFormula::Average,
            unitGrades: [4.0, 8.0],
            unitSpecs: [
                ['semester' => 1, 'weight' => null, 'partialRecoveryOrder' => 1],
                ['semester' => 1, 'weight' => null, 'partialRecoveryOrder' => 1],
            ],
            partialRecoveryGrades: [1 => 9.0],
        ));

        self::assertSame(6.0, $result->finalMedia);
    }

    public function testFinalRecoveryBoundaryEqualToApprovationMediaDoesNotApplyRecovery(): void
    {
        $result = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Other,
            formula: GradeFormula::Average,
            unitGrades: [6.0, 6.0],
            approvationMedia: 6.0,
            hasFinalRecovery: true,
            finalRecovery: [
                'calculationKind' => CalculationKind::Other,
                'formula' => GradeFormula::Average,
                'averageFormula' => null,
                'weightFinalRecovery' => null,
                'weightFinalMedia' => null,
                'grade' => 9.0,
            ],
        ));

        self::assertSame(6.0, $result->finalMedia);
        self::assertNull($result->recFinal);
    }

    public function testFinalRecoveryThreeVariantsAverageWeightedAndSemesterAverages(): void
    {
        // Variante 1: Media -> (4.5 + 7.0) / 2 = 5.75 -> floor 5.7
        $rfMedia = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Other,
            formula: GradeFormula::Average,
            unitGrades: [4.0, 5.0],
            approvationMedia: 6.0,
            hasFinalRecovery: true,
            finalRecovery: [
                'calculationKind' => CalculationKind::Other,
                'formula' => GradeFormula::Average,
                'averageFormula' => null,
                'weightFinalRecovery' => null,
                'weightFinalMedia' => null,
                'grade' => 7.0,
            ],
        ));
        self::assertSame(4.5, $rfMedia->finalMedia);
        self::assertSame(5.7, $rfMedia->recFinal);

        // Variante 2: Peso -> [4.5, 6.0] com [weightFinalRecovery=2, weightFinalMedia=3] => (9 + 18) / 5 = 5.4
        $rfWeighted = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Other,
            formula: GradeFormula::Average,
            unitGrades: [4.0, 5.0],
            approvationMedia: 6.0,
            hasFinalRecovery: true,
            finalRecovery: [
                'calculationKind' => CalculationKind::Weighted,
                'formula' => GradeFormula::WeightedAverage,
                'averageFormula' => null,
                'weightFinalRecovery' => 2,
                'weightFinalMedia' => 3,
                'grade' => 6.0,
            ],
        ));
        self::assertSame(4.5, $rfWeighted->finalMedia);
        self::assertSame(5.4, $rfWeighted->recFinal);

        // Variante 3: Medias dos Semestres -> (4.5 + 5.5 + 7.0) / 3 = 5.666 -> floor 5.6
        $rfSemesters = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::SemesterAverage,
            formula: GradeFormula::Average,
            semAverage1: 4.5,
            semAverage2: 5.5,
            approvationMedia: 6.0,
            hasFinalRecovery: true,
            finalRecovery: [
                'calculationKind' => CalculationKind::SemesterAverage,
                'formula' => GradeFormula::Average,
                'averageFormula' => FinalMediaPolicy::FINAL_RECOVERY_SEMESTER_AVERAGES_FORMULA,
                'weightFinalRecovery' => null,
                'weightFinalMedia' => null,
                'grade' => 7.0,
            ],
        ));
        self::assertSame(5.0, $rfSemesters->finalMedia);
        self::assertSame(5.6, $rfSemesters->recFinal);

        // Variante 3b: Medias dos Semestres com semRecPartial1 > semAverage1 aplica max() tambem na RF
        // max(3.0, 5.0)=5.0, sem2=5.0 -> finalMedia=5.0; RF=(5.0 + 5.0 + 8.0)/3 = 6.0
        $rfSemestersWithPartialRec = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::SemesterAverage,
            formula: GradeFormula::Average,
            semAverage1: 3.0,
            semAverage2: 5.0,
            semRecPartial1: 5.0,
            semRecPartial2: null,
            approvationMedia: 6.0,
            hasFinalRecovery: true,
            finalRecovery: [
                'calculationKind' => CalculationKind::SemesterAverage,
                'formula' => GradeFormula::Average,
                'averageFormula' => FinalMediaPolicy::FINAL_RECOVERY_SEMESTER_AVERAGES_FORMULA,
                'weightFinalRecovery' => null,
                'weightFinalMedia' => null,
                'grade' => 8.0,
            ],
        ));
        self::assertSame(5.0, $rfSemestersWithPartialRec->finalMedia);
        self::assertSame(6.0, $rfSemestersWithPartialRec->recFinal);

        // Variante 3c: RF Media Semestral com averageFormula = 'Média Anual' usa [$finalMedia, $rfGrade]
        // finalMedia=(4.0 + 5.0)/2=4.5; RF=(4.5 + 7.5)/2 = 6.0
        $rfAnnualAverage = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::SemesterAverage,
            formula: GradeFormula::Average,
            semAverage1: 4.0,
            semAverage2: 5.0,
            approvationMedia: 6.0,
            hasFinalRecovery: true,
            finalRecovery: [
                'calculationKind' => CalculationKind::SemesterAverage,
                'formula' => GradeFormula::Average,
                'averageFormula' => 'Média Anual',
                'weightFinalRecovery' => null,
                'weightFinalMedia' => null,
                'grade' => 7.5,
            ],
        ));
        self::assertSame(4.5, $rfAnnualAverage->finalMedia);
        self::assertSame(6.0, $rfAnnualAverage->recFinal);

        // Variante 3d: RF Other com averageFormula = 'Médias dos Semestres' ignora averageFormula e usa [$finalMedia, $rfGrade]
        // finalMedia=(4.0 + 5.0)/2=4.5; RF=(4.5 + 7.5)/2 = 6.0 (e nao (1.0 + 2.0 + 7.5)/3 = 3.5)
        $rfOtherIgnoresSemesterFormula = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Other,
            formula: GradeFormula::Average,
            unitGrades: [4.0, 5.0],
            semAverage1: 1.0,
            semAverage2: 2.0,
            approvationMedia: 6.0,
            hasFinalRecovery: true,
            finalRecovery: [
                'calculationKind' => CalculationKind::Other,
                'formula' => GradeFormula::Average,
                'averageFormula' => FinalMediaPolicy::FINAL_RECOVERY_SEMESTER_AVERAGES_FORMULA,
                'weightFinalRecovery' => null,
                'weightFinalMedia' => null,
                'grade' => 7.5,
            ],
        ));
        self::assertSame(4.5, $rfOtherIgnoresSemesterFormula->finalMedia);
        self::assertSame(6.0, $rfOtherIgnoresSemesterFormula->recFinal);
    }

    public function testFinalRecoveryNullGradeWithoutRfUnityAndZeroWeightsDivisionByZero(): void
    {
        // Nota de RF nula conta como 0 -> (4.5 + 0) / 2 = 2.25 -> floor 2.2
        $nullRfGrade = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Other,
            formula: GradeFormula::Average,
            unitGrades: [4.0, 5.0],
            approvationMedia: 6.0,
            hasFinalRecovery: true,
            finalRecovery: [
                'calculationKind' => CalculationKind::Other,
                'formula' => GradeFormula::Average,
                'averageFormula' => null,
                'weightFinalRecovery' => null,
                'weightFinalMedia' => null,
                'grade' => null,
            ],
        ));
        self::assertSame(4.5, $nullRfGrade->finalMedia);
        self::assertSame(2.2, $nullRfGrade->recFinal);

        // has_final_recovery = true sem unidade RF -> legado cai em OP_SUM com [$finalMedia, null]
        $missingRfUnity = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Other,
            formula: GradeFormula::Average,
            unitGrades: [4.0, 5.0],
            approvationMedia: 6.0,
            hasFinalRecovery: true,
            finalRecovery: null,
        ));
        self::assertSame(4.5, $missingRfUnity->finalMedia);
        self::assertSame(4.5, $missingRfUnity->recFinal);

        // RF por Peso com pesos 0/0 -> preserva DivisionByZeroError
        $this->expectException(DivisionByZeroError::class);
        $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Other,
            formula: GradeFormula::Average,
            unitGrades: [4.0, 5.0],
            approvationMedia: 6.0,
            hasFinalRecovery: true,
            finalRecovery: [
                'calculationKind' => CalculationKind::Weighted,
                'formula' => GradeFormula::WeightedAverage,
                'averageFormula' => null,
                'weightFinalRecovery' => 0,
                'weightFinalMedia' => 0,
                'grade' => 7.0,
            ],
        ));
    }

    public function testAbsenceOfUnitSpecsSkipsPartialRecoveryLikeActionSaveGradesRelease(): void
    {
        // Quando unitSpecs === null ($gradesStudent omitido em actionSaveGradesRelease),
        // recuperacao parcial e ignorada e o calculo usa diretamente unitGrades.
        $result = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Weighted,
            formula: GradeFormula::WeightedAverage,
            unitGrades: [3.0, 7.0],
            unitSpecs: null,
            ruleUnitWeights: [1.0, 1.0],
            partialRecoveryGrades: [1 => 9.0],
        ));

        self::assertSame(5.0, $result->finalMedia);
    }

    public function testMissingRfUnityShouldNotSilentlyFallbackToSumAfterProductDecision(): void
    {
        $this->markTestIncomplete('Bug: R2-GRADES-08');

        $result = $this->policy->calculate($this->makeInput(
            calculationKind: CalculationKind::Other,
            formula: GradeFormula::Average,
            unitGrades: [4.0, 5.0],
            approvationMedia: 6.0,
            hasFinalRecovery: true,
            finalRecovery: null,
        ));
        self::assertNull($result->recFinal);
    }

    /**
     * @param list<float|int|string|null> $unitGrades
     * @param ?list<array{semester: ?int, weight: float|int|string|null, partialRecoveryOrder: ?int}> $unitSpecs
     * @param list<float|int|string|null> $ruleUnitWeights
     * @param array<int, float|int|string|null> $partialRecoveryGrades
     * @param ?array{
     *     calculationKind: CalculationKind,
     *     formula: GradeFormula,
     *     averageFormula: ?string,
     *     weightFinalRecovery: float|int|string|null,
     *     weightFinalMedia: float|int|string|null,
     *     grade: float|int|string|null
     * } $finalRecovery
     */
    private function makeInput(
        CalculationKind $calculationKind,
        GradeFormula $formula,
        array $unitGrades = [],
        ?array $unitSpecs = null,
        array $ruleUnitWeights = [],
        array $partialRecoveryGrades = [],
        float|int|string|null $semAverage1 = null,
        float|int|string|null $semAverage2 = null,
        float|int|string|null $semRecPartial1 = null,
        float|int|string|null $semRecPartial2 = null,
        float $approvationMedia = 6.0,
        bool $hasFinalRecovery = false,
        ?array $finalRecovery = null
    ): FinalMediaInput {
        return new FinalMediaInput(
            calculationKind: $calculationKind,
            formula: $formula,
            unitGrades: $unitGrades,
            unitSpecs: $unitSpecs,
            ruleUnitWeights: $ruleUnitWeights,
            partialRecoveryGrades: $partialRecoveryGrades,
            semAverage1: $semAverage1,
            semAverage2: $semAverage2,
            semRecPartial1: $semRecPartial1,
            semRecPartial2: $semRecPartial2,
            approvationMedia: $approvationMedia,
            hasFinalRecovery: $hasFinalRecovery,
            finalRecovery: $finalRecovery,
        );
    }
}
