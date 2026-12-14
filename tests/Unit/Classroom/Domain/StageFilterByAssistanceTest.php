<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Classroom\Domain\StageFilterByAssistance;

use function array_diff;
use function array_values;
use function range;

final class StageFilterByAssistanceTest extends TestCase
{
    /** Os ids do catálogo do golden master (1 a 77, com lacunas que não mudam a regra). */
    private const int CATALOG_FIRST = 1;

    private const int CATALOG_LAST = 77;

    /**
     * Cada tipo de atendimento (0 a 5) com o que as condições em texto do legado mantinham do catálogo 1 a 77.
     *
     * @return iterable<string, array{string, bool, list<int>}>
     */
    public static function typeProvider(): iterable
    {
        $catalog = range(self::CATALOG_FIRST, self::CATALOG_LAST);

        // tipo 0: sem condição.
        yield 'tipo 0' => ['0', false, $catalog];
        // tipo 1 (Mais Educação): `(id<4 || id>38) && id!=38 && id!=41 && id!=56`.
        yield 'tipo 1' => ['1', false, array_values(array_diff([...range(1, 3), ...range(39, 77)], [41, 56]))];
        // tipos 2 e 3: `id!=1 && id!=2 && id!=3 && id!=56`.
        yield 'tipo 2' => ['2', false, array_values(array_diff($catalog, [1, 2, 3, 56]))];
        yield 'tipo 3' => ['3', false, array_values(array_diff($catalog, [1, 2, 3, 56]))];
        // tipos 4 e 5: nenhuma etapa (StageEmpty).
        yield 'tipo 4' => ['4', true, []];
        yield 'tipo 5' => ['5', true, []];
    }

    /**
     * @param list<int> $expected
     */
    #[DataProvider('typeProvider')]
    public function testEachTypeKeepsTheSameSetOfStagesTheSqlConditionsKept(string $type, bool $none, array $expected): void
    {
        $filter = StageFilterByAssistance::forPosted($type);

        self::assertSame($none, $filter->isEmpty());
        self::assertSame($expected, $filter->allowedIds(range(self::CATALOG_FIRST, self::CATALOG_LAST)));
    }

    public function testTheOrderOfTheCatalogIsKept(): void
    {
        $filter = StageFilterByAssistance::forPosted('2');

        self::assertSame([77, 5, 4], $filter->allowedIds([77, 56, 5, 3, 4]));
    }

    public function testAnAbsentTypeListsEveryStageLikeTypeZero(): void
    {
        $filter = StageFilterByAssistance::forPosted(null);

        self::assertFalse($filter->isEmpty());
        self::assertSame(range(1, 77), $filter->allowedIds(range(1, 77)));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function otherValuesProvider(): iterable
    {
        yield 'texto' => ['abc'];
        yield 'vazio' => [''];
        yield 'lista' => [['1']];
        yield 'tipo 6' => ['6'];
        yield 'negativo' => ['-1'];
    }

    #[DataProvider('otherValuesProvider')]
    public function testAnyOtherValueOffersNoStage(mixed $assistanceType): void
    {
        $filter = StageFilterByAssistance::forPosted($assistanceType);

        self::assertTrue($filter->isEmpty());
        self::assertSame([], $filter->allowedIds(range(1, 77)));
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function maisEducacaoBoundaryProvider(): iterable
    {
        yield 'id 0' => [0, true];
        yield 'id 1' => [1, true];
        yield 'id 3' => [3, true];
        yield 'id 4' => [4, false];
        yield 'id 38' => [38, false];
        yield 'id 39' => [39, true];
        yield 'id 41' => [41, false];
        yield 'id 56' => [56, false];
        yield 'id 57' => [57, true];
    }

    #[DataProvider('maisEducacaoBoundaryProvider')]
    public function testMaisEducacaoBoundaries(int $stageId, bool $allowed): void
    {
        self::assertSame($allowed, StageFilterByAssistance::forPosted('1')->allows($stageId));
    }
}
