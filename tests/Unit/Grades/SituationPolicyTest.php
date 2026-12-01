<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Grades;

use ChageStudentStatusByGradeUsecase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Grades\Domain\Situation;
use Tag\Grades\Domain\SituationPolicy;

use function class_exists;
use function dirname;

final class SituationPolicyTest extends TestCase
{
    private SituationPolicy $policy;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        if (!class_exists(ChageStudentStatusByGradeUsecase::class, false)) {
            require_once dirname(__DIR__, 3) . '/app/modules/grades/usecases/ChageStudentStatusByGradeUsecase.php';
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new SituationPolicy();
    }

    #[DataProvider('decisionProvider')]
    public function testDecidesSituationForAllBranchesAndBoundaries(
        float $finalMedia,
        float $approvationMedia,
        ?float $frequency,
        bool $hasFinalRecovery,
        ?float $recFinal,
        float $finalRecoverMedia,
        Situation $expected
    ): void {
        self::assertSame(
            $expected,
            $this->policy->decide(
                $finalMedia,
                $approvationMedia,
                $frequency,
                $hasFinalRecovery,
                $recFinal,
                $finalRecoverMedia
            )
        );
    }

    /**
     * @return iterable<string, array{float, float, ?float, bool, ?float, float, Situation}>
     */
    public static function decisionProvider(): iterable
    {
        yield 'approved above media and 100% frequency' => [8.0, 6.0, 100.0, false, null, 5.0, Situation::Approved];
        yield 'approved at exact media boundary' => [6.0, 6.0, 100.0, false, null, 5.0, Situation::Approved];
        yield 'approved at exact frequency boundary 75%' => [6.0, 6.0, 75.0, false, null, 5.0, Situation::Approved];
        yield 'approved above frequency boundary 76%' => [6.0, 6.0, 76.0, false, null, 5.0, Situation::Approved];
        yield 'disapproved below frequency boundary 74%' => [9.0, 6.0, 74.0, true, 10.0, 5.0, Situation::Disapproved];
        yield 'disapproved at 0.0% frequency in pure policy' => [9.0, 6.0, 0.0, true, 10.0, 5.0, Situation::Disapproved];
        yield 'approved when frequency is null (no frequency)' => [6.0, 6.0, null, false, null, 5.0, Situation::Approved];
        yield 'disapproved below media without final recovery' => [5.9, 6.0, 100.0, false, null, 5.0, Situation::Disapproved];
        yield 'recovery when below media with final recovery and recFinal null' => [5.9, 6.0, 100.0, true, null, 5.0, Situation::Recovery];
        yield 'recovery when frequency is null and recFinal null' => [4.5, 6.0, null, true, null, 5.0, Situation::Recovery];
        yield 'approved on final recovery at exact boundary' => [4.5, 6.0, 75.0, true, 5.0, 5.0, Situation::Approved];
        yield 'approved on final recovery above boundary' => [4.5, 6.0, 100.0, true, 7.0, 5.0, Situation::Approved];
        yield 'disapproved on final recovery below boundary' => [4.5, 6.0, 100.0, true, 4.9, 5.0, Situation::Disapproved];
        yield 'recFinal 0.0 counts as informed and disapproves instead of recovery' => [4.5, 6.0, 100.0, true, 0.0, 5.0, Situation::Disapproved];
        yield 'recFinal 0.0 approves when finalRecoverMedia is 0.0' => [4.5, 6.0, 100.0, true, 0.0, 0.0, Situation::Approved];
        yield 'disapproved with frequency 74% even with final recovery available' => [4.5, 6.0, 74.0, true, null, 5.0, Situation::Disapproved];
    }

    /**
     * Caracterizacao do adaptador legado na fachada:
     * `int 0` e `float 0.0` (e `null`) sao tratados como "sem frequencia" (`== null`),
     * enquanto string `'0'` reprova (`'0' == null` e falso no PHP 8.3).
     */
    #[DataProvider('legacyFrequencyQuirkProvider')]
    public function testFacadePreservesLegacyZeroFrequencyQuirk(
        int|float|string|null $frequency,
        ?float $expectedNormalized,
        string $expectedSituation
    ): void {
        self::assertSame($expectedNormalized, ChageStudentStatusByGradeUsecase::normalizeLegacyFrequency($frequency));
        self::assertSame(
            $expectedSituation,
            ChageStudentStatusByGradeUsecase::decideSituationFromLegacyValues(8.0, 6.0, $frequency, false, null, 5.0)
        );
    }

    /**
     * @return iterable<string, array{int|float|string|null, ?float, string}>
     */
    public static function legacyFrequencyQuirkProvider(): iterable
    {
        yield 'null frequency -> approved' => [null, null, 'APROVADO'];
        yield 'int 0 -> treated as null (approved)' => [0, null, 'APROVADO'];
        yield 'float 0.0 -> treated as null (approved)' => [0.0, null, 'APROVADO'];
        yield 'empty string -> treated as null (approved)' => ['', null, 'APROVADO'];
        yield 'string "0" -> 0.0 (disapproved)' => ['0', 0.0, 'REPROVADO'];
        yield 'string "74" -> 74.0 (disapproved)' => ['74', 74.0, 'REPROVADO'];
        yield 'string "75" -> 75.0 (approved)' => ['75', 75.0, 'APROVADO'];
        yield 'float 100.0 -> 100.0 (approved)' => [100.0, 100.0, 'APROVADO'];
    }

    public function testFacadeHandlesNumericStringsAndNullThresholdsFromActiveRecord(): void
    {
        // ActiveRecord com emulatePrepare retorna colunas float como string numerica
        self::assertSame(
            'APROVADO',
            ChageStudentStatusByGradeUsecase::decideSituationFromLegacyValues('6.0', '6', '75', '0', null, '5')
        );
        self::assertSame(
            'RECUPERAÇÃO',
            ChageStudentStatusByGradeUsecase::decideSituationFromLegacyValues('4.5', '6', '80', '1', '', '5')
        );
        self::assertSame(
            'REPROVADO',
            ChageStudentStatusByGradeUsecase::decideSituationFromLegacyValues('4.5', '6', '80', '1', '0', '5')
        );
        self::assertSame(
            'APROVADO',
            ChageStudentStatusByGradeUsecase::decideSituationFromLegacyValues('4.5', '6', '80', '1', '5.0', '5')
        );
        // approvation_media e final_recover_media nulos no banco: no PHP, `$x >= null` e sempre true
        // (inclusive para notas negativas); o adaptador converte threshold nulo para -INF.
        self::assertSame(
            'APROVADO',
            ChageStudentStatusByGradeUsecase::decideSituationFromLegacyValues(0.0, null, 100.0, false, null, null)
        );
        self::assertSame(
            'APROVADO',
            ChageStudentStatusByGradeUsecase::decideSituationFromLegacyValues(-1.0, null, 100.0, false, null, null)
        );
        self::assertSame(
            'APROVADO',
            ChageStudentStatusByGradeUsecase::decideSituationFromLegacyValues(4.0, 6.0, 100.0, true, -1.0, null)
        );
    }

    public function testFacadeShouldDisapproveOnZeroNumericFrequencyAfterProductDecision(): void
    {
        $this->markTestIncomplete('Bug: R2-GRADES-08');

        self::assertSame(
            'REPROVADO',
            ChageStudentStatusByGradeUsecase::decideSituationFromLegacyValues(8.0, 6.0, 0, false, null, 5.0)
        );
        self::assertSame(
            'REPROVADO',
            ChageStudentStatusByGradeUsecase::decideSituationFromLegacyValues(8.0, 6.0, 0.0, false, null, 5.0)
        );
    }
}
