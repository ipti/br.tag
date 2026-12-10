<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\ClassDiary;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\ClassDiary\Domain\ClassContentPlan;

/**
 * Testes unitarios puros de `ClassContentPlan`.
 */
final class ClassContentPlanTest extends TestCase
{
    /**
     * @param list<int> $requested
     * @param list<int> $alreadyLinked
     * @param list<int> $expected
     */
    #[DataProvider('providePlans')]
    public function testResolveCourseClassIdsToInsert(
        array $requested,
        array $alreadyLinked,
        bool $skipAlreadyLinked,
        array $expected,
    ): void {
        $plan = new ClassContentPlan();

        self::assertSame(
            $expected,
            $plan->resolveCourseClassIdsToInsert($requested, $alreadyLinked, $skipAlreadyLinked),
        );
    }

    /**
     * @return iterable<string, array{list<int>, list<int>, bool, list<int>}>
     */
    public static function providePlans(): iterable
    {
        yield 'mes_sem_vinculos_previos' => [
            [10, 20, 30],
            [],
            true,
            [10, 20, 30],
        ];

        yield 'mes_pula_ja_vinculados_de_qualquer_dono' => [
            [10, 20, 30],
            [20],
            true,
            [10, 30],
        ];

        yield 'mes_deduplica_dentro_do_mesmo_lote' => [
            [10, 10, 20, 10],
            [],
            true,
            [10, 20],
        ];

        yield 'mes_lista_vazia' => [
            [],
            [10],
            true,
            [],
        ];

        yield 'dia_preserva_duplicatas_e_ja_vinculados' => [
            [10, 10, 20],
            [10],
            false,
            [10, 10, 20],
        ];
    }
}
