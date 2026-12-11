<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Classroom\Domain\AssistanceType;
use Tag\Classroom\Domain\DisciplineColumns;

use function array_values;
use function count;

final class DisciplineColumnsTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string}>
     */
    public static function columnProvider(): iterable
    {
        $expected = [
            1 => 'discipline_chemistry',
            2 => 'discipline_physics',
            3 => 'discipline_mathematics',
            4 => 'discipline_biology',
            5 => 'discipline_science',
            6 => 'discipline_language_portuguese_literature',
            7 => 'discipline_foreign_language_english',
            8 => 'discipline_foreign_language_spanish',
            9 => 'discipline_foreign_language_other',
            10 => 'discipline_arts',
            11 => 'discipline_physical_education',
            12 => 'discipline_history',
            13 => 'discipline_geography',
            14 => 'discipline_philosophy',
            16 => 'discipline_informatics',
            17 => 'discipline_professional_disciplines',
            20 => 'discipline_special_education_and_inclusive_practices',
            21 => 'discipline_sociocultural_diversity',
            23 => 'discipline_libras',
            25 => 'discipline_pedagogical',
            26 => 'discipline_religious',
            27 => 'discipline_native_language',
            28 => 'discipline_social_study',
            29 => 'discipline_sociology',
            30 => 'discipline_foreign_language_franch',
            99 => 'discipline_others',
        ];

        foreach ($expected as $id => $column) {
            yield "discipline {$id}" => [$id, $column];
        }
    }

    #[DataProvider('columnProvider')]
    public function testEachDisciplineIdFeedsItsOwnColumn(int $disciplineId, string $column): void
    {
        $columns = DisciplineColumns::resolve([$disciplineId => 2], null, 14);

        self::assertSame(2, $columns[$column]);
        foreach ($columns as $other => $value) {
            if ($other !== $column) {
                self::assertSame(0, $value, "{$other} deve ficar 0 quando só {$column} foi enviado");
            }
        }
    }

    public function testThereAreTwentySixColumns(): void
    {
        self::assertCount(26, DisciplineColumns::resolve([], null, null));
        self::assertCount(26, array_values(DisciplineColumns::COLUMN_BY_DISCIPLINE_ID));
        self::assertSame(26, count(DisciplineColumns::COLUMN_BY_DISCIPLINE_ID));
    }

    public function testMissingOrNullDisciplineBecomesZero(): void
    {
        $columns = DisciplineColumns::resolve([3 => null, 6 => 1], null, 14);

        self::assertSame(0, $columns['discipline_mathematics']);
        self::assertSame(1, $columns['discipline_language_portuguese_literature']);
        self::assertSame(0, $columns['discipline_arts']);
    }

    /**
     * @return iterable<string, array{int|null}>
     */
    public static function nullingStageProvider(): iterable
    {
        yield 'creche' => [1];
        yield 'pre-escola' => [2];
        yield 'unificada' => [3];
        yield 'eja projovem' => [65];
    }

    #[DataProvider('nullingStageProvider')]
    public function testNullingStagesLeaveEveryColumnNull(?int $stage): void
    {
        $columns = DisciplineColumns::resolve([3 => 2, 6 => 1], null, $stage);

        self::assertCount(26, $columns);
        foreach ($columns as $column => $value) {
            self::assertNull($value, $column);
        }
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function regularStageProvider(): iterable
    {
        yield 'stage 0' => [0];
        yield 'stage 4' => [4];
        yield 'stage 14' => [14];
        yield 'stage 64' => [64];
        yield 'stage 66' => [66];
    }

    #[DataProvider('regularStageProvider')]
    public function testStagesAroundTheBoundariesKeepTheValues(int $stage): void
    {
        $columns = DisciplineColumns::resolve([3 => 2], null, $stage);

        self::assertSame(2, $columns['discipline_mathematics']);
        self::assertSame(0, $columns['discipline_arts']);
    }

    public function testComplementaryAndAeeTypesLeaveEveryColumnNull(): void
    {
        foreach ([AssistanceType::Complementary, AssistanceType::Aee] as $type) {
            foreach (DisciplineColumns::resolve([3 => 2], $type, 14) as $column => $value) {
                self::assertNull($value, $column);
            }
        }
    }

    public function testSchoolingTypeKeepsTheValues(): void
    {
        $columns = DisciplineColumns::resolve([3 => 2], AssistanceType::Schooling, 14);

        self::assertSame(2, $columns['discipline_mathematics']);
    }

    public function testNullTypeAndNullStageNeverNullTheColumns(): void
    {
        // É o que o cadastro faz (defeito preservado, issue #1440): sem tipo nem etapa, a regra de nulificar não vale.
        $columns = DisciplineColumns::resolve([3 => 2], null, null);

        self::assertSame(2, $columns['discipline_mathematics']);
        self::assertSame(0, $columns['discipline_arts']);
    }

    public function testRawValuesAreCoercedToIntegers(): void
    {
        $columns = DisciplineColumns::resolve([1 => '2', 2 => true, 3 => false, 4 => 'abc', 5 => [1], 6 => 1.5], null, null);

        self::assertSame(2, $columns['discipline_chemistry']);
        self::assertSame(1, $columns['discipline_physics']);
        self::assertSame(0, $columns['discipline_mathematics']);
        self::assertSame(0, $columns['discipline_biology']);
        self::assertSame(0, $columns['discipline_science']);
        self::assertSame(0, $columns['discipline_language_portuguese_literature']);
    }
}
