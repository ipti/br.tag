<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Classroom\Domain\ClassroomDeletionPolicy;

final class ClassroomDeletionPolicyTest extends TestCase
{
    /**
     * As quatro combinações de matrículas e vínculos de professor (mais as quantidades maiores que um).
     *
     * @return iterable<string, array{int, int, string|null}>
     */
    public static function refusalProvider(): iterable
    {
        yield 'no enrollments and no teachers: can be deleted' => [0, 0, null];
        yield 'only enrollments' => [1, 0, 'Não foi possível excluir a turma porque existem alunos matriculados.'];
        yield 'only teachers' => [0, 1, 'Não se pode remover turma com professores vinculados.'];
        yield 'enrollments and teachers: both refusals combined' => [
            1,
            1,
            'Não foi possível excluir a turma porque existem alunos matriculados. Não se pode remover turma com professores vinculados.',
        ];
        yield 'many enrollments' => [30, 0, 'Não foi possível excluir a turma porque existem alunos matriculados.'];
        yield 'many teachers' => [0, 5, 'Não se pode remover turma com professores vinculados.'];
    }

    #[DataProvider('refusalProvider')]
    public function testRefusalFollowsTheOrderOfTheLegacyChecks(int $enrollments, int $teachers, ?string $expected): void
    {
        self::assertSame($expected, ClassroomDeletionPolicy::refusal($enrollments, $teachers));
    }

    public function testMessagesAreExactlyTheLegacyOnes(): void
    {
        self::assertSame('Não foi possível excluir a turma porque existem alunos matriculados.', ClassroomDeletionPolicy::ENROLLMENTS_MESSAGE);
        self::assertSame('Não se pode remover turma com professores vinculados.', ClassroomDeletionPolicy::TEACHERS_MESSAGE);
    }
}
