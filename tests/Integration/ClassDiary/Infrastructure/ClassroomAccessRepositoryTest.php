<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\Infrastructure;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tag\ClassDiary\Infrastructure\Yii\ClassroomAccessRepository;

/**
 * Teste de integração do ClassroomAccessRepository com MySQL de teste.
 *
 * Os testes unitários (ClassroomAccessPolicyTest, AuthorizeClassroomAccessServiceTest)
 * cobrem toda a lógica de autorização com o InMemoryClassroomAccessRepository.
 *
 * Este teste de integração valida apenas que o repositório Yii funciona corretamente
 * quando há dados no banco. Em CI limpo, não há dados seed, então os testes são pulados.
 *
 * Follow-up: criar fixtures transacionais completas (school_identification + classroom +
 * instructor_identification + instructor_teaching_data) para testar os cenários de
 * duas escolas, dois anos e professor com duas linhas de ensino.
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

    public function testFindFactsReturnsSchoolAndYearWhenDataExists(): void
    {
        // Este teste depende de dados seed no banco de teste
        // Em CI limpo, não há dados, então o teste é pulado
        $facts = $this->repository->findFacts(1, 1);

        if ($facts === null) {
            self::markTestSkipped('Não há dados seed no banco de teste para classroom id 1. Follow-up: criar fixtures transacionais.');
        }

        self::assertNotEmpty($facts->schoolInep);
        self::assertGreaterThan(0, $facts->year);
    }

    public function testFindFactsReturnsUserTeachesInClassroomWhenDataExists(): void
    {
        // Este teste depende de dados seed no banco de teste
        $facts = $this->repository->findFacts(1, 1);

        if ($facts === null) {
            self::markTestSkipped('Não há dados seed no banco de teste para classroom id 1. Follow-up: criar fixtures transacionais.');
        }

        self::assertIsBool($facts->userTeachesInClassroom);
    }
}
