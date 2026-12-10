<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\ClassDiary;

use PHPUnit\Framework\TestCase;
use Tag\ClassDiary\Application\GetCourseClassesService;
use Tag\ClassDiary\Application\GetDayClassContentsInput;
use Tag\ClassDiary\Application\GetDayClassContentsService;
use Tag\ClassDiary\Application\GetMonthClassContentsInput;
use Tag\ClassDiary\Application\GetMonthClassContentsService;
use Tag\ClassDiary\Application\ListCourseAbilitiesService;
use Tag\ClassDiary\Application\ListCoursePlansService;
use Tag\ClassDiary\Infrastructure\Yii\ClassContentQueryRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Tests\Unit\Shared\Auth\FixedClock;

/**
 * Testes unitarios dos services de consulta de conteudo ministrado e plano de curso (R4-CLASSDIARY-15).
 */
final class ClassContentQueryServicesTest extends TestCase
{
    private UserContext $adminUser;
    private UserContext $instructorUser;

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
        $this->instructorUser = new UserContext(
            userId: 20,
            isMachine: false,
            school: '99000001',
            year: 2020,
            roles: ['instructor'],
            scopes: [],
        );
    }

    public function testMonthServiceDispatchesNamedQueriesForAdminAndInstructorAcrossStages(): void
    {
        $repo = new InMemoryClassContentQueryRepository();
        $clock = new FixedClock('2020-03-10T12:00:00+00:00');
        $service = new GetMonthClassContentsService($repo, $clock);

        // Admin + menor
        $minorAdmin = $service->handle(
            GetMonthClassContentsInput::fromArray(['classroom' => '1', 'month' => '3', 'year' => '2020', 'discipline' => '']),
            $this->adminUser,
        );
        self::assertTrue($minorAdmin->valid);
        self::assertTrue($minorAdmin->isMinorEducation);
        self::assertSame('month_admin_minor', $repo->lastCourseClassesQuery);
        self::assertSame(2, $minorAdmin->totalClasses);
        self::assertSame(1, $minorAdmin->totalClassContents);
        self::assertTrue($minorAdmin->classContents[10]['available']);
        self::assertFalse($minorAdmin->classContents[11]['available']);
        self::assertArrayHasKey('contents', $minorAdmin->classContents[10]);
        self::assertArrayNotHasKey('contents', $minorAdmin->classContents[11]);

        // Professor + menor
        $service->handle(
            GetMonthClassContentsInput::fromArray(['classroom' => '1', 'month' => '3', 'year' => '2020', 'discipline' => '']),
            $this->instructorUser,
        );
        self::assertSame('month_instructor_minor', $repo->lastCourseClassesQuery);

        // Admin + maior
        $majorAdmin = $service->handle(
            GetMonthClassContentsInput::fromArray(['classroom' => '2', 'month' => '3', 'year' => '2020', 'discipline' => '3']),
            $this->adminUser,
        );
        self::assertTrue($majorAdmin->valid);
        self::assertFalse($majorAdmin->isMinorEducation);
        self::assertSame('month_admin_major', $repo->lastCourseClassesQuery);

        // Professor + maior
        $service->handle(
            GetMonthClassContentsInput::fromArray(['classroom' => '2', 'month' => '3', 'year' => '2020', 'discipline' => '3']),
            $this->instructorUser,
        );
        self::assertSame('month_instructor_major', $repo->lastCourseClassesQuery);
    }

    public function testMonthServiceReturnsLegacyErrorWhenNoSchedulesExist(): void
    {
        $repo = new InMemoryClassContentQueryRepository();
        $service = new GetMonthClassContentsService($repo, new FixedClock('2020-03-10T12:00:00+00:00'));

        $minorEmpty = $service->handle(
            GetMonthClassContentsInput::fromArray(['classroom' => '1', 'month' => '11', 'year' => '2020', 'discipline' => '']),
            $this->adminUser,
        );
        self::assertFalse($minorEmpty->valid);
        self::assertSame('Mês/Ano  sem aula no Quadro de Horário.', $minorEmpty->error);

        $majorEmpty = $service->handle(
            GetMonthClassContentsInput::fromArray(['classroom' => '2', 'month' => '11', 'year' => '2020', 'discipline' => '3']),
            $this->adminUser,
        );
        self::assertFalse($majorEmpty->valid);
        self::assertSame('Mês/Ano e Disciplina sem aula no Quadro de Horário.', $majorEmpty->error);
    }

    public function testDayServiceReturnsNullCourseClassesForNonInstructorAndQueriesForInstructor(): void
    {
        $repo = new InMemoryClassContentQueryRepository();
        $service = new GetDayClassContentsService($repo);

        // Nao professor: courseClasses === [] explicitamente (issue #1398 resolvida)
        $adminResult = $service->handle(
            GetDayClassContentsInput::fromArray(1, '10/03/2020', 3),
            $this->adminUser,
        );
        self::assertTrue($adminResult->valid);
        self::assertSame([], $adminResult->courseClasses);
        self::assertSame([101], $adminResult->classContents);

        // Professor menor
        $minorInst = $service->handle(
            GetDayClassContentsInput::fromArray(1, '10/03/2020', 3),
            $this->instructorUser,
        );
        self::assertTrue($minorInst->valid);
        self::assertSame('day_instructor_minor', $repo->lastCourseClassesQuery);
        self::assertIsArray($minorInst->courseClasses);

        // Professor maior
        $majorInst = $service->handle(
            GetDayClassContentsInput::fromArray(2, '10/03/2020', 3),
            $this->instructorUser,
        );
        self::assertTrue($majorInst->valid);
        self::assertSame('day_instructor_major', $repo->lastCourseClassesQuery);

        // Sem aula na data
        $empty = $service->handle(
            GetDayClassContentsInput::fromArray(1, '10/11/2020', 3),
            $this->instructorUser,
        );
        self::assertFalse($empty->valid);
        self::assertSame('Não existe quadro de horário com dias letivos para o mês selecionado.', $empty->error);
    }

    public function testListCoursePlansAbilitiesAndGetCourseClassesWithSparseOrder(): void
    {
        $repo = new InMemoryClassContentQueryRepository();

        $plans = (new ListCoursePlansService($repo))->handle(3, 14, $this->instructorUser);
        self::assertSame([10 => 'PLANO A'], $plans);

        $abilities = (new ListCourseAbilitiesService($repo))->handle(3, 14);
        self::assertSame([70 => '(EF01MA01) Contar'], $abilities);

        // Ordens com salto (1 e 3 -> indices 0 e 2) preservadas como array associativo
        $accordion = (new GetCourseClassesService($repo))->handle(10);
        self::assertSame([0, 2], array_keys($accordion['data']));
        self::assertSame(1, $accordion['data'][0]['class']);
        self::assertSame(3, $accordion['data'][2]['class']);
    }

    public function testNotFoundAndValidationErrors(): void
    {
        $repo = new InMemoryClassContentQueryRepository();

        try {
            (new GetMonthClassContentsService($repo, new FixedClock()))->handle(
                GetMonthClassContentsInput::fromArray(['classroom' => '999', 'month' => '3', 'year' => '2020']),
                $this->adminUser,
            );
            self::fail('Era esperada NotFoundException.');
        } catch (NotFoundException) {
            self::assertTrue(true);
        }

        try {
            (new GetDayClassContentsService($repo))->handle(
                GetDayClassContentsInput::fromArray(999, '10/03/2020', 3),
                $this->adminUser,
            );
            self::fail('Era esperada NotFoundException.');
        } catch (NotFoundException) {
            self::assertTrue(true);
        }

        try {
            GetMonthClassContentsInput::fromArray(['classroom' => '0', 'month' => '13', 'year' => 'abc', 'discipline' => '-1']);
            self::fail('Era esperada ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            self::assertArrayHasKey('classroom', $e->errors());
            self::assertArrayHasKey('month', $e->errors());
            self::assertArrayHasKey('year', $e->errors());
            self::assertArrayHasKey('discipline', $e->errors());
        }

        try {
            GetDayClassContentsInput::fromArray(0, '31/02/2020', 'bad');
            self::fail('Era esperada ValidationFailedException.');
        } catch (ValidationFailedException $e) {
            self::assertArrayHasKey('classroomFk', $e->errors());
            self::assertArrayHasKey('date', $e->errors());
            self::assertArrayHasKey('disciplineFk', $e->errors());
        }
    }
}

