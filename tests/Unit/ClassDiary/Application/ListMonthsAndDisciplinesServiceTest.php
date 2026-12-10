<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\ClassDiary\Application;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Tag\ClassDiary\Application\ListCalendarMonthsInput;
use Tag\ClassDiary\Application\ListCalendarMonthsService;
use Tag\ClassDiary\Application\ListMonthsAndDisciplinesService;
use Tag\ClassDiary\Infrastructure\Yii\CalendarRepository;
use Tag\ClassDiary\Infrastructure\Yii\DiaryClassroomRepository;
use Tag\Shared\Auth\UserContext;

final class ListMonthsAndDisciplinesServiceTest extends TestCase
{
    public function testInstructorInMajorStageReceivesTeachingMatrixDisciplines(): void
    {
        $calendarRepo = $this->fakeCalendarRepo(isMinor: false, hasCalendar: true);
        $classroomRepo = new class () extends DiaryClassroomRepository {
            public function findClassroomDisciplinesForInstructor(int $userId, int $classroomId): array
            {
                return [['id' => 3, 'name' => 'Matemática']];
            }

            public function findStageDisciplinesForYear(string $stageFk, int $year): array
            {
                return [
                    ['id' => 5, 'name' => 'Ciências'],
                    ['id' => 3, 'name' => 'Matemática'],
                ];
            }
        };

        $service = new ListMonthsAndDisciplinesService(
            new ListCalendarMonthsService($calendarRepo),
            $calendarRepo,
            $classroomRepo,
        );

        $result = $service->handle(
            ListCalendarMonthsInput::fromArray(['classroom' => '10']),
            new UserContext(7, false, '99040601', 2020, ['instructor'], []),
        );

        self::assertTrue($result['valid']);
        self::assertFalse($result['isMinor']);
        self::assertCount(2, $result['months']);
        self::assertSame([['id' => 3, 'name' => 'Matemática']], $result['disciplines']);
    }

    public function testNonInstructorInMajorStageReceivesStageCurricularMatrixDisciplines(): void
    {
        $calendarRepo = $this->fakeCalendarRepo(isMinor: false, hasCalendar: true);
        $classroomRepo = new class () extends DiaryClassroomRepository {
            public function findStageDisciplinesForYear(string $stageFk, int $year): array
            {
                return [
                    ['id' => 5, 'name' => 'Ciências'],
                    ['id' => 3, 'name' => 'Matemática'],
                ];
            }
        };

        $service = new ListMonthsAndDisciplinesService(
            new ListCalendarMonthsService($calendarRepo),
            $calendarRepo,
            $classroomRepo,
        );

        $result = $service->handle(
            ListCalendarMonthsInput::fromArray(['classroom' => '10']),
            new UserContext(1, false, '99040601', 2020, ['admin'], []),
        );

        self::assertTrue($result['valid']);
        self::assertFalse($result['isMinor']);
        self::assertSame(
            [
                ['id' => 5, 'name' => 'Ciências'],
                ['id' => 3, 'name' => 'Matemática'],
            ],
            $result['disciplines'],
        );
    }

    public function testMinorStageReturnsEmptyDisciplines(): void
    {
        $calendarRepo = $this->fakeCalendarRepo(isMinor: true, hasCalendar: true);
        $classroomRepo = new class () extends DiaryClassroomRepository {
            public function findClassroomDisciplinesForInstructor(int $userId, int $classroomId): array
            {
                self::fail('Nao deve consultar disciplinas para etapa menor');
            }
        };

        $service = new ListMonthsAndDisciplinesService(
            new ListCalendarMonthsService($calendarRepo),
            $calendarRepo,
            $classroomRepo,
        );

        $result = $service->handle(
            ListCalendarMonthsInput::fromArray(['classroom' => '10']),
            new UserContext(7, false, '99040601', 2020, ['instructor'], []),
        );

        self::assertTrue($result['valid']);
        self::assertTrue($result['isMinor']);
        self::assertSame([], $result['disciplines']);
    }

    public function testWithoutCalendarReturnsErrorAndPreservesIsMinor(): void
    {
        $calendarRepo = $this->fakeCalendarRepo(isMinor: true, hasCalendar: false);
        $classroomRepo = new class () extends DiaryClassroomRepository {
        };

        $service = new ListMonthsAndDisciplinesService(
            new ListCalendarMonthsService($calendarRepo),
            $calendarRepo,
            $classroomRepo,
        );

        $result = $service->handle(
            ListCalendarMonthsInput::fromArray(['classroom' => '10']),
            new UserContext(7, false, '99040601', 2020, ['instructor'], []),
        );

        self::assertFalse($result['valid']);
        self::assertTrue($result['isMinor']);
        self::assertSame(ListCalendarMonthsService::ERROR_NO_CALENDAR, $result['error']);
        self::assertSame([], $result['months']);
        self::assertSame([], $result['disciplines']);
    }

    private function fakeCalendarRepo(bool $isMinor, bool $hasCalendar): CalendarRepository
    {
        return new class ($isMinor, $hasCalendar) extends CalendarRepository {
            public function __construct(
                private readonly bool $isMinor,
                private readonly bool $hasCalendar,
            ) {
            }

            public function findClassroomCalendarRange(int $classroomId): ?array
            {
                if (!$this->hasCalendar) {
                    return null;
                }

                return [
                    'startDate' => new DateTimeImmutable('2020-02-01'),
                    'endDate' => new DateTimeImmutable('2020-03-31'),
                ];
            }

            public function findClassroomNavigationInfo(int $classroomId): ?array
            {
                return [
                    'id' => $classroomId,
                    'name' => 'Turma Teste',
                    'stageFk' => $this->isMinor ? '14' : '19',
                    'isMinor' => $this->isMinor,
                ];
            }
        };
    }
}
