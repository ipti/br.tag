<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\ClassDiary;

use PHPUnit\Framework\TestCase;
use Tag\ClassDiary\Application\ListDiaryClassroomsInput;
use Tag\ClassDiary\Application\ListDiaryClassroomsService;
use Tag\ClassDiary\Domain\DiaryClassroomCard;
use Tag\ClassDiary\Domain\DiaryClassroomOption;
use Tag\ClassDiary\Infrastructure\Yii\DiaryClassroomRepository;
use Tag\Shared\Auth\UserContext;

/**
 * Testes unitarios de `ListDiaryClassroomsInput`, `ListDiaryClassroomsResult`,
 * `ListDiaryClassroomsService` e DTOs de turma do diario (R4-CLASSDIARY-16).
 */
final class ListDiaryClassroomsServiceTest extends TestCase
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

    public function testHomeModeReturnsUnifiedShapeForInstructorAndNonInstructor(): void
    {
        $repo = new InMemoryDiaryClassroomRepository();
        $service = new ListDiaryClassroomsService($repo);

        $instResult = $service->handle(ListDiaryClassroomsInput::forHome('3'), $this->instructorUser);
        $instPayload = $instResult->toHomeArray();
        self::assertTrue($instPayload['valid']);
        self::assertSame(3, $repo->lastDisciplineId);
        self::assertCount(1, $instPayload['classrooms']);
        self::assertSame('PROFESSOR A', $instPayload['classrooms'][0]['instructor_name']);
        self::assertCount(1, $instPayload['minorSchoolingClassroom']);
        self::assertSame('14', $instPayload['minorSchoolingClassroom'][0]['stage_fk']);

        $adminResult = $service->handle(ListDiaryClassroomsInput::forHome(''), $this->adminUser);
        $adminPayload = $adminResult->toHomeArray();
        self::assertTrue($adminPayload['valid']);
        self::assertNull($repo->lastDisciplineId);
        self::assertCount(1, $adminPayload['classrooms']);
        self::assertNull($adminPayload['classrooms'][0]['instructor_name']);
        self::assertCount(1, $adminPayload['minorSchoolingClassroom']);
    }

    public function testHomeModeEmptyListsReturnEmptyArraysNeverNull(): void
    {
        $repo = new InMemoryDiaryClassroomRepository();
        $repo->returnEmpty = true;
        $service = new ListDiaryClassroomsService($repo);

        $payload = $service->handle(ListDiaryClassroomsInput::forHome(null), $this->adminUser)->toHomeArray();
        self::assertSame([
            'valid' => true,
            'classrooms' => [],
            'minorSchoolingClassroom' => [],
        ], $payload);
    }

    public function testPageModeDispatchesByRoleAndListsInstructorDisciplines(): void
    {
        $repo = new InMemoryDiaryClassroomRepository();
        $service = new ListDiaryClassroomsService($repo);

        $adminOptions = $service->handle(ListDiaryClassroomsInput::forPage(), $this->adminUser)->options;
        self::assertCount(2, $adminOptions);
        self::assertSame('14', $adminOptions[0]->edcenso_stage_vs_modality_fk);

        $instOptions = $service->handle(ListDiaryClassroomsInput::forPage(), $this->instructorUser)->options;
        self::assertCount(1, $instOptions);
        self::assertSame('TURMA PROF', $instOptions[0]->name);

        self::assertSame([3 => 'Matemática'], $service->listInstructorDisciplines($this->instructorUser));
    }
}

/**
 * @internal
 */
final class InMemoryDiaryClassroomRepository extends DiaryClassroomRepository
{
    public bool $returnEmpty = false;
    public ?int $lastDisciplineId = null;

    public function findPageClassroomsForInstructor(int $userId, string $schoolInep, int $year): array
    {
        return [new DiaryClassroomOption(1, 'TURMA PROF', '14')];
    }

    public function findPageClassroomsForNonInstructor(string $schoolInep, int $year): array
    {
        return [
            new DiaryClassroomOption(1, 'TURMA A', '14'),
            new DiaryClassroomOption(2, 'TURMA B', '19'),
        ];
    }

    public function findHomeMajorClassroomsForInstructor(int $userId, int $year, ?int $disciplineId): array
    {
        $this->lastDisciplineId = $disciplineId;
        if ($this->returnEmpty) {
            return [];
        }

        return [new DiaryClassroomCard(2, 19, 'PROFESSOR A', 3, 'Matemática', '6º Ano', 'TURMA 6 ANO')];
    }

    public function findHomeMinorClassroomsForInstructor(int $userId, int $year): array
    {
        if ($this->returnEmpty) {
            return [];
        }

        return [new DiaryClassroomCard(1, '14', null, null, null, '1º Ano', 'TURMA 1 ANO')];
    }

    public function findHomeMajorClassroomsForNonInstructor(string $schoolInep, int $year, ?int $disciplineId): array
    {
        $this->lastDisciplineId = $disciplineId;
        if ($this->returnEmpty) {
            return [];
        }

        return [new DiaryClassroomCard(2, 19, null, 3, 'Matemática', '6º Ano', 'TURMA 6 ANO')];
    }

    public function findHomeMinorClassroomsForNonInstructor(string $schoolInep, int $year): array
    {
        if ($this->returnEmpty) {
            return [];
        }

        return [new DiaryClassroomCard(1, '14', null, null, null, '1º Ano', 'TURMA 1 ANO')];
    }

    public function findInstructorDisciplines(int $userId, int $year): array
    {
        return [3 => 'Matemática'];
    }
}
