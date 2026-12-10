<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\ClassDiary\Application;

use PHPUnit\Framework\TestCase;
use Tag\ClassDiary\Application\ListClassDaysInput;
use Tag\ClassDiary\Application\ListClassDaysService;
use Tag\ClassDiary\Infrastructure\Yii\CalendarRepository;
use Tag\ClassDiary\Infrastructure\Yii\FrequencyRepository;
use Tag\Shared\Auth\UserContext;

final class ListClassDaysServiceTest extends TestCase
{
    public function testTitularInstructorFiltersNonSubstituteAndDeduplicatesDays(): void
    {
        $calendarRepo = $this->fakeCalendarRepo(isMinor: false, disciplineName: 'Matemática');
        $frequencyRepo = new class () extends FrequencyRepository {
            public ?bool $capturedSubstituteFilter = null;

            public function isSubstituteInstructor(int $userId, int $classroomId): bool
            {
                return false;
            }

            public function findSchedulesForMonth(
                int $classroomId,
                int $year,
                int $month,
                ?int $disciplineId,
                bool $isMinor,
                ?bool $substituteFilter,
            ): array {
                $this->capturedSubstituteFilter = $substituteFilter;

                return [
                    ['id' => 1, 'day' => 5, 'month' => 3, 'year' => 2020, 'weekDay' => 4, 'schedule' => 1],
                    ['id' => 2, 'day' => 5, 'month' => 3, 'year' => 2020, 'weekDay' => 4, 'schedule' => 2],
                    ['id' => 3, 'day' => 10, 'month' => 3, 'year' => 2020, 'weekDay' => 2, 'schedule' => 1],
                ];
            }
        };

        $service = new ListClassDaysService($calendarRepo, $frequencyRepo);
        $result = $service->handle(
            ListClassDaysInput::fromArray([
                'classroom' => '20',
                'year' => '2020',
                'month' => '3',
                'discipline' => '3',
            ]),
            new UserContext(7, false, '99040601', 2020, ['instructor'], []),
        );

        self::assertFalse($frequencyRepo->capturedSubstituteFilter);
        self::assertTrue($result['valid']);
        self::assertSame(
            [
                ['day' => 5, 'date' => '05/03/2020', 'week_day' => 'Quinta-feira'],
                ['day' => 10, 'date' => '10/03/2020', 'week_day' => 'Terça-feira'],
            ],
            $result['scheduleDays'],
        );
        self::assertSame('20', $result['classroomFk']);
        self::assertSame('19', $result['stageFk']);
        self::assertSame('3', $result['disciplineFk']);
        self::assertSame('Matemática', $result['disciplineName']);
        self::assertSame('TURMA 6 ANO', $result['classroomName']);
    }

    public function testSubstituteInstructorPassesTrueSubstituteFilter(): void
    {
        $calendarRepo = $this->fakeCalendarRepo(isMinor: false, disciplineName: 'Matemática');
        $frequencyRepo = new class () extends FrequencyRepository {
            public ?bool $capturedSubstituteFilter = null;

            public function isSubstituteInstructor(int $userId, int $classroomId): bool
            {
                return true;
            }

            public function findSchedulesForMonth(
                int $classroomId,
                int $year,
                int $month,
                ?int $disciplineId,
                bool $isMinor,
                ?bool $substituteFilter,
            ): array {
                $this->capturedSubstituteFilter = $substituteFilter;

                return [
                    ['id' => 9, 'day' => 11, 'month' => 3, 'year' => 2020, 'weekDay' => 3, 'schedule' => 1],
                ];
            }
        };

        $service = new ListClassDaysService($calendarRepo, $frequencyRepo);
        $result = $service->handle(
            ListClassDaysInput::fromArray([
                'classroom' => '20',
                'year' => '2020',
                'month' => '3',
                'discipline' => '3',
            ]),
            new UserContext(99, false, '99040601', 2020, ['instructor'], []),
        );

        self::assertTrue($frequencyRepo->capturedSubstituteFilter);
        self::assertTrue($result['valid']);
        self::assertSame([['day' => 11, 'date' => '11/03/2020', 'week_day' => 'Quarta-feira']], $result['scheduleDays']);
    }

