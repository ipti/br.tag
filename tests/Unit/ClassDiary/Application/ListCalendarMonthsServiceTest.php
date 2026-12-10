<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\ClassDiary\Application;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tag\ClassDiary\Application\ListCalendarMonthsInput;
use Tag\ClassDiary\Application\ListCalendarMonthsService;
use Tag\ClassDiary\Domain\MonthOption;
use Tag\ClassDiary\Infrastructure\Yii\CalendarRepository;

final class ListCalendarMonthsServiceTest extends TestCase
{
    public function testReturnsMonthsWhenClassroomHasCalendar(): void
    {
        $repo = new class () extends CalendarRepository {
            public function findClassroomCalendarRange(int $classroomId): ?array
            {
                return [
                    'startDate' => new DateTimeImmutable('2020-11-15'),
                    'endDate' => new DateTimeImmutable('2021-01-10'),
                ];
            }
        };

        $service = new ListCalendarMonthsService($repo);
        $result = $service->handle(ListCalendarMonthsInput::fromArray(['classroom' => '42']));

        self::assertTrue($result['valid']);
        self::assertNull($result['error']);
        self::assertEquals(
            [
                new MonthOption('2020-11', 'Novembro/2020'),
                new MonthOption('2020-12', 'Dezembro/2020'),
                new MonthOption('2021-1', 'Janeiro/2021'),
            ],
            $result['months'],
        );
    }

    public function testReturnsErrorWhenClassroomHasNoCalendar(): void
    {
        $repo = new class () extends CalendarRepository {
            public function findClassroomCalendarRange(int $classroomId): ?array
            {
                return null;
            }
        };

        $service = new ListCalendarMonthsService($repo);
        $result = $service->handle(ListCalendarMonthsInput::fromArray(['classroom' => '99']));

        self::assertFalse($result['valid']);
        self::assertSame([], $result['months']);
        self::assertSame(ListCalendarMonthsService::ERROR_NO_CALENDAR, $result['error']);
    }

    public function testInputFromArrayHandlesMissingOrNonNumericClassroom(): void
    {
        self::assertSame(0, ListCalendarMonthsInput::fromArray([])->classroomId);
        self::assertSame(0, ListCalendarMonthsInput::fromArray(['classroom' => 'abc'])->classroomId);
        self::assertSame(15, ListCalendarMonthsInput::fromArray(['classroom' => '15'])->classroomId);
    }
}