/**
 * @internal
 */
final class InMemoryClassContentQueryRepository extends ClassContentQueryRepository
{
    public string $lastCourseClassesQuery = '';

    public function findClassroom(int $classroomId): ?array
    {
        return match ($classroomId) {
            1 => ['id' => 1, 'name' => '1 ANO MENOR', 'modalityFk' => 14, 'isMinor' => true],
            2 => ['id' => 2, 'name' => '6 ANO MAIOR', 'modalityFk' => 19, 'isMinor' => false],
            default => null,
        };
    }

    public function isSubstituteInstructor(int $userId, int $classroomId): bool
    {
        return false;
    }

    public function findMonthSchedules(
        int $classroomId,
        int $month,
        int $year,
        ?int $disciplineId,
        bool $isMinor,
        ?bool $substituteFilter,
    ): array {
        if ($month === 11) {
            return [];
        }

        return [
            ['id' => 11, 'day' => 10, 'month' => $month, 'year' => $year, 'classroomId' => $classroomId, 'disciplineFk' => $disciplineId, 'diary' => 'Diario 10'],
            ['id' => 12, 'day' => 11, 'month' => $month, 'year' => $year, 'classroomId' => $classroomId, 'disciplineFk' => $disciplineId, 'diary' => null],
        ];
    }

