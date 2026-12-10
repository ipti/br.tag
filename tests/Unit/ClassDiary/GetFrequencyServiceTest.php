<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\ClassDiary;

use PHPUnit\Framework\TestCase;
use Tag\ClassDiary\Application\GetFrequencyInput;
use Tag\ClassDiary\Application\GetFrequencyService;
use Tag\ClassDiary\Domain\EnrollmentWindow;
use Tag\ClassDiary\Domain\FaultEligibilityPolicy;
use Tag\ClassDiary\Infrastructure\Yii\FrequencyRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Tests\Unit\Shared\Auth\FixedClock;

/**
 * Testes unitarios de `GetFrequencyInput` e `GetFrequencyService` sem banco e sem Yii.
 */
final class GetFrequencyServiceTest extends TestCase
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

    public function testMonthModeMinorStageBuildsTableAndPreservesNullJustification(): void
    {
        $repo = $this->createInMemoryRepository();
        $clock = new FixedClock('2020-03-10T12:00:00+00:00');
        $service = new GetFrequencyService($repo, new FaultEligibilityPolicy(), $clock);

        $input = GetFrequencyInput::forMonth([
            'classroom' => '1',
            'year' => '2020',
            'month' => '3',
            'discipline' => '',
        ]);

        $result = $service->handle($input, $this->adminUser);

        self::assertTrue($result->valid);
        self::assertNull($result->error);
        self::assertNotNull($result->table);
        self::assertSame(1, $result->table->classroomId);
        self::assertTrue($result->table->isMinor);
        self::assertSame([
            ['day' => 9, 'date' => '09/03/2020'],
            ['day' => 10, 'date' => '10/03/2020'],
            ['day' => 11, 'date' => '11/03/2020'],
        ], $result->table->scheduleDays);
        self::assertSame([
            ['schedulePerDays' => [1], 'date' => '09/03/2020'],
            ['schedulePerDays' => [1], 'date' => '10/03/2020'],
            ['schedulePerDays' => [1], 'date' => '11/03/2020'],
        ], $result->table->schedulePerDays);

        // Fronteira do available (ExactDate) com relogio em 2020-03-10:
        // dia 9 (anterior) => true; dia 10 (igual) => true; dia 11 (posterior) => false
        $firstStudent = $result->table->students[0];
        self::assertSame(101, $firstStudent->studentId);
        self::assertSame(1, $firstStudent->status);
        self::assertSame('MATRICULADO', $firstStudent->statusLabel);
        self::assertTrue($firstStudent->cells[0]->available);
        self::assertTrue($firstStudent->cells[1]->available);
        self::assertFalse($firstStudent->cells[2]->available);

        // Falta com justificativa nula e celula sem falta continuam com justification === null
        self::assertTrue($firstStudent->cells[0]->fault);
        self::assertNull($firstStudent->cells[0]->justification);
        self::assertFalse($firstStudent->cells[1]->fault);
        self::assertNull($firstStudent->cells[1]->justification);
    }

    public function testMonthModeMajorStageGroupsMultipleSchedulesPerDayAndPreservesJustification(): void
    {
        $repo = $this->createInMemoryRepository();
        $clock = new FixedClock('2020-03-20T12:00:00+00:00');
        $service = new GetFrequencyService($repo, new FaultEligibilityPolicy(), $clock);

        $input = GetFrequencyInput::forMonth([
            'classroom' => '2',
            'year' => '2020',
            'month' => '3',
            'discipline' => '3',
        ]);

        $result = $service->handle($input, $this->adminUser);

        self::assertTrue($result->valid);
        self::assertNotNull($result->table);
        self::assertFalse($result->table->isMinor);
        self::assertSame([
            ['day' => 10, 'date' => '10/03/2020'],
        ], $result->table->scheduleDays);
        self::assertSame([
            ['schedulePerDays' => [1, 2], 'date' => '10/03/2020'],
        ], $result->table->schedulePerDays);

        $firstStudent = $result->table->students[0];
        self::assertCount(2, $firstStudent->cells);
        self::assertTrue($firstStudent->cells[0]->fault);
        self::assertSame('Atestado medico', $firstStudent->cells[0]->justification);
        self::assertFalse($firstStudent->cells[1]->fault);
        self::assertNull($firstStudent->cells[1]->justification);
    }

    public function testDayModeAvailabilityUsesSessionYearAndMonthOnlyBoundary(): void
    {
        $repo = $this->createInMemoryRepository();
        // Relogio fixo em 2020-03-01:
        // - sessao 2020 + mes 02 (anterior): "2020-03-01" >= "2020-02" => true
        // - sessao 2020 + mes 03 (igual):    "2020-03-01" >= "2020-03" => true (mesmo que aula seja dia 10!)
        // - sessao 2020 + mes 04 (posterior):"2020-03-01" >= "2020-04" => false
        // - sessao 2021 + mes 03 (ano futuro):"2020-03-01" >= "2021-03" => false
        $clock = new FixedClock('2020-03-01T12:00:00+00:00');
        $service = new GetFrequencyService($repo, new FaultEligibilityPolicy(), $clock);

        $prevMonth = $service->handle(GetFrequencyInput::forDay(2, '10/02/2020', 3), $this->adminUser);
        self::assertTrue($prevMonth->valid);
        self::assertNotNull($prevMonth->table);
        self::assertTrue($prevMonth->table->students[0]->cells[0]->available);

        $sameMonthFutureDay = $service->handle(GetFrequencyInput::forDay(2, '10/03/2020', 3), $this->adminUser);
        self::assertTrue($sameMonthFutureDay->valid);
        self::assertNotNull($sameMonthFutureDay->table);
        self::assertTrue($sameMonthFutureDay->table->students[0]->cells[0]->available);

        $nextMonth = $service->handle(GetFrequencyInput::forDay(2, '10/04/2020', 3), $this->adminUser);
        self::assertTrue($nextMonth->valid);
        self::assertNotNull($nextMonth->table);
        self::assertFalse($nextMonth->table->students[0]->cells[0]->available);

        $futureSessionUser = new UserContext(
            userId: 10,
            isMachine: false,
            school: '99000001',
            year: 2021,
            roles: ['admin'],
            scopes: [],
        );
        $futureSession = $service->handle(GetFrequencyInput::forDay(2, '10/03/2020', 3), $futureSessionUser);
        self::assertTrue($futureSession->valid);
        self::assertNotNull($futureSession->table);
        self::assertFalse($futureSession->table->students[0]->cells[0]->available);
    }

    /**
     * Divergencia preservada de proposito entre grade mensal e tela do dia:
     * para status 1 (MATRICULADO) com enrollment_date posterior a aula,
     * a grade mensal considera enrollment_date (valid=false) e a tela do dia ignora (valid=true).
     */
    public function testStatus1DivergenceBetweenMonthAndDayModesIsExplicit(): void
    {
        $repo = $this->createInMemoryRepository();
        $clock = new FixedClock('2020-03-20T12:00:00+00:00');
        $service = new GetFrequencyService($repo, new FaultEligibilityPolicy(), $clock);

        $monthResult = $service->handle(
            GetFrequencyInput::forMonth(['classroom' => 2, 'year' => 2020, 'month' => 3, 'discipline' => 3]),
            $this->adminUser,
        );
        $dayResult = $service->handle(
            GetFrequencyInput::forDay(2, '10/03/2020', 3),
            $this->adminUser,
        );

        self::assertNotNull($monthResult->table);
        self::assertNotNull($dayResult->table);

        // Aluno index 1 (ID 102): status 1, matriculado em 20/03/2020 (depois da aula 10/03/2020)
        $monthStudentAfter = $monthResult->table->students[1];
        $dayStudentAfter = $dayResult->table->students[1];

        self::assertSame(102, $monthStudentAfter->studentId);
        self::assertSame(102, $dayStudentAfter->studentId);
        self::assertFalse($monthStudentAfter->cells[0]->valid);
        self::assertTrue($dayStudentAfter->cells[0]->valid);
    }

    public function testInstructorRoleAppliesTitularAndSubstituteFilterOnMonthMode(): void
    {
        $repo = $this->createInMemoryRepository();
        $clock = new FixedClock('2020-03-20T12:00:00+00:00');
        $service = new GetFrequencyService($repo, new FaultEligibilityPolicy(), $clock);

        $titularUser = new UserContext(
            userId: 50,
            isMachine: false,
            school: '99000001',
            year: 2020,
            roles: ['instructor'],
            scopes: [],
        );
        $substituteUser = new UserContext(
            userId: 51,
            isMachine: false,
            school: '99000001',
            year: 2020,
            roles: ['instructor'],
            scopes: [],
        );

        $repo->substituteByUser[50] = false;
        $repo->substituteByUser[51] = true;

        $input = GetFrequencyInput::forMonth(['classroom' => 2, 'year' => 2020, 'month' => 3, 'discipline' => 3]);

        $titularResult = $service->handle($input, $titularUser);
        self::assertSame(false, $repo->lastSubstituteFilter);
        self::assertNotNull($titularResult->table);
        self::assertSame([1], $titularResult->table->schedulePerDays[0]['schedulePerDays']);

        $substituteResult = $service->handle($input, $substituteUser);
        self::assertSame(true, $repo->lastSubstituteFilter);
        self::assertNotNull($substituteResult->table);
        self::assertSame([2], $substituteResult->table->schedulePerDays[0]['schedulePerDays']);

        $service->handle($input, $this->adminUser);
        self::assertNull($repo->lastSubstituteFilter);
    }

    public function testErrorMessagesPreserveExactLegacyWordingForBothModes(): void
    {
        $repo = $this->createInMemoryRepository();
        $clock = new FixedClock('2020-03-20T12:00:00+00:00');
        $service = new GetFrequencyService($repo, new FaultEligibilityPolicy(), $clock);

        // Sem aulas: grade mensal etapa menor (com dois espacos entre Ano e sem)
        $noSchedulesMinorMonth = $service->handle(
            GetFrequencyInput::forMonth(['classroom' => 1, 'year' => 2020, 'month' => 11, 'discipline' => '']),
            $this->adminUser,
        );
        self::assertFalse($noSchedulesMinorMonth->valid);
        self::assertSame('Mês/Ano  sem aula no Quadro de Horário.', $noSchedulesMinorMonth->error);

        // Sem aulas: grade mensal etapa maior
        $noSchedulesMajorMonth = $service->handle(
            GetFrequencyInput::forMonth(['classroom' => 2, 'year' => 2020, 'month' => 11, 'discipline' => 3]),
            $this->adminUser,
        );
        self::assertFalse($noSchedulesMajorMonth->valid);
        self::assertSame('Mês/Ano e Disciplina sem aula no Quadro de Horário.', $noSchedulesMajorMonth->error);

        // Sem aulas: tela do dia
        $noSchedulesDay = $service->handle(
            GetFrequencyInput::forDay(2, '10/11/2020', 3),
            $this->adminUser,
        );
        self::assertFalse($noSchedulesDay->valid);
        self::assertSame(
            'No quadro de horário da turma, não existe dia letivo para este componente curricular/eixo na data selecionada.',
            $noSchedulesDay->error,
        );

        // Sem matriculas: grade mensal vs tela do dia (diferenca de maiusculas em Quadro de Frequencia)
        $noEnrollmentsMonth = $service->handle(
            GetFrequencyInput::forMonth(['classroom' => 3, 'year' => 2020, 'month' => 3, 'discipline' => '']),
            $this->adminUser,
        );
        self::assertFalse($noEnrollmentsMonth->valid);
        self::assertSame('Matricule alunos nesta turma para trazer o Quadro de Frequência.', $noEnrollmentsMonth->error);

        $noEnrollmentsDay = $service->handle(
            GetFrequencyInput::forDay(3, '10/03/2020', null),
            $this->adminUser,
        );
        self::assertFalse($noEnrollmentsDay->valid);
        self::assertSame('Matricule alunos nesta turma para trazer o quadro de frequência.', $noEnrollmentsDay->error);
    }

    public function testThrowsNotFoundWhenClassroomDoesNotExist(): void
    {
        $repo = $this->createInMemoryRepository();
        $service = new GetFrequencyService($repo, new FaultEligibilityPolicy(), new FixedClock('2020-03-20T12:00:00+00:00'));

        $this->expectException(NotFoundException::class);
        $service->handle(
            GetFrequencyInput::forMonth(['classroom' => 999, 'year' => 2020, 'month' => 3]),
            $this->adminUser,
        );
    }

    public function testInputValidationRejectsInvalidMonthAndDayPayloads(): void
    {
        try {
            GetFrequencyInput::forMonth([
                'classroom' => 'abc',
                'year' => '0',
                'month' => '13',
                'discipline' => '-1',
            ]);
            self::fail('Era esperada ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            self::assertArrayHasKey('classroom', $e->errors());
            self::assertArrayHasKey('year', $e->errors());
            self::assertArrayHasKey('month', $e->errors());
            self::assertArrayHasKey('discipline', $e->errors());
        }

        try {
            GetFrequencyInput::forDay(0, '31/02/2020', 'invalida');
            self::fail('Era esperada ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            self::assertArrayHasKey('classroomFk', $e->errors());
            self::assertArrayHasKey('date', $e->errors());
            self::assertArrayHasKey('disciplineFk', $e->errors());
        }
    }

    private function createInMemoryRepository(): InMemoryGetFrequencyRepository
    {
        return new InMemoryGetFrequencyRepository();
    }
}

/**
 * Duble em memoria de `FrequencyRepository` para testes unitarios de leitura.
 *
 * @internal
 */
final class InMemoryGetFrequencyRepository extends FrequencyRepository
{
    public ?bool $lastSubstituteFilter = null;

    /** @var array<int, bool> */
    public array $substituteByUser = [];

    public function findClassroom(int $classroomId): ?array
    {
        return match ($classroomId) {
            1 => ['id' => 1, 'name' => '1 ANO MENOR', 'isMinor' => true],
            2 => ['id' => 2, 'name' => '6 ANO MAIOR', 'isMinor' => false],
            3 => ['id' => 3, 'name' => 'TURMA VAZIA', 'isMinor' => true],
            default => null,
        };
    }

    public function isSubstituteInstructor(int $userId, int $classroomId): bool
    {
        return $this->substituteByUser[$userId] ?? false;
    }

    public function findSchedulesForMonth(
        int $classroomId,
        int $year,
        int $month,
        ?int $disciplineId,
        bool $isMinor,
        ?bool $substituteFilter,
    ): array {
        $this->lastSubstituteFilter = $substituteFilter;

        if ($month === 11) {
            return [];
        }

        if ($classroomId === 1) {
            return [
                ['id' => 11, 'day' => 9, 'month' => 3, 'year' => 2020, 'weekDay' => 1, 'schedule' => 1],
                ['id' => 12, 'day' => 10, 'month' => 3, 'year' => 2020, 'weekDay' => 2, 'schedule' => 1],
                ['id' => 13, 'day' => 11, 'month' => 3, 'year' => 2020, 'weekDay' => 3, 'schedule' => 1],
            ];
        }

        if ($classroomId === 2) {
            $all = [
                ['id' => 21, 'day' => 10, 'month' => 3, 'year' => 2020, 'weekDay' => 2, 'schedule' => 1],
                ['id' => 22, 'day' => 10, 'month' => 3, 'year' => 2020, 'weekDay' => 2, 'schedule' => 2],
            ];
            if ($substituteFilter === false) {
                return [$all[0]];
            }
            if ($substituteFilter === true) {
                return [$all[1]];
            }

            return $all;
        }

        if ($classroomId === 3) {
            return [
                ['id' => 31, 'day' => 10, 'month' => 3, 'year' => 2020, 'weekDay' => 2, 'schedule' => 1],
            ];
        }

        return [];
    }

    public function findSchedulesForDate(
        int $classroomId,
        int $day,
        int $month,
        ?int $disciplineId,
        bool $isMinor,
    ): array {
        if ($month === 11) {
            return [];
        }

        if ($classroomId === 2) {
            return [
                ['id' => 21, 'day' => $day, 'month' => $month, 'year' => 2020, 'weekDay' => 2, 'schedule' => 1],
            ];
        }

        if ($classroomId === 3) {
            return [
                ['id' => 31, 'day' => $day, 'month' => $month, 'year' => 2020, 'weekDay' => 2, 'schedule' => 1],
            ];
        }

        return [];
    }

    public function findEnrollmentsOrderedByStudentName(int $classroomId): array
    {
        if ($classroomId === 3) {
            return [];
        }

        return [
            [
                'studentId' => 101,
                'studentName' => 'ALUNO 01 MATRICULADO ANTES',
                'status' => 1,
                'statusLabel' => 'MATRICULADO',
                'window' => EnrollmentWindow::fromRaw(1, '2020-02-01', null, null, null),
            ],
            [
                'studentId' => 102,
                'studentName' => 'ALUNO 02 MATRICULADO DEPOIS',
                'status' => 1,
                'statusLabel' => 'MATRICULADO',
                'window' => EnrollmentWindow::fromRaw(1, '2020-03-20', null, null, null),
            ],
        ];
    }

    public function findFaultsBySchedules(array $scheduleIds): array
    {
        return [
            11 => [101 => null],
            21 => [101 => 'Atestado medico'],
        ];
    }
}
