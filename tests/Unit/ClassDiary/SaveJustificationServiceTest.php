<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\ClassDiary;

use PHPUnit\Framework\TestCase;
use Tag\ClassDiary\Application\SaveJustificationInput;
use Tag\ClassDiary\Application\SaveJustificationService;
use Tag\ClassDiary\Infrastructure\Yii\FrequencyAuditLogger;
use Tag\ClassDiary\Infrastructure\Yii\FrequencyRepository;
use Tag\ClassDiary\Infrastructure\Yii\JustificationRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;

use function str_repeat;
use function strlen;

/**
 * Testes unitarios de `SaveJustificationInput` e `SaveJustificationService` sem banco e sem Yii.
 */
final class SaveJustificationServiceTest extends TestCase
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

    public function testMinorStageUpdatesAllDaySchedulesAndLogsUpdate(): void
    {
        $freqRepo = new InMemoryJustificationFrequencyRepository();
        $justRepo = new InMemoryJustificationRepository();
        $justRepo->faults = [
            11 => [101 => null],
            12 => [101 => 'Anterior'],
        ];
        $logger = new SpyJustificationAuditLogger();
        $service = new SaveJustificationService($freqRepo, $justRepo, $logger);

        $input = SaveJustificationInput::fromClassesRequest([
            'classroomId' => '1',
            'studentId' => '101',
            'day' => '10',
            'month' => '3',
            'year' => '2020',
            'schedule' => '1',
            'justification' => 'Atestado medico',
        ]);

        $result = $service->handle($input, $this->adminUser);

        self::assertSame(2, $result->schedulesProcessed);
        self::assertSame(2, $result->savedCount);
        self::assertTrue($result->logged);
        self::assertSame('Atestado medico', $justRepo->faults[11][101]);
        self::assertSame('Atestado medico', $justRepo->faults[12][101]);
        self::assertCount(1, $logger->entries);
        self::assertSame('U', $logger->entries[0]['crud']);
        self::assertTrue($logger->entries[0]['isMinor']);
        self::assertSame('ALUNO 01', $logger->entries[0]['studentLabel']);
    }

    public function testMajorStageUpdatesSingleScheduleAndEmptyStringClearsToNull(): void
    {
        $freqRepo = new InMemoryJustificationFrequencyRepository();
        $justRepo = new InMemoryJustificationRepository();
        $justRepo->faults = [
            21 => [101 => 'Texto antigo'],
        ];
        $logger = new SpyJustificationAuditLogger();
        $service = new SaveJustificationService($freqRepo, $justRepo, $logger);

        $input = SaveJustificationInput::fromClassesRequest([
            'classroomId' => '2',
            'studentId' => '101',
            'day' => '10',
            'month' => '3',
            'year' => '2020',
            'schedule' => '1',
            'justification' => '',
        ]);

        $result = $service->handle($input, $this->adminUser);

        self::assertSame(1, $result->schedulesProcessed);
        self::assertSame(1, $result->savedCount);
        self::assertTrue($result->logged);
        self::assertNull($justRepo->faults[21][101]);
        self::assertSame(3, $logger->entries[0]['disciplineFk']);
    }

    public function testOver200CharactersPreservesSilentFailureWithoutThrowing(): void
    {
        $freqRepo = new InMemoryJustificationFrequencyRepository();
        $justRepo = new InMemoryJustificationRepository();
        $justRepo->faults = [21 => [101 => null]];
        $logger = new SpyJustificationAuditLogger();
        $service = new SaveJustificationService($freqRepo, $justRepo, $logger);

        $input = SaveJustificationInput::fromClassesRequest([
            'classroomId' => '2',
            'studentId' => '101',
            'day' => '10',
            'month' => '3',
            'year' => '2020',
            'schedule' => '1',
            'justification' => str_repeat('X', 201),
        ]);

        $result = $service->handle($input, $this->adminUser);

        self::assertSame(1, $result->schedulesProcessed);
        self::assertSame(0, $result->savedCount);
        self::assertTrue($result->logged);
        self::assertNull($justRepo->faults[21][101]);
    }

    public function testDiaryRequestUsesWithoutYearQueriesAndPreservesDisciplineForAudit(): void
    {
        $freqRepo = new InMemoryJustificationFrequencyRepository();
        $justRepo = new InMemoryJustificationRepository();
        $justRepo->faults = [21 => [101 => null]];
        $logger = new SpyJustificationAuditLogger();
        $service = new SaveJustificationService($freqRepo, $justRepo, $logger);

        $input = SaveJustificationInput::fromDiaryRequest([
            'classroomId' => 2,
            'studentId' => 101,
            'schedule' => 1,
            'date' => '10/03/2020',
            'disciplineFk' => 7,
            'justification' => 'Consulta medica',
        ]);

        $result = $service->handle($input, $this->adminUser);

        self::assertSame(1, $result->savedCount);
        self::assertTrue($freqRepo->usedWithoutYear);
        self::assertSame(7, $logger->entries[0]['disciplineFk']);
    }

    public function testAllSchedulesOfDayVariantProcessesAllSchedulesOnMajorStage(): void
    {
        $freqRepo = new InMemoryJustificationFrequencyRepository();
        $justRepo = new InMemoryJustificationRepository();
        $justRepo->faults = [
            21 => [101 => null],
            22 => [101 => null],
        ];
        $logger = new SpyJustificationAuditLogger();
        $service = new SaveJustificationService($freqRepo, $justRepo, $logger);

        $input = SaveJustificationInput::fromClassesRequest([
            'classroomId' => '2',
            'studentId' => '101',
            'day' => '10',
            'month' => '3',
            'year' => '2020',
            'justification' => 'Dia inteiro',
        ], allSchedulesOfDay: true);

        $result = $service->handle($input, $this->adminUser);

        self::assertSame(2, $result->schedulesProcessed);
        self::assertSame(2, $result->savedCount);
        self::assertSame('Dia inteiro', $justRepo->faults[21][101]);
        self::assertSame('Dia inteiro', $justRepo->faults[22][101]);
    }

    public function testMissingFaultThrowsNotFoundException(): void
    {
        $freqRepo = new InMemoryJustificationFrequencyRepository();
        $justRepo = new InMemoryJustificationRepository();
        $service = new SaveJustificationService($freqRepo, $justRepo, new SpyJustificationAuditLogger());

        $this->expectException(NotFoundException::class);
        $service->handle(
            SaveJustificationInput::fromClassesRequest([
                'classroomId' => '2',
                'studentId' => '101',
                'day' => '10',
                'month' => '3',
                'year' => '2020',
                'schedule' => '1',
                'justification' => 'Sem falta',
            ]),
            $this->adminUser,
        );
    }

    public function testMissingClassroomOrScheduleThrowsNotFoundException(): void
    {
        $freqRepo = new InMemoryJustificationFrequencyRepository();
        $justRepo = new InMemoryJustificationRepository();
        $service = new SaveJustificationService($freqRepo, $justRepo, new SpyJustificationAuditLogger());

        try {
            $service->handle(
                SaveJustificationInput::fromClassesRequest([
                    'classroomId' => '999',
                    'studentId' => '101',
                    'day' => '10',
                    'month' => '3',
                    'year' => '2020',
                    'schedule' => '1',
                    'justification' => 'x',
                ]),
                $this->adminUser,
            );
            self::fail('Era esperada NotFoundException para turma inexistente.');
        } catch (NotFoundException) {
            self::assertTrue(true);
        }

        $this->expectException(NotFoundException::class);
        $service->handle(
            SaveJustificationInput::fromClassesRequest([
                'classroomId' => '2',
                'studentId' => '101',
                'day' => '10',
                'month' => '3',
                'year' => '2020',
                'schedule' => '99',
                'justification' => 'x',
            ]),
            $this->adminUser,
        );
    }

    public function testInputValidationRejectsInvalidPayloads(): void
    {
        try {
            SaveJustificationInput::fromClassesRequest([
                'classroomId' => '0',
                'studentId' => '',
                'day' => '31',
                'month' => '2',
                'year' => '2020',
                'schedule' => '-1',
                'justification' => ['invalido'],
            ]);
            self::fail('Era esperada ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            self::assertArrayHasKey('classroomId', $e->errors());
            self::assertArrayHasKey('studentId', $e->errors());
            self::assertArrayHasKey('day', $e->errors());
            self::assertArrayHasKey('schedule', $e->errors());
            self::assertArrayHasKey('justification', $e->errors());
        }

        try {
            SaveJustificationInput::fromDiaryRequest([
                'classroomId' => 'abc',
                'studentId' => '0',
                'date' => '31/02/2020',
            ]);
            self::fail('Era esperada ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            self::assertArrayHasKey('classroomId', $e->errors());
            self::assertArrayHasKey('studentId', $e->errors());
            self::assertArrayHasKey('date', $e->errors());
        }
    }
}

/**
 * @internal
 */
final class InMemoryJustificationFrequencyRepository extends FrequencyRepository
{
    public bool $usedWithoutYear = false;

    public function findClassroom(int $classroomId): ?array
    {
        return match ($classroomId) {
            1 => ['id' => 1, 'name' => '1 ANO MENOR', 'isMinor' => true],
            2 => ['id' => 2, 'name' => '6 ANO MAIOR', 'isMinor' => false],
            default => null,
        };
    }

    public function findSchedulesForDay(int $classroomId, int $day, int $month, int $year): array
    {
        if ($classroomId === 1) {
            return [
                ['id' => 11, 'disciplineFk' => 3],
                ['id' => 12, 'disciplineFk' => 4],
            ];
        }
        if ($classroomId === 2) {
            return [
                ['id' => 21, 'disciplineFk' => 3],
                ['id' => 22, 'disciplineFk' => 4],
            ];
        }

        return [];
    }

    public function findSchedulesForDayWithoutYear(int $classroomId, int $day, int $month): array
    {
        $this->usedWithoutYear = true;

        return $this->findSchedulesForDay($classroomId, $day, $month, 2020);
    }

    public function findSchedule(int $classroomId, int $day, int $month, int $year, int $scheduleNumber): ?array
    {
        if ($classroomId === 2 && $scheduleNumber === 1) {
            return ['id' => 21, 'disciplineFk' => 3];
        }

        return null;
    }

    public function findScheduleWithoutYear(int $classroomId, int $day, int $month, int $scheduleNumber): ?array
    {
        $this->usedWithoutYear = true;

        return $this->findSchedule($classroomId, $day, $month, 2020, $scheduleNumber);
    }

    public function findStudentName(int $studentId): ?string
    {
        return $studentId === 101 ? 'ALUNO 01' : null;
    }
}

/**
 * @internal
 */
final class InMemoryJustificationRepository extends JustificationRepository
{
    /** @var array<int, array<int, ?string>> */
    public array $faults = [];

    public function updateJustification(int $scheduleId, int $studentId, ?string $justification): array
    {
        if (!isset($this->faults[$scheduleId]) || !array_key_exists($studentId, $this->faults[$scheduleId])) {
            return ['found' => false, 'saved' => false];
        }

        // Simula limite silencioso de 200 caracteres de ClassFaults::rules()
        if ($justification !== null && strlen($justification) > 200) {
            return ['found' => true, 'saved' => false];
        }

        $this->faults[$scheduleId][$studentId] = $justification;

        return ['found' => true, 'saved' => true];
    }
}

/**
 * @internal
 */
final class SpyJustificationAuditLogger extends FrequencyAuditLogger
{
    /** @var list<array{classroomId: int, isMinor: bool, disciplineFk: ?int, studentLabel: string, crud: string}> */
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
            'isMinor' => $isMinor,
            'disciplineFk' => $disciplineFk,
            'studentLabel' => $studentLabel,
            'crud' => $crud,
        ];
    }
}
