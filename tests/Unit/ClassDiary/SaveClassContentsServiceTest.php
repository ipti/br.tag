<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\ClassDiary;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\ClassDiary\Application\CreateCourseClassInput;
use Tag\ClassDiary\Application\CreateCourseClassService;
use Tag\ClassDiary\Application\SaveClassContentsInput;
use Tag\ClassDiary\Application\SaveClassContentsService;
use Tag\ClassDiary\Domain\ClassContentPlan;
use Tag\ClassDiary\Infrastructure\Yii\ClassContentAuditLogger;
use Tag\ClassDiary\Infrastructure\Yii\ClassContentRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Throwable;

use function array_values;
use function count;

/**
 * Testes unitarios de `SaveClassContentsInput`, `CreateCourseClassService` e `SaveClassContentsService`.
 */
final class SaveClassContentsServiceTest extends TestCase
{
    private UserContext $teacherA;
    private UserContext $teacherB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->teacherA = new UserContext(
            userId: 10,
            isMachine: false,
            school: '99000001',
            year: 2020,
            roles: ['instructor'],
            scopes: [],
        );
        $this->teacherB = new UserContext(
            userId: 20,
            isMachine: false,
            school: '99000001',
            year: 2020,
            roles: ['instructor'],
            scopes: [],
        );
    }

    public function testMonthModeUpdatesDiariesPreservesOtherTeacherContentsAndSkipsMissingDay(): void
    {
        $repo = new InMemoryClassContentRepository();
        // Professor A (10) tem cc 101; Professor B (20) tem cc 201 na aula 11
        $repo->classContents = [
            ['scheduleId' => 11, 'courseClassId' => 101, 'ownerId' => 10],
            ['scheduleId' => 11, 'courseClassId' => 201, 'ownerId' => 20],
        ];
        $logger = new SpyClassContentAuditLogger();
        $tx = new FakeClassContentTransactionManager();
        $service = new SaveClassContentsService(
            $repo,
            new ClassContentPlan(),
            new CreateCourseClassService($repo),
            $logger,
            $tx,
        );

        // Professor B salva no mesmo dia: substitui apenas seus conteudos (201 -> 202),
        // nao apaga 101 do Professor A, pula 101 se ja vinculado e ignora dia 99 inexistente.
        $input = SaveClassContentsInput::fromMonthRequest([
            'classroom' => '1',
            'month' => '3',
            'year' => '2020',
            'discipline' => '',
            'classContents' => [
                [
                    'day' => 10,
                    'diary' => 'Resumo do dia',
                    'contents' => [101, 202, 202],
                    'students' => [
                        ['id' => 501, 'diary' => 'Participou'],
                        ['id' => 502, 'diary' => ''],
                    ],
                ],
                [
                    'day' => 99,
                    'diary' => 'Dia inexistente',
                ],
            ],
        ]);

        $result = $service->handle($input, $this->teacherB);

        self::assertSame(1, $result->daysProcessed);
        self::assertSame(1, $result->contentsDeleted);
        self::assertSame(1, $result->contentsInserted);
        self::assertTrue($result->logged);
        self::assertSame(1, $tx->commits);
        self::assertSame('Resumo do dia', $repo->scheduleDiaries[11]);
        self::assertSame('Participou', $repo->studentDiaries[11][501]);
        self::assertArrayNotHasKey(502, $repo->studentDiaries[11]);

        // Conteudo 101 do Professor A permanece intacto; 201 foi removido; 202 foi inserido uma unica vez
        $ids = array_map(static fn (array $r): int => $r['courseClassId'], $repo->classContents);
        self::assertSame([101, 202], $ids);
        self::assertCount(1, $logger->monthCalls);
    }

    public function testMonthModeHandlesDayWithoutContentsKeyWithoutWarning(): void
    {
        $repo = new InMemoryClassContentRepository();
        $service = new SaveClassContentsService(
            $repo,
            new ClassContentPlan(),
            new CreateCourseClassService($repo),
            new SpyClassContentAuditLogger(),
            new FakeClassContentTransactionManager(),
        );

        $input = SaveClassContentsInput::fromMonthRequest([
            'classroom' => '1',
            'month' => '3',
            'year' => '2020',
            'discipline' => '',
            'classContents' => [
                ['day' => 10, 'diary' => ''],
            ],
        ]);

        $result = $service->handle($input, $this->teacherA);
        self::assertSame(1, $result->daysProcessed);
        self::assertSame(0, $result->contentsInserted);
        self::assertNull($repo->scheduleDiaries[11]);
    }

    public function testDayModeCreatesNewCourseClassInSameTransactionAndDeduplicates(): void
    {
        $repo = new InMemoryClassContentRepository();
        $repo->nextCourseClassOrder = 4;
        $logger = new SpyClassContentAuditLogger();
        $tx = new FakeClassContentTransactionManager();
        $service = new SaveClassContentsService(
            $repo,
            new ClassContentPlan(),
            new CreateCourseClassService($repo),
            $logger,
            $tx,
        );

        $input = SaveClassContentsInput::fromDayRequest([
            'classroomFk' => '1',
            'date' => '10/03/2020',
            'disciplineFk' => '3',
            'classContent' => [101, 101],
            'hasNewClassContent' => 'true',
            'coursePlanId' => '50',
            'content' => 'Nova aula',
            'methodology' => 'Expositiva',
            'abilities' => [701, 702],
        ]);

        $result = $service->handle($input, $this->teacherA);

        self::assertSame(1, $result->daysProcessed);
        self::assertSame(500, $result->createdCourseClassId);
        // Deduplica [101, 101] + nova aula 500 = 2 insercoes (#1399)
        self::assertSame(2, $result->contentsInserted);
        self::assertSame(5, $repo->createdCourseClasses[0]['order']);
        self::assertSame([701, 702], $repo->createdCourseClasses[0]['abilities']);
        self::assertSame(1, $tx->commits);
        self::assertCount(1, $logger->dayCalls);
    }

    public function testHasNewClassContentStringFalseAndAbsentAreTreatedAsFalse(): void
    {
        // Corrigido (#1397): string "false" e tratada como false
        $withStringFalse = SaveClassContentsInput::fromDayRequest([
            'classroomFk' => '1',
            'date' => '10/03/2020',
            'disciplineFk' => '3',
            'classContent' => [101],
            'hasNewClassContent' => 'false',
            'coursePlanId' => '',
            'content' => '',
            'methodology' => '',
        ]);
        self::assertFalse($withStringFalse->hasNewClassContent);
        self::assertNull($withStringFalse->newCourseClass);

        // Ausente -> false
        $withoutFlag = SaveClassContentsInput::fromDayRequest([
            'classroomFk' => '1',
            'date' => '10/03/2020',
            'disciplineFk' => '3',
            'classContent' => null,
        ]);
        self::assertFalse($withoutFlag->hasNewClassContent);
        self::assertNull($withoutFlag->newCourseClass);
    }

    public function testFailureMidTransactionRollsBack(): void
    {
        $repo = new InMemoryClassContentRepository();
        $repo->failOnInsert = true;
        $tx = new FakeClassContentTransactionManager();
        $service = new SaveClassContentsService(
            $repo,
            new ClassContentPlan(),
            new CreateCourseClassService($repo),
            new SpyClassContentAuditLogger(),
            $tx,
        );

        try {
            $service->handle(
                SaveClassContentsInput::fromDayRequest([
                    'classroomFk' => '1',
                    'date' => '10/03/2020',
                    'disciplineFk' => '3',
                    'classContent' => [101],
                ]),
                $this->teacherA,
            );
            self::fail('Era esperada RuntimeException.');
        } catch (RuntimeException) {
            self::assertSame(1, $tx->rollbacks);
            self::assertSame(0, $tx->commits);
        }
    }

    public function testMissingClassroomOrDayScheduleThrowsNotFoundException(): void
    {
        $repo = new InMemoryClassContentRepository();
        $service = new SaveClassContentsService(
            $repo,
            new ClassContentPlan(),
            new CreateCourseClassService($repo),
            new SpyClassContentAuditLogger(),
            new FakeClassContentTransactionManager(),
        );

        try {
            $service->handle(
                SaveClassContentsInput::fromMonthRequest([
                    'classroom' => '999',
                    'month' => '3',
                    'year' => '2020',
                    'classContents' => [],
                ]),
                $this->teacherA,
            );
            self::fail('Era esperada NotFoundException.');
        } catch (NotFoundException) {
            self::assertTrue(true);
        }

        $this->expectException(NotFoundException::class);
        $service->handle(
            SaveClassContentsInput::fromDayRequest([
                'classroomFk' => '1',
                'date' => '10/11/2020',
                'disciplineFk' => '3',
                'classContent' => [],
            ]),
            $this->teacherA,
        );
    }

    public function testInputValidationRejectsInvalidPayloads(): void
    {
        try {
            SaveClassContentsInput::fromMonthRequest([
                'classroom' => '0',
                'month' => '13',
                'year' => '',
                'classContents' => 'nao-array',
            ]);
            self::fail('Era esperada ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            self::assertArrayHasKey('classroom', $e->errors());
            self::assertArrayHasKey('month', $e->errors());
            self::assertArrayHasKey('year', $e->errors());
            self::assertArrayHasKey('classContents', $e->errors());
        }

        try {
            SaveClassContentsInput::fromDayRequest([
                'classroomFk' => '0',
                'date' => '2020-03-10',
                'hasNewClassContent' => 'true',
                'coursePlanId' => '',
            ]);
            self::fail('Era esperada ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            self::assertArrayHasKey('classroomFk', $e->errors());
            self::assertArrayHasKey('date', $e->errors());
            self::assertArrayHasKey('coursePlanId', $e->errors());
        }

        try {
            CreateCourseClassInput::fromRaw(0, '', '', ['bad']);
            self::fail('Era esperada ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            self::assertArrayHasKey('coursePlanId', $e->errors());
            self::assertArrayHasKey('abilities', $e->errors());
        }
    }
}

/**
 * @internal
 */
final class InMemoryClassContentRepository extends ClassContentRepository
{
    /** @var list<array{scheduleId: int, courseClassId: int, ownerId: int}> */
    public array $classContents = [];

    /** @var array<int, ?string> */
    public array $scheduleDiaries = [];

    /** @var array<int, array<int, string>> */
    public array $studentDiaries = [];

    /** @var list<array{planId: int, order: int, abilities: list<int>}> */
    public array $createdCourseClasses = [];

    public int $nextCourseClassOrder = 0;
    public bool $failOnInsert = false;

    public function findClassroom(int $classroomId): ?array
    {
        return $classroomId === 1
            ? ['id' => 1, 'name' => '1 ANO MENOR', 'isMinor' => true]
            : null;
    }

    public function findMonthSchedules(int $classroomId, int $month, int $year, ?int $disciplineId, bool $isMinor): array
    {
        return [
            ['id' => 11, 'day' => 10, 'month' => $month, 'year' => $year, 'classroomId' => $classroomId, 'disciplineFk' => $disciplineId],
        ];
    }

    public function findDaySchedule(int $classroomId, int $day, int $month, ?int $disciplineId, bool $isMinor): ?array
    {
        if ($month === 11) {
            return null;
        }

        return ['id' => 11, 'day' => $day, 'month' => $month, 'year' => 2020, 'classroomId' => $classroomId, 'disciplineFk' => $disciplineId];
    }

    public function updateScheduleDiary(int $scheduleId, ?string $diary): void
    {
        $this->scheduleDiaries[$scheduleId] = $diary;
    }

    public function upsertStudentDiary(int $scheduleId, int $studentId, string $diary): void
    {
        $this->studentDiaries[$scheduleId][$studentId] = $diary;
    }

    public function deleteStudentDiary(int $scheduleId, int $studentId): void
    {
        unset($this->studentDiaries[$scheduleId][$studentId]);
    }

    public function deleteUserClassContentsForSchedule(int $scheduleId, int $userId): int
    {
        $before = count($this->classContents);
        $this->classContents = array_values(array_filter(
            $this->classContents,
            static fn (array $r): bool => !($r['scheduleId'] === $scheduleId && $r['ownerId'] === $userId),
        ));

        return $before - count($this->classContents);
    }

    /** @var array<int, int> mapa courseClassId => ownerId (ausente => assume dono atual) */
    public array $courseClassOwners = [];

    public function filterOwnedCourseClassIds(array $courseClassIds, int $userId): array
    {
        $filtered = [];
        foreach ($courseClassIds as $courseClassId) {
            $owner = $this->courseClassOwners[$courseClassId] ?? $userId;
            if ($owner === $userId) {
                $filtered[] = $courseClassId;
            }
        }

        return $filtered;
    }

    public function findLinkedCourseClassIdsForSchedule(int $scheduleId): array
    {
        $ids = [];
        foreach ($this->classContents as $row) {
            if ($row['scheduleId'] === $scheduleId) {
                $ids[] = $row['courseClassId'];
            }
        }

        return $ids;
    }

    public function insertClassContent(
        int $scheduleId,
        int $courseClassId,
        int $day,
        int $month,
        int $year,
        int $classroomId,
        ?int $disciplineFk,
    ): void {
        if ($this->failOnInsert) {
            throw new RuntimeException('Falha simulada ao inserir class_content.');
        }

        $this->classContents[] = [
            'scheduleId' => $scheduleId,
            'courseClassId' => $courseClassId,
            'ownerId' => 10,
        ];
    }

    public function countClassroomMonthContents(int $classroomId, int $month, int $year, ?int $disciplineId): int
    {
        return count($this->classContents);
    }

    public function countTeacherDayContents(int $classroomId, int $day, int $month, int $year, int $userId): int
    {
        return count($this->classContents);
    }

    public function createCourseClass(int $coursePlanId, string $content, string $methodology, array $abilityIds): ?int
    {
        $order = ++$this->nextCourseClassOrder;
        $this->createdCourseClasses[] = [
            'planId' => $coursePlanId,
            'order' => $order,
            'abilities' => $abilityIds,
        ];

        return 500;
    }
}

/**
 * @internal
 */
final class SpyClassContentAuditLogger extends ClassContentAuditLogger
{
    /** @var list<array{classroomId: int, before: int, after: int}> */
    public array $monthCalls = [];

    /** @var list<array{classroomId: int, before: int, after: int}> */
    public array $dayCalls = [];

    public function logMonthBatch(
        int $classroomId,
        string $classroomName,
        bool $isMinor,
        ?int $disciplineId,
        int $month,
        int $year,
        int $before,
        int $after,
    ): void {
        $this->monthCalls[] = ['classroomId' => $classroomId, 'before' => $before, 'after' => $after];
    }

    public function logDayBatch(
        int $classroomId,
        string $classroomName,
        bool $isMinor,
        ?int $disciplineId,
        string $dateBr,
        int $before,
        int $after,
    ): void {
        $this->dayCalls[] = ['classroomId' => $classroomId, 'before' => $before, 'after' => $after];
    }
}

/**
 * @internal
 */
final class FakeClassContentTransactionManager implements TransactionManager
{
    public int $commits = 0;
    public int $rollbacks = 0;

    public function transactional(callable $work): mixed
    {
        try {
            $result = $work();
            ++$this->commits;

            return $result;
        } catch (Throwable $e) {
            ++$this->rollbacks;
            throw $e;
        }
    }
}
