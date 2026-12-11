<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Classroom\Domain\ComplementaryActivitySlots;

use function array_slice;

final class ComplementaryActivitySlotsTest extends TestCase
{
    private const array ACTIVITIES = ['10101', '10102', '10103', '10999', '11001', '11002'];

    /**
     * @return iterable<string, array{int}>
     */
    public static function countProvider(): iterable
    {
        foreach ([0, 1, 2, 3, 4, 5, 6] as $count) {
            yield "{$count} activities" => [$count];
        }
    }

    #[DataProvider('countProvider')]
    public function testFillsTheFirstSlotsAndLeavesTheRestNull(int $count): void
    {
        $slots = ComplementaryActivitySlots::distribute(array_slice(self::ACTIVITIES, 0, $count));

        self::assertSame([1, 2, 3, 4, 5, 6], array_keys($slots));
        for ($slot = 1; $slot <= 6; ++$slot) {
            self::assertSame($slot <= $count ? self::ACTIVITIES[$slot - 1] : null, $slots[$slot], "slot {$slot}");
        }
    }

    public function testMoreThanSixActivitiesAreDiscarded(): void
    {
        $slots = ComplementaryActivitySlots::distribute([...self::ACTIVITIES, '99999', '88888']);

        self::assertCount(6, $slots);
        self::assertSame('11002', $slots[6]);
    }

    public function testNullEntriesStayNullAndValuesAreKeptRaw(): void
    {
        $slots = ComplementaryActivitySlots::distribute([null, 7, 'x']);

        self::assertNull($slots[1]);
        self::assertSame(7, $slots[2]);
        self::assertSame('x', $slots[3]);
    }
}
