<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\ClassDiary\Support;

use Tag\ClassDiary\Domain\ClassroomAccessFacts;
use Tag\ClassDiary\Infrastructure\Yii\ClassroomAccessRepository;

/**
 * Repositório em memória para testes unitários do AuthorizeClassroomAccessService.
 */
class InMemoryClassroomAccessRepository extends ClassroomAccessRepository
{
    /** @var array<int, ClassroomAccessFacts> */
    private array $classrooms = [];

    /**
     * @param array<int, ClassroomAccessFacts> $classrooms mapa de classroomId => fatos
     */
    public function __construct(array $classrooms = [])
    {
        $this->classrooms = $classrooms;
    }

    public function findFacts(int $classroomId, int $userId): ?ClassroomAccessFacts
    {
        return $this->classrooms[$classroomId] ?? null;
    }

    public function addClassroom(int $classroomId, ClassroomAccessFacts $facts): void
    {
        $this->classrooms[$classroomId] = $facts;
    }
}
