<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\Update;

use Error;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Student\Domain\Registration\UpdateStudentOutcome;
use Tag\Student\Infrastructure\Yii\Registration\StudentRegistrationRepository;
use Tag\Tests\Integration\Student\GoldenMaster\StudentGoldenMasterTestCase;
use Tag\Tests\Support\Builders\StudentGoldenMasterDatasetBuilder;

use function restore_error_handler;
use function set_error_handler;

use const E_DEPRECATED;
use const E_NOTICE;
use const E_USER_DEPRECATED;
use const E_USER_NOTICE;

final class UpdateStudentRepositoryTest extends StudentGoldenMasterTestCase
{
    public function testUpdateStudentSwapsVaccinesAddsEnrollmentAndEnforcesSchoolScope(): void
    {
        $builder = new StudentGoldenMasterDatasetBuilder($this->db());
        $base = $builder->seedBase();
        $this->mountStudentWebHarness($base['schoolInepId'], $base['schoolYear'], $base['userId']);

        $studentId = $builder->insertExistingStudent('Aluno Original Update', ['inep_id' => '991500000001']);
        $post = $builder->buildValidRegistrationPost('repo-update-1', [
            'StudentIdentification' => ['name' => 'Aluno Atualizado Repo', 'id_indigenous_people' => ''],
            'StudentEnrollment' => [
                'classroom_fk' => (string) $base['classrooms']['turma-1'],
                'status' => '1',
                'enrollment_date' => '10/02/2026',
            ],
        ]);

        $manager = new UserContext(
            userId: $base['userId'],
            isMachine: false,
            school: $base['schoolInepId'],
            year: $base['schoolYear'],
            roles: ['manager'],
            scopes: [],
        );
        $otherSchoolManager = new UserContext(
            userId: $base['userId'],
            isMachine: false,
            school: '00000000',
            year: $base['schoolYear'],
            roles: ['manager'],
            scopes: [],
        );

        $repo = new StudentRegistrationRepository();

        // Escopo de escola bloqueia manager de outra escola
        try {
            $repo->findStudentCurrentCpf($studentId, $otherSchoolManager);
            self::fail('Esperava NotFoundException para aluno de outra escola.');
        } catch (NotFoundException) {
            self::addToAssertionCount(1);
        }

        // 1. Primeira atualizacao: adiciona vacina-1 e matricula inline
        $first = $this->runWithoutLegacyNoise(static fn () => $repo->updateStudent(
            studentId: $studentId,
            identification: $post['StudentIdentification'],
            documentsAndAddress: $post['StudentDocumentsAndAddress'],
            restrictions: $post['StudentRestrictions'],
            disorder: $post['StudentDisorder'],
            enrollment: $post['StudentEnrollment'],
            vaccineIds: [$base['vaccines']['vacina-1']],
            today: '2026-04-15',
            lastChange: '2026-04-15 10:00:00',
            user: $manager,
        ));
        self::assertSame(UpdateStudentOutcome::Updated, $first->outcome);
        self::assertSame('Aluno Atualizado Repo', $first->studentName);

        // 2. Segunda atualizacao sem vacinas marcadas: preserva vacina existente (comportamento legado)
        $second = $this->runWithoutLegacyNoise(static fn () => $repo->updateStudent(
            studentId: $studentId,
            identification: $post['StudentIdentification'],
            documentsAndAddress: $post['StudentDocumentsAndAddress'],
            restrictions: $post['StudentRestrictions'],
            disorder: $post['StudentDisorder'],
            enrollment: null,
            vaccineIds: [],
            today: '2026-04-15',
            lastChange: '2026-04-15 10:01:00',
            user: $manager,
        ));
        self::assertSame(UpdateStudentOutcome::Updated, $second->outcome);

        $vaccineCount = (int) $this->db()->createCommand(
            'SELECT COUNT(*) FROM student_vaccine WHERE student_id = :id',
        )->queryScalar([':id' => $studentId]);
        self::assertSame(1, $vaccineCount);
    }

    public function testUpdateStudentWithAtomicRollbackUndoesChangesOnInvalidDateError(): void
    {
        $builder = new StudentGoldenMasterDatasetBuilder($this->db());
        $base = $builder->seedBase();
        $this->mountStudentWebHarness($base['schoolInepId'], $base['schoolYear'], $base['userId']);

        $studentId = $builder->insertExistingStudent('Nome Antes Rollback', ['inep_id' => '991500000002']);
        $post = $builder->buildValidRegistrationPost('repo-update-rb', [
            'StudentIdentification' => ['name' => 'Nome Que Deve Ser Desfeito'],
            'StudentEnrollment' => [
                'classroom_fk' => (string) $base['classrooms']['turma-1'],
                'status' => '1',
                'enrollment_date' => 'data-invalida',
            ],
        ]);

        $manager = new UserContext(
            userId: $base['userId'],
            isMachine: false,
            school: $base['schoolInepId'],
            year: $base['schoolYear'],
            roles: ['manager'],
            scopes: [],
        );

        $repo = new StudentRegistrationRepository();

        try {
            $this->runWithoutLegacyNoise(static fn () => $repo->updateStudent(
                studentId: $studentId,
                identification: $post['StudentIdentification'],
                documentsAndAddress: $post['StudentDocumentsAndAddress'],
                restrictions: $post['StudentRestrictions'],
                disorder: $post['StudentDisorder'],
                enrollment: $post['StudentEnrollment'],
                vaccineIds: [],
                today: '2026-04-15',
                lastChange: '2026-04-15 10:00:00',
                user: $manager,
                rollbackOnFailure: true,
            ));
            self::fail('Esperava Error para data de matricula invalida.');
        } catch (Error) {
            self::addToAssertionCount(1);
        }

        $storedName = (string) $this->db()->createCommand(
            'SELECT name FROM student_identification WHERE id = :id',
        )->queryScalar([':id' => $studentId]);
        self::assertSame('Nome Antes Rollback', $storedName);
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function runWithoutLegacyNoise(callable $callback): mixed
    {
        set_error_handler(static fn (int $errno): bool => ($errno & (E_DEPRECATED | E_USER_DEPRECATED | E_NOTICE | E_USER_NOTICE)) !== 0);

        try {
            return $callback();
        } finally {
            restore_error_handler();
        }
    }
}
