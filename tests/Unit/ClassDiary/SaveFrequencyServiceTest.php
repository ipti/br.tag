<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\ClassDiary;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\ClassDiary\Application\SaveFrequencyInput;
use Tag\ClassDiary\Application\SaveFrequencyService;
use Tag\ClassDiary\Domain\EnrollmentWindow;
use Tag\ClassDiary\Domain\FaultEligibilityPolicy;
use Tag\ClassDiary\Infrastructure\Yii\FrequencyAuditLogger;
use Tag\ClassDiary\Infrastructure\Yii\FrequencyRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Db\TransactionManager;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;

use Throwable;

use function array_values;

/**
 * Testes unitarios de `SaveFrequencyInput` e `SaveFrequencyService` sem banco e sem Yii.
 */
final class SaveFrequencyServiceTest extends TestCase
{
    private UserContext $adminUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adminUser = new UserContext(
            userId: 10,
            isMachine: false,
            school: '99000001',
            year: 2020,
            roles: ['admin'],
            scopes: [],
        );
    }

    public function testMinorStageIndividualFaultCreatesForAllSchedulesAndIsIdempotent(): void
    {
        $repo = $this->createInMemoryRepository();
        $logger = $this->createSpyLogger();
        $tx = $this->createFakeTransactionManager();
        $service = new SaveFrequencyService($repo, new FaultEligibilityPolicy(), $logger, $tx);

        $input = SaveFrequencyInput::fromClassesRequest([
            'classroomId' => '1',
            'day' => '10',
            'month' => '3',
            'year' => '2020',
            'schedule' => '1',
            'studentId' => '101',
            'fault' => '1',
        ]);

        $first = $service->handle($input, $this->adminUser);
        $second = $service->handle($input, $this->adminUser);

        self::assertSame(2, $first->schedulesProcessed);
        self::assertSame(2, $first->faultsCreated);
        self::assertTrue($first->logged);
        self::assertSame(0, $second->faultsCreated);
        // Idempotente (#1375): 2 aulas x 2 chamadas = apenas 2 registros
        self::assertCount(2, $repo->faults);
        self::assertSame(2, $tx->commits);
        self::assertCount(2, $logger->entries);
        self::assertSame('C', $logger->entries[0]['crud']);
        self::assertSame('ALUNO ELIGIVEL', $logger->entries[0]['studentLabel']);
    }

    public function testMinorStageIndividualFaultZeroDeletesStudentFaults(): void
    {
        $repo = $this->createInMemoryRepository();
        $repo->faults = [
            ['scheduleId' => 11, 'studentId' => 101],
            ['scheduleId' => 12, 'studentId' => 101],
            ['scheduleId' => 11, 'studentId' => 102],
        ];
        $logger = $this->createSpyLogger();
        $service = new SaveFrequencyService($repo, new FaultEligibilityPolicy(), $logger, $this->createFakeTransactionManager());

        $input = SaveFrequencyInput::fromClassesRequest([
            'classroomId' => '1',
            'day' => '10',
            'month' => '3',
            'year' => '2020',
            'studentId' => '101',
            'fault' => '0',
        ]);

        $result = $service->handle($input, $this->adminUser);

        self::assertSame(0, $result->faultsCreated);
        self::assertSame([['scheduleId' => 11, 'studentId' => 102]], array_values($repo->faults));
        self::assertSame('D', $logger->entries[0]['crud']);
    }

    public function testWholeClassroomFaultAppliesEligibilityAndSkipsExistingFault(): void
    {
        $repo = $this->createInMemoryRepository();
        // Aluno 101 ja tem falta na aula 11 (nao deve duplicar)
        $repo->faults = [['scheduleId' => 11, 'studentId' => 101]];
        $logger = $this->createSpyLogger();
        $service = new SaveFrequencyService($repo, new FaultEligibilityPolicy(), $logger, $this->createFakeTransactionManager());

        $input = SaveFrequencyInput::fromClassesRequest([
            'classroomId' => '1',
            'day' => '10',
            'month' => '3',
            'year' => '2020',
            'studentId' => '',
            'fault' => '1',
        ]);

        $result = $service->handle($input, $this->adminUser);

        // Apenas aluno 101 e elegivel (102 e falecido): cria so na aula 12
        self::assertSame(1, $result->faultsCreated);
        self::assertCount(2, $repo->faults);
        self::assertSame('todos os alunos', $logger->entries[0]['studentLabel']);
    }

    public function testWholeClassroomFaultZeroDeletesAllScheduleFaults(): void
    {
        $repo = $this->createInMemoryRepository();
        $repo->faults = [
            ['scheduleId' => 11, 'studentId' => 101],
            ['scheduleId' => 12, 'studentId' => 102],
        ];
        $logger = $this->createSpyLogger();
        $service = new SaveFrequencyService($repo, new FaultEligibilityPolicy(), $logger, $this->createFakeTransactionManager());

        $input = SaveFrequencyInput::fromClassesRequest([
            'classroomId' => '1',
            'day' => '10',
            'month' => '3',
            'year' => '2020',
            'fault' => '0',
        ]);

        $service->handle($input, $this->adminUser);

        self::assertSame([], $repo->faults);
    }

    public function testMajorStageTargetsOnlyRequestedScheduleUnlessAllSchedulesOfDay(): void
    {
        $repo = $this->createInMemoryRepository();
        $logger = $this->createSpyLogger();
        $service = new SaveFrequencyService($repo, new FaultEligibilityPolicy(), $logger, $this->createFakeTransactionManager());

        $single = SaveFrequencyInput::fromClassesRequest([
            'classroomId' => '2',
            'day' => '10',
            'month' => '3',
            'year' => '2020',
            'schedule' => '2',
            'studentId' => '101',
            'fault' => '1',
        ], false);

        $singleResult = $service->handle($single, $this->adminUser);
        self::assertSame(1, $singleResult->schedulesProcessed);
        self::assertSame([['scheduleId' => 22, 'studentId' => 101]], $repo->faults);

        $allDayWithoutDiscipline = SaveFrequencyInput::fromClassesRequest([
            'classroomId' => '2',
            'day' => '10',
            'month' => '3',
            'year' => '2020',
            'studentId' => '101',
            'fault' => '1',
        ], true);

        try {
            $service->handle($allDayWithoutDiscipline, $this->adminUser);
            self::fail('Esperava ValidationFailedException sem disciplina na etapa maior (#1378).');
        } catch (ValidationFailedException $e) {
            self::assertArrayHasKey('discipline', $e->errors());
        }

        $allDayWithDiscipline = SaveFrequencyInput::fromClassesRequest([
            'classroomId' => '2',
            'day' => '10',
            'month' => '3',
            'year' => '2020',
            'discipline' => '3',
            'studentId' => '101',
            'fault' => '1',
        ], true);

        $allResult = $service->handle($allDayWithDiscipline, $this->adminUser);
        self::assertSame(1, $allResult->schedulesProcessed);
    }

    public function testDiaryRequestWithEmptyStudentDoesNotRunBatchAndLogsEmptyStudentLabel(): void
    {
        $repo = $this->createInMemoryRepository();
        $logger = $this->createSpyLogger();
        $service = new SaveFrequencyService($repo, new FaultEligibilityPolicy(), $logger, $this->createFakeTransactionManager());

        $input = SaveFrequencyInput::fromDiaryRequest([
            'classroom_id' => '1',
            'date' => '10/03/2020',
            'schedule' => '1',
            'studentId' => '',
            'fault' => '1',
        ]);

        $result = $service->handle($input, $this->adminUser);

        self::assertSame(0, $result->faultsCreated);
        self::assertSame([], $repo->faults);
        self::assertTrue($result->logged);
        self::assertSame('', $logger->entries[0]['studentLabel']);
    }

    public function testMissingScheduleOnMajorStageThrowsNotFoundInClassesAndDiaryMode(): void
    {
        $repo = $this->createInMemoryRepository();
        $logger = $this->createSpyLogger();
        $service = new SaveFrequencyService($repo, new FaultEligibilityPolicy(), $logger, $this->createFakeTransactionManager());

        $classesInput = SaveFrequencyInput::fromClassesRequest([
            'classroomId' => '2',
            'day' => '10',
            'month' => '3',
            'year' => '2020',
            'schedule' => '99',
            'studentId' => '101',
            'fault' => '1',
        ]);
        try {
            $service->handle($classesInput, $this->adminUser);
            self::fail('Esperava NotFoundException para schedule inexistente (#1379).');
        } catch (NotFoundException) {
            self::assertCount(0, $logger->entries);
        }

        $diaryInput = SaveFrequencyInput::fromDiaryRequest([
            'classroom_id' => '2',
            'date' => '10/03/2020',
            'schedule' => '99',
            'studentId' => '101',
            'fault' => '1',
        ]);
        try {
            $service->handle($diaryInput, $this->adminUser);
            self::fail('Esperava NotFoundException para schedule inexistente no diario (#1379).');
        } catch (NotFoundException) {
            self::assertCount(0, $logger->entries);
        }
    }

    public function testThrowsNotFoundWhenClassroomDoesNotExist(): void
    {
        $repo = $this->createInMemoryRepository();
        $service = new SaveFrequencyService($repo, new FaultEligibilityPolicy(), $this->createSpyLogger(), $this->createFakeTransactionManager());

        $this->expectException(NotFoundException::class);

        $service->handle(
            SaveFrequencyInput::fromClassesRequest([
                'classroomId' => '999',
                'day' => '10',
                'month' => '3',
                'year' => '2020',
                'fault' => '1',
            ]),
            $this->adminUser,
        );
    }

    public function testThrowsAccessDeniedWhenUserIdInvalid(): void
    {
        $service = new SaveFrequencyService(
            $this->createInMemoryRepository(),
            new FaultEligibilityPolicy(),
            $this->createSpyLogger(),
            $this->createFakeTransactionManager(),
        );

        $this->expectException(AccessDeniedException::class);

        $service->handle(
            SaveFrequencyInput::fromClassesRequest([
                'classroomId' => '1',
                'day' => '10',
                'month' => '3',
                'year' => '2020',
                'fault' => '1',
            ]),
            new UserContext(0, false, '99000001', 2020, [], []),
        );
    }

    public function testTransactionRollsBackWhenRepositoryFailsMidBatch(): void
    {
        $repo = $this->createInMemoryRepository();
        $repo->failOnInsertCount = 2;
        $tx = $this->createFakeTransactionManager();
        $service = new SaveFrequencyService($repo, new FaultEligibilityPolicy(), $this->createSpyLogger(), $tx);

        try {
            $service->handle(
                SaveFrequencyInput::fromClassesRequest([
                    'classroomId' => '1',
                    'day' => '10',
                    'month' => '3',
                    'year' => '2020',
                    'studentId' => '101',
                    'fault' => '1',
                ]),
                $this->adminUser,
            );
            self::fail('Esperava RuntimeException na segunda insercao.');
        } catch (RuntimeException) {
            self::assertSame(1, $tx->rollbacks);
            self::assertSame(0, $tx->commits);
        }
    }

    public function testInputValidationRejectsInvalidFields(): void
    {
        try {
            SaveFrequencyInput::fromClassesRequest([
                'classroomId' => 'abc',
                'day' => '31',
                'month' => '2',
                'year' => '2020',
                'schedule' => '-1',
                'studentId' => '0',
            ]);
            self::fail('Esperava ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            self::assertArrayHasKey('classroomId', $e->errors());
            self::assertArrayHasKey('day', $e->errors());
            self::assertArrayHasKey('schedule', $e->errors());
            self::assertArrayHasKey('studentId', $e->errors());
        }

        try {
            SaveFrequencyInput::fromDiaryRequest([
                'classroom_id' => '',
                'date' => '2020-03-10',
            ]);
            self::fail('Esperava ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            self::assertArrayHasKey('classroom_id', $e->errors());
            self::assertArrayHasKey('date', $e->errors());
        }
    }

    /**
     * @return FrequencyRepository&object{
     *     faults: list<array{scheduleId: int, studentId: int}>,
     *     failOnInsertCount: ?int
     * }
     */
    private function createInMemoryRepository(): FrequencyRepository
    {
        return new class () extends FrequencyRepository {
            /** @var list<array{scheduleId: int, studentId: int}> */
            public array $faults = [];
            public ?int $failOnInsertCount = null;
            private int $insertCalls = 0;

            public function findClassroom(int $classroomId): ?array
            {
                return match ($classroomId) {
                    1 => ['id' => 1, 'name' => 'TURMA MENOR', 'isMinor' => true],
                    2 => ['id' => 2, 'name' => 'TURMA MAIOR', 'isMinor' => false],
                    default => null,
                };
            }

            public function findSchedulesForDay(int $classroomId, int $day, int $month, int $year, ?int $disciplineId = null): array
            {
                if ($day !== 10 || $month !== 3 || $year !== 2020) {
                    return [];
                }

                $rows = match ($classroomId) {
                    1 => [['id' => 11, 'disciplineFk' => 3], ['id' => 12, 'disciplineFk' => 3]],
                    2 => [['id' => 21, 'disciplineFk' => 3], ['id' => 22, 'disciplineFk' => 5]],
                    default => [],
                };

                if ($disciplineId === null) {
                    return $rows;
                }

                return array_values(array_filter(
                    $rows,
                    static fn (array $row): bool => $row['disciplineFk'] === $disciplineId,
                ));
            }

            public function findSchedule(int $classroomId, int $day, int $month, int $year, int $scheduleNumber): ?array
            {
                if ($classroomId === 2 && $day === 10 && $month === 3 && $year === 2020) {
                    return match ($scheduleNumber) {
                        1 => ['id' => 21, 'disciplineFk' => 3],
                        2 => ['id' => 22, 'disciplineFk' => 5],
                        default => null,
                    };
                }

                return null;
            }

            public function findEnrollments(int $classroomId): array
            {
                return [
                    [
                        'studentId' => 101,
                        'window' => EnrollmentWindow::fromRaw(1, '2020-02-01', null, null, null),
                    ],
                    [
                        'studentId' => 102,
                        'window' => EnrollmentWindow::fromRaw(11, null, null, null, null),
                    ],
                ];
            }

            public function hasFault(int $scheduleId, int $studentId): bool
            {
                foreach ($this->faults as $f) {
                    if ($f['scheduleId'] === $scheduleId && $f['studentId'] === $studentId) {
                        return true;
                    }
                }

                return false;
            }

            public function insertFault(int $scheduleId, int $studentId): void
            {
                $this->insertCalls++;
                if ($this->failOnInsertCount !== null && $this->insertCalls === $this->failOnInsertCount) {
                    throw new RuntimeException('Falha simulada na insercao.');
                }
                $this->faults[] = ['scheduleId' => $scheduleId, 'studentId' => $studentId];
            }

            public function deleteStudentFaults(int $scheduleId, int $studentId): void
            {
                $this->faults = array_values(array_filter(
                    $this->faults,
                    static fn (array $f): bool => !($f['scheduleId'] === $scheduleId && $f['studentId'] === $studentId),
                ));
            }

            public function deleteAllScheduleFaults(int $scheduleId): void
            {
                $this->faults = array_values(array_filter(
                    $this->faults,
                    static fn (array $f): bool => $f['scheduleId'] !== $scheduleId,
                ));
            }

            public function findStudentName(int $studentId): ?string
            {
                return match ($studentId) {
                    101 => 'ALUNO ELIGIVEL',
                    102 => 'ALUNO FALECIDO',
                    default => null,
                };
            }
        };
    }

    /**
     * @return FrequencyAuditLogger&object{entries: list<array<string, mixed>>}
     */
    private function createSpyLogger(): FrequencyAuditLogger
    {
        return new class () extends FrequencyAuditLogger {
            /** @var list<array<string, mixed>> */
            public array $entries = [];

            public function log(
                int $classroomId,
                string $classroomName,
                bool $isMinor,
                ?int $disciplineFk,
                int $day,
                int $month,
                int $year,
                string $studentLabel,
                string $crud,
            ): void {
                $this->entries[] = [
                    'classroomId' => $classroomId,
                    'classroomName' => $classroomName,
                    'isMinor' => $isMinor,
                    'disciplineFk' => $disciplineFk,
                    'day' => $day,
                    'month' => $month,
                    'year' => $year,
                    'studentLabel' => $studentLabel,
                    'crud' => $crud,
                ];
            }
        };
    }

    /**
     * @return TransactionManager&object{commits: int, rollbacks: int}
     */
    private function createFakeTransactionManager(): TransactionManager
    {
        return new class () implements TransactionManager {
            public int $commits = 0;
            public int $rollbacks = 0;

            public function transactional(callable $work): mixed
            {
                try {
                    $result = $work();
                    $this->commits++;

                    return $result;
                } catch (Throwable $e) {
                    $this->rollbacks++;
                    throw $e;
                }
            }
        };
    }
}
