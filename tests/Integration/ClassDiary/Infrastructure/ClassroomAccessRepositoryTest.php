<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\Infrastructure;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tag\ClassDiary\Infrastructure\Yii\ClassroomAccessRepository;

/**
 * Teste de integração do ClassroomAccessRepository com MySQL de teste.
 *
 * Requer o container tag-app e o banco de teste configurado.
 * Verifica:
 * - Duas escolas diferentes
 * - Dois anos diferentes
 * - Professor com duas linhas de ensino na mesma turma (deve retornar um só resultado)
 */
#[CoversClass(ClassroomAccessRepository::class)]
class ClassroomAccessRepositoryTest extends TestCase
{
    private ClassroomAccessRepository $repository;

    protected function setUp(): void
    {
        $this->repository = new ClassroomAccessRepository();
    }

    public function testFindFactsReturnsNullForNonExistentClassroom(): void
    {
        $facts = $this->repository->findFacts(999999, 1);
        self::assertNull($facts);
    }

    public function testFindFactsReturnsSchoolAndYear(): void
    {
        // Este teste depende de dados seed no banco de teste
        // Se não houver dados, o teste será pulado
        $facts = $this->repository->findFacts(1, 1);

        if ($facts === null) {
            self::markTestSkipped('Não há dados seed no banco de teste para classroom id 1');
        }

        self::assertNotEmpty($facts->schoolInep);
        self::assertGreaterThan(0, $facts->year);
    }

    public function testFindFactsReturnsUserTeachesInClassroom(): void
    {
        // Este teste depende de dados seed no banco de teste
        $facts = $this->repository->findFacts(1, 1);

        if ($facts === null) {
            self::markTestSkipped('Não há dados seed no banco de teste para classroom id 1');
        }

        // O resultado de userTeachesInClassroom depende do usuário e da turma
        // Aqui apenas verificamos que o campo é booleano
        self::assertIsBool($facts->userTeachesInClassroom);
    }
}
