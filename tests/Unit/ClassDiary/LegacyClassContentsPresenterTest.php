<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\ClassDiary;

use PHPUnit\Framework\TestCase;
use Tag\ClassDiary\Application\GetDayClassContentsResult;
use Tag\ClassDiary\Application\GetMonthClassContentsResult;
use Tag\ClassDiary\Application\LegacyClassContentsPresenter;

use function array_keys;

/**
 * Testes unitarios do `LegacyClassContentsPresenter`: valida ordem de chaves e tipos
 * contra os formatos legados dos snapshots do golden master R4-CLASSDIARY-09.
 */
final class LegacyClassContentsPresenterTest extends TestCase
{
    private LegacyClassContentsPresenter $presenter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->presenter = new LegacyClassContentsPresenter();
    }

    public function testToMonthArrayMatchesLegacyKeyOrderAndErrorShape(): void
    {
        $result = GetMonthClassContentsResult::ok(
            classContents: [
                10 => [
                    'available' => true,
                    'diary' => 'Diario',
                    'students' => [[['id' => 1, 'name' => 'ALUNO 01', 'diary' => '']]],
                    'contents' => [101],
                ],
            ],
            courseClasses: [['id' => 101, 'cpname' => 'PLANO']],
            isMinorEducation: true,
            totalClasses: 2,
            totalClassContents: 1,
        );

        $array = $this->presenter->toMonthArray($result);
        self::assertSame(
            ['valid', 'classContents', 'courseClasses', 'isMinorEducation', 'totalClasses', 'totalClassContents'],
            array_keys($array),
        );
        self::assertTrue($array['valid']);
        self::assertSame(2, $array['totalClasses']);
        self::assertSame(1, $array['totalClassContents']);

        $err = $this->presenter->toMonthArray(GetMonthClassContentsResult::error('Sem aula'));
        self::assertSame(['valid' => false, 'error' => 'Sem aula'], $err);
    }

    public function testToDayArrayMatchesLegacyKeyOrderAndEmptyCourseClasses(): void
    {
        $array = $this->presenter->toDayArray(GetDayClassContentsResult::ok([], [101]));
        self::assertSame(['valid', 'courseClasses', 'classContents'], array_keys($array));
        self::assertTrue($array['valid']);
        self::assertSame([], $array['courseClasses']);
        self::assertSame([101], $array['classContents']);

        $err = $this->presenter->toDayArray(GetDayClassContentsResult::error('Sem dias letivos'));
        self::assertSame(['valid' => false, 'error' => 'Sem dias letivos'], $err);
    }
}