    public function findDaySchedule(int $classroomId, int $day, int $month, ?int $disciplineId, bool $isMinor): ?array
    {
        if ($month === 11) {
            return null;
        }

        return ['id' => 11, 'day' => $day, 'month' => $month, 'year' => 2020, 'classroomId' => $classroomId, 'disciplineFk' => $disciplineId];
    }

    public function findStudentsByClassroom(int $classroomId): array
    {
        return [['id' => 501, 'name' => 'ALUNO 01']];
    }

    public function findStudentDiariesForSchedule(int $scheduleId): array
    {
        return $scheduleId === 11 ? [501 => 'Obs 10'] : [];
    }

    public function findMonthDayCourseClassIds(int $classroomId, int $year, int $month, int $day, ?int $disciplineId): array
    {
        return $day === 10 ? [101] : [];
    }

    public function findDayScheduleCourseClassIds(int $scheduleId): array
    {
        return [101];
    }

    public function countMonthClasses(int $classroomId, int $month, int $year, ?int $disciplineId): int
    {
        return $disciplineId === null ? 2 : 4;
    }

    public function countMonthClassContents(int $classroomId, int $month, int $year, ?int $disciplineId): int
    {
        return $disciplineId === null ? 1 : 3;
    }

    public function courseClassesForMonthInstructorMajor(string $schoolInep, ?int $modalityFk, ?int $disciplineId, int $userId, int $year): array
    {
        $this->lastCourseClassesQuery = 'month_instructor_major';

        return [['id' => 101, 'cpname' => 'PLANO', 'cpid' => 10]];
    }

    public function courseClassesForMonthInstructorMinor(string $schoolInep, ?int $modalityFk, int $userId, int $year): array
    {
        $this->lastCourseClassesQuery = 'month_instructor_minor';

        return [['id' => 101, 'cpname' => 'PLANO', 'cpid' => 10]];
    }

    public function courseClassesForMonthAdminMajor(string $schoolInep, ?int $modalityFk, ?int $disciplineId, int $year): array
    {
        $this->lastCourseClassesQuery = 'month_admin_major';

        return [['id' => 101, 'cpname' => 'PLANO', 'cpid' => 10]];
    }

    public function courseClassesForMonthAdminMinor(string $schoolInep, ?int $modalityFk, int $year): array
    {
        $this->lastCourseClassesQuery = 'month_admin_minor';

        return [['id' => 101, 'cpname' => 'PLANO', 'cpid' => 10]];
    }

    public function courseClassesForDayInstructorMinor(string $schoolInep, ?int $modalityFk, int $userId, ?int $sessionYear): array
    {
        $this->lastCourseClassesQuery = 'day_instructor_minor';

        return [['id' => 101, 'cpname' => 'PLANO']];
    }

    public function courseClassesForDayInstructorMajor(string $schoolInep, ?int $modalityFk, ?int $disciplineId, int $userId): array
    {
        $this->lastCourseClassesQuery = 'day_instructor_major';

        return [['id' => 101, 'cpname' => 'PLANO']];
    }

    public function listCoursePlans(int $userId, int $year, string $schoolInep, ?int $disciplineId, int $stageId): array
    {
        return [10 => 'PLANO A'];
    }

    public function listCourseAbilities(?int $disciplineId, int $stageId): array
    {
        return [70 => '(EF01MA01) Contar'];
    }

    public function findCourseClassesForAccordion(int $coursePlanId): array
    {
        return [
            0 => ['class' => 1, 'courseClassId' => 101, 'objective' => null, 'types' => [], 'resources' => [], 'abilities' => [], 'deleteButton' => ''],
            2 => ['class' => 3, 'courseClassId' => 103, 'objective' => null, 'types' => [], 'resources' => [], 'abilities' => [], 'deleteButton' => 'js-unavailable'],
        ];
    }
}
