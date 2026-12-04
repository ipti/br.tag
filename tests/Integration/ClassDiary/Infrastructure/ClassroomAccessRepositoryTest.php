<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\Infrastructure;

use Classroom;
use InstructorIdentification;
use InstructorTeachingData;
use PHPUnit\Framework\Attributes\CoversClass;
use Tag\ClassDiary\Infrastructure\Yii\ClassroomAccessRepository;
use Tag\Tests\Support\IntegrationTestCase;
use Yii;

/**
 * Teste de integração do ClassroomAccessRepository com MySQL de teste.
 *
 * Usa transações para isolar cada teste (rollback no tearDown).
 * Cria fixtures para:
 * - Duas escolas diferentes
 * - Dois anos diferentes
 * - Professor com duas linhas de ensino na mesma turma (deve retornar um só resultado)
 */
#[CoversClass(ClassroomAccessRepository::class)]
class ClassroomAccessRepositoryTest extends IntegrationTestCase
{
    private ClassroomAccessRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = new ClassroomAccessRepository();
    }

    public function testFindFactsReturnsNullForNonExistentClassroom(): void
    {
        $facts = $this->repository->findFacts(999999, 1);
        self::assertNull($facts);
    }

    public function testFindFactsReturnsSchoolAndYear(): void
    {
        $classroom = $this->createClassroom('123456', 2026);

        $facts = $this->repository->findFacts((int) $classroom->getAttribute('id'), 1);

        self::assertNotNull($facts);
        self::assertSame('123456', $facts->schoolInep);
        self::assertSame(2026, $facts->year);
        self::assertFalse($facts->userTeachesInClassroom);
    }

    public function testFindFactsReturnsDifferentSchools(): void
    {
        $classroom1 = $this->createClassroom('111111', 2026);
        $classroom2 = $this->createClassroom('222222', 2026);

        $facts1 = $this->repository->findFacts((int) $classroom1->getAttribute('id'), 1);
        $facts2 = $this->repository->findFacts((int) $classroom2->getAttribute('id'), 1);

        self::assertNotNull($facts1);
        self::assertNotNull($facts2);
        self::assertSame('111111', $facts1->schoolInep);
        self::assertSame('222222', $facts2->schoolInep);
    }

    public function testFindFactsReturnsDifferentYears(): void
    {
        $classroom1 = $this->createClassroom('123456', 2025);
        $classroom2 = $this->createClassroom('123456', 2026);

        $facts1 = $this->repository->findFacts((int) $classroom1->getAttribute('id'), 1);
        $facts2 = $this->repository->findFacts((int) $classroom2->getAttribute('id'), 1);

        self::assertNotNull($facts1);
        self::assertNotNull($facts2);
        self::assertSame(2025, $facts1->year);
        self::assertSame(2026, $facts2->year);
    }

    public function testFindFactsReturnsTrueWhenUserTeachesInClassroom(): void
    {
        $classroom = $this->createClassroom('123456', 2026);
        $instructor = $this->createInstructor(100);
        $this->createTeachingData($instructor, $classroom);

        $facts = $this->repository->findFacts((int) $classroom->getAttribute('id'), 100);

        self::assertNotNull($facts);
        self::assertTrue($facts->userTeachesInClassroom);
    }

    public function testFindFactsReturnsFalseWhenUserDoesNotTeachInClassroom(): void
    {
        $classroom = $this->createClassroom('123456', 2026);
        $instructor = $this->createInstructor(100);
        $this->createTeachingData($instructor, $classroom);

        // Usuário 200 não leciona na turma
        $facts = $this->repository->findFacts((int) $classroom->getAttribute('id'), 200);

        self::assertNotNull($facts);
        self::assertFalse($facts->userTeachesInClassroom);
    }

    public function testFindFactsReturnsSingleResultWithDuplicateTeachingData(): void
    {
        $classroom = $this->createClassroom('123456', 2026);
        $instructor = $this->createInstructor(100);

        // Duas linhas de ensino para o mesmo professor na mesma turma
        $this->createTeachingData($instructor, $classroom);
        $this->createTeachingData($instructor, $classroom);

        $facts = $this->repository->findFacts((int) $classroom->getAttribute('id'), 100);

        self::assertNotNull($facts);
        self::assertTrue($facts->userTeachesInClassroom);
    }

    private function createClassroom(string $schoolInep, int $year): Classroom
    {
        $classroom = new Classroom();
        $classroom->setAttribute('school_inep_fk', $schoolInep);
        $classroom->setAttribute('school_year', $year);
        $classroom->setAttribute('name', 'Turma Teste');
        $classroom->setAttribute('turn', 1);
        $classroom->setAttribute('modality', 1);
        $classroom->setAttribute('schooling', 1);
        $classroom->setAttribute('period', 1);
        $classroom->setAttribute('organization_form', 1);
        $classroom->setAttribute('pedagogical_mediation_type', 1);
        $classroom->setAttribute('assistance_type', 1);
        $classroom->setAttribute('register_type', 1);
        $classroom->setAttribute('create_date', date('Y-m-d H:i:s'));

        if (!$classroom->save(false)) {
            throw new \RuntimeException('Failed to create classroom: ' . implode(', ', $classroom->getErrors()['id'] ?? ['unknown']));
        }

        return $classroom;
    }

    private function createInstructor(int $userId): InstructorIdentification
    {
        $instructor = new InstructorIdentification();
        $instructor->setAttribute('users_fk', $userId);
        $instructor->setAttribute('name', 'Professor Teste');

        if (!$instructor->save(false)) {
            throw new \RuntimeException('Failed to create instructor');
        }

        return $instructor;
    }

    private function createTeachingData(InstructorIdentification $instructor, Classroom $classroom): InstructorTeachingData
    {
        $teachingData = new InstructorTeachingData();
        $teachingData->setAttribute('instructor_fk', $instructor->getAttribute('id'));
        $teachingData->setAttribute('classroom_id_fk', $classroom->getAttribute('id'));

        if (!$teachingData->save(false)) {
            throw new \RuntimeException('Failed to create teaching data');
        }

        return $teachingData;
    }
}