    public function testAdminPassesNullSubstituteFilterAndMinorEmptyDisciplineYieldsNullName(): void
    {
        $calendarRepo = $this->fakeCalendarRepo(isMinor: true, disciplineName: null);
        $frequencyRepo = new class () extends FrequencyRepository {
            public bool $called = false;
            public ?bool $capturedSubstituteFilter = true;

            public function findSchedulesForMonth(
                int $classroomId,
                int $year,
                int $month,
                ?int $disciplineId,
                bool $isMinor,
                ?bool $substituteFilter,
            ): array {
                $this->called = true;
                $this->capturedSubstituteFilter = $substituteFilter;

                return [
                    ['id' => 1, 'day' => 10, 'month' => 3, 'year' => 2020, 'weekDay' => 2, 'schedule' => 1],
                ];
            }
        };

        $service = new ListClassDaysService($calendarRepo, $frequencyRepo);
        $result = $service->handle(
            ListClassDaysInput::fromArray([
                'classroom' => '10',
                'year' => '2020',
                'month' => '3',
                'discipline' => '',
            ]),
            new UserContext(1, false, '99040601', 2020, ['admin'], []),
        );

        self::assertTrue($frequencyRepo->called);
        self::assertNull($frequencyRepo->capturedSubstituteFilter);
        self::assertTrue($result['valid']);
        self::assertSame('', $result['disciplineFk']);
        self::assertNull($result['disciplineName']);
    }

    public function testNoSchedulesReturnsStageSpecificErrorMessage(): void
    {
        $emptyFreqRepo = new class () extends FrequencyRepository {
            public function findSchedulesForMonth(
                int $classroomId,
                int $year,
                int $month,
                ?int $disciplineId,
                bool $isMinor,
                ?bool $substituteFilter,
            ): array {
                return [];
            }
        };

        $majorService = new ListClassDaysService($this->fakeCalendarRepo(false, 'Matemática'), $emptyFreqRepo);
        $majorResult = $majorService->handle(
            ListClassDaysInput::fromArray(['classroom' => '20', 'year' => '2020', 'month' => '8', 'discipline' => '3']),
            new UserContext(1, false, '99040601', 2020, ['admin'], []),
        );
        self::assertFalse($majorResult['valid']);
        self::assertSame('Mês/Ano e Disciplina sem aula no Quadro de Horário.', $majorResult['error']);

        $minorService = new ListClassDaysService($this->fakeCalendarRepo(true, null), $emptyFreqRepo);
        $minorResult = $minorService->handle(
            ListClassDaysInput::fromArray(['classroom' => '10', 'year' => '2020', 'month' => '8', 'discipline' => '']),
            new UserContext(1, false, '99040601', 2020, ['admin'], []),
        );
        self::assertFalse($minorResult['valid']);
        self::assertSame('Mês/Ano  sem aula no Quadro de Horário.', $minorResult['error']);
    }

    public function testMissingClassroomReturnsError(): void
    {
        $calendarRepo = new class () extends CalendarRepository {
            public function findClassroomNavigationInfo(int $classroomId): ?array
            {
                return null;
            }
        };
        $service = new ListClassDaysService($calendarRepo, new class () extends FrequencyRepository {
        });
        $result = $service->handle(
            ListClassDaysInput::fromArray(['classroom' => '999', 'year' => '2020', 'month' => '3', 'discipline' => '3']),
            new UserContext(1, false, '99040601', 2020, ['admin'], []),
        );

        self::assertFalse($result['valid']);
        self::assertSame('Mês/Ano e Disciplina sem aula no Quadro de Horário.', $result['error']);
    }

    private function fakeCalendarRepo(bool $isMinor, ?string $disciplineName): CalendarRepository
    {
        return new class ($isMinor, $disciplineName) extends CalendarRepository {
            public function __construct(
                private readonly bool $isMinor,
                private readonly ?string $disciplineName,
            ) {
            }

            public function findClassroomNavigationInfo(int $classroomId): ?array
            {
                return [
                    'id' => $classroomId,
                    'name' => $this->isMinor ? 'TURMA 1 ANO' : 'TURMA 6 ANO',
                    'stageFk' => $this->isMinor ? '14' : '19',
                    'isMinor' => $this->isMinor,
                ];
            }

            public function findDisciplineName(int $disciplineId): ?string
            {
                return $this->disciplineName;
            }
        };
    }
}
