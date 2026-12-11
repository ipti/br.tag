<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Classroom\Domain\AssistanceType;

final class AssistanceTypeTest extends TestCase
{
    #[DataProvider('flagsProvider')]
    public function testFromFlagsKeepsTheLegacyPrecedence(bool $aee, bool $complementary, bool $schooling, ?int $expected): void
    {
        $type = AssistanceType::fromFlags($aee, $complementary, $schooling);

        self::assertSame($expected, $type?->value);
    }

    /**
     * @return iterable<string, array{bool, bool, bool, int|null}>
     */
    public static function flagsProvider(): iterable
    {
        yield 'nothing marked gives null' => [false, false, false, null];
        yield 'only schooling' => [false, false, true, 0];
        yield 'only complementary' => [false, true, false, 4];
        yield 'only aee' => [true, false, false, 5];
        yield 'complementary wins over schooling' => [false, true, true, 4];
        yield 'aee wins over schooling' => [true, false, true, 5];
        yield 'aee wins over complementary' => [true, true, false, 5];
        yield 'aee wins over everything' => [true, true, true, 5];
    }

    public function testEnumValuesMatchTheStoredColumn(): void
    {
        self::assertSame(0, AssistanceType::Schooling->value);
        self::assertSame(4, AssistanceType::Complementary->value);
        self::assertSame(5, AssistanceType::Aee->value);
    }
}
