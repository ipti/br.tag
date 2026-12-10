<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\ClassDiary;

use PHPUnit\Framework\TestCase;
use Tag\ClassDiary\Application\GetStudentDiaryInput;
use Tag\ClassDiary\Application\GetStudentDiaryService;
use Tag\ClassDiary\Application\SaveStudentObservationInput;
use Tag\ClassDiary\Application\SaveStudentObservationService;
use Tag\ClassDiary\Infrastructure\Yii\FrequencyRepository;
use Tag\ClassDiary\Infrastructure\Yii\JustificationRepository;
use Tag\ClassDiary\Infrastructure\Yii\StudentDiaryRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;

/**
 * Testes unitarios de `SaveStudentObservationService` e `GetStudentDiaryService` sem banco e sem Yii.
 */
final class StudentDiaryServicesTest extends TestCase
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

    public function testSaveStudentObservationCreatesUpdatesAndDeletes(): void
    {
        $freqRepo = new InMemoryDiaryFrequencyRepository();
        $diaryRepo = new InMemoryStudentDiaryRepository();
        $service = new SaveStudentObservationService($freqRepo, $diaryRepo);

        // Criar
        $created = $service->handle(
            SaveStudentObservationInput::fromDiaryRequest(1, '10/03/2020', 3, 101, 'Participou bem'),
            $this->adminUser,
        );
        self::assertSame(['saved' => true, 'deleted' => false, 'errors' => []], $created);
        self::assertSame('Participou bem', $diaryRepo->diaries[11][101]);

        // Atualizar
        $updated = $service->handle(
            SaveStudentObservationInput::fromDiaryRequest(1, '10/03/2020', 3, 101, 'Observacao atualizada'),
            $this->adminUser,
        );
        self::assertSame(['saved' => true, 'deleted' => false, 'errors' => []], $updated);
        self::assertSame('Observacao atualizada', $diaryRepo->diaries[11][101]);

        // Apagar com string vazia
        $deleted = $service->handle(
            SaveStudentObservationInput::fromDiaryRequest(1, '10/03/2020', 3, 101, ''),
            $this->adminUser,
        );
        self::assertSame(['saved' => true, 'deleted' => true, 'errors' => []], $deleted);
        self::assertArrayNotHasKey(101, $diaryRepo->diaries[11]);
    }

    public function testSaveStudentObservationThrowsValidationFailedExceptionOnSaveFailure(): void
    {
        $freqRepo = new InMemoryDiaryFrequencyRepository();
        $diaryRepo = new InMemoryStudentDiaryRepository();
        $diaryRepo->forceValidationErrors = ['diary' => ['Texto muito longo.']];
        $service = new SaveStudentObservationService($freqRepo, $diaryRepo);

        try {
            $service->handle(
                SaveStudentObservationInput::fromDiaryRequest(1, '10/03/2020', 3, 101, 'Texto invalido'),
                $this->adminUser,
            );
            self::fail('Era esperada ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            self::assertSame(['diary' => ['Texto muito longo.']], $e->errors());
        }
    }

    public function testSaveStudentObservationThrowsNotFoundForMissingClassroomOrSchedule(): void
    {
        $freqRepo = new InMemoryDiaryFrequencyRepository();
        $diaryRepo = new InMemoryStudentDiaryRepository();
        $service = new SaveStudentObservationService($freqRepo, $diaryRepo);

        try {
            $service->handle(
                SaveStudentObservationInput::fromDiaryRequest(999, '10/03/2020', 3, 101, 'obs'),
                $this->adminUser,
            );
            self::fail('Era esperada NotFoundException para turma inexistente.');
        } catch (NotFoundException) {
            self::assertTrue(true);
        }

        $this->expectException(NotFoundException::class);
        $service->handle(
            SaveStudentObservationInput::fromDiaryRequest(1, '10/11/2020', 3, 101, 'obs'),
            $this->adminUser,
        );
    }

    public function testGetStudentDiaryReturnsStudentFaultAndObservation(): void
    {
        $freqRepo = new InMemoryDiaryFrequencyRepository();
        $justRepo = new InMemoryDiaryJustificationRepository();
        $justRepo->faultIds = [11 => [101 => 500]];
        $diaryRepo = new InMemoryStudentDiaryRepository();
        $diaryRepo->diaries = [11 => [101 => 'Boa participacao']];

        $service = new GetStudentDiaryService($freqRepo, $justRepo, $diaryRepo);

        $withFault = $service->handle(
            GetStudentDiaryInput::fromDiaryRequest(1, 101, '10/03/2020', 3, 1),
            $this->adminUser,
        );
        self::assertSame(101, $withFault->studentId);
        self::assertSame('ALUNO 01', $withFault->studentName);
        self::assertTrue($withFault->hasFault);
        self::assertSame('Boa participacao', $withFault->observation);

        $withoutFault = $service->handle(
            GetStudentDiaryInput::fromDiaryRequest(1, 102, '10/03/2020', 3, 1),
            $this->adminUser,
        );
        self::assertFalse($withoutFault->hasFault);
        self::assertSame('', $withoutFault->observation);
    }

    public function testGetStudentDiaryThrowsNotFoundForMissingClassroom(): void
    {
        $service = new GetStudentDiaryService(
            new InMemoryDiaryFrequencyRepository(),
            new InMemoryDiaryJustificationRepository(),
            new InMemoryStudentDiaryRepository(),
        );

        $this->expectException(NotFoundException::class);
        $service->handle(
            GetStudentDiaryInput::fromDiaryRequest(999, 101, '10/03/2020', 3, 1),
            $this->adminUser,
        );
    }

    public function testInputsRejectInvalidValues(): void
    {
        try {
            SaveStudentObservationInput::fromDiaryRequest(0, 'invalida', '-1', 'abc', ['nao-string']);
            self::fail('Era esperada ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            self::assertArrayHasKey('classroomId', $e->errors());
            self::assertArrayHasKey('date', $e->errors());
            self::assertArrayHasKey('disciplineFk', $e->errors());
            self::assertArrayHasKey('studentId', $e->errors());
            self::assertArrayHasKey('student_observation', $e->errors());
        }

        try {
            GetStudentDiaryInput::fromDiaryRequest(0, 0, '31/02/2020', 'bad', 'bad');
            self::fail('Era esperada ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            self::assertArrayHasKey('classroomId', $e->errors());
            self::assertArrayHasKey('studentId', $e->errors());
            self::assertArrayHasKey('date', $e->errors());
            self::assertArrayHasKey('disciplineFk', $e->errors());
            self::assertArrayHasKey('schedule', $e->errors());
        }
    }
}

/**
 * @internal
 */
final class InMemoryDiaryFrequencyRepository extends FrequencyRepository
{
    public function findClassroom(int $classroomId): ?array
    {
        return match ($classroomId) {
            1 => ['id' => 1, 'name' => '1 ANO MENOR', 'isMinor' => true],
            default => null,
        };
    }

    public function findStudentName(int $studentId): ?string
    {
        return match ($studentId) {
            101 => 'ALUNO 01',
            102 => 'ALUNO 02',
            default => null,
        };
    }

    public function findFirstAvailableScheduleForDate(
        int $classroomId,
        int $day,
        int $month,
        ?int $disciplineId,
        bool $isMinor,
        bool $orderBySchedule = false,
    ): ?array {
        if ($month === 11) {
            return null;
        }

        return ['id' => 11, 'disciplineFk' => $disciplineId];
    }

    public function findAvailableScheduleForFault(
        int $classroomId,
        int $day,
        int $month,
        ?int $disciplineId,
        ?int $scheduleNumber,
        bool $isMinor,
    ): ?array {
        if ($month === 11) {
            return null;
        }

        return ['id' => 11, 'disciplineFk' => $disciplineId];
    }
}

/**
 * @internal
 */
final class InMemoryDiaryJustificationRepository extends JustificationRepository
{
    /** @var array<int, array<int, int>> */
    public array $faultIds = [];

    public function findFaultId(int $scheduleId, int $studentId): ?int
    {
        return $this->faultIds[$scheduleId][$studentId] ?? null;
    }
}

/**
 * @internal
 */
final class InMemoryStudentDiaryRepository extends StudentDiaryRepository
{
    /** @var array<int, array<int, string>> */
    public array $diaries = [];

    /** @var array<string, list<string>> */
    public array $forceValidationErrors = [];

    public function findDiaryText(int $scheduleId, int $studentId): string
    {
        return $this->diaries[$scheduleId][$studentId] ?? '';
    }

    public function saveDiary(int $scheduleId, int $studentId, string $observation): array
    {
        if ($this->forceValidationErrors !== []) {
            return ['saved' => false, 'errors' => $this->forceValidationErrors];
        }

        $this->diaries[$scheduleId][$studentId] = $observation;

        return ['saved' => true, 'errors' => []];
    }

    public function deleteDiary(int $scheduleId, int $studentId): void
    {
        unset($this->diaries[$scheduleId][$studentId]);
    }
}
