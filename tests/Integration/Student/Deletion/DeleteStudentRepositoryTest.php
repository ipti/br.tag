<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\Deletion;

use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Student\Infrastructure\Yii\Deletion\StudentDeletionRepository;
use Tag\Tests\Integration\Student\GoldenMaster\StudentGoldenMasterTestCase;
use Tag\Tests\Support\Builders\StudentGoldenMasterDatasetBuilder;
use Throwable;

final class DeleteStudentRepositoryTest extends StudentGoldenMasterTestCase
{
    public function testDeleteStudentCascadeRemovesStudentAndEnforcesScope(): void
    {
        $builder = new StudentGoldenMasterDatasetBuilder($this->db());
        $base = $builder->seedBase();
        $this->mountStudentWebHarness($base['schoolInepId'], $base['schoolYear'], $base['userId']);

        $studentId = $builder->insertExistingStudent('Aluno Delete Repo', ['inep_id' => '991700000001']);
        $this->db()->createCommand()->insert('student_enrollment', [
            'school_inep_id_fk' => $base['schoolInepId'],
            'student_fk' => $studentId,
            'classroom_fk' => $base['classrooms']['turma-1'],
            'status' => 1,
            'enrollment_date' => '2026-02-01',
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

        $repo = new StudentDeletionRepository();

        try {
            $repo->assertScopedStudentExists($studentId, $otherSchoolManager);
            self::fail('Esperava NotFoundException para aluno de outra escola.');
        } catch (NotFoundException) {
            self::addToAssertionCount(1);
        }

        $repo->assertScopedStudentExists($studentId, $manager);
        self::assertTrue($repo->deleteStudentCascade($studentId, rollbackOnFailure: true));

        $remaining = (int) $this->db()->createCommand(
            'SELECT COUNT(*) FROM student_identification WHERE id = :id',
        )->queryScalar([':id' => $studentId]);
        self::assertSame(0, $remaining);
    }

    public function testDeleteStudentCascadeRollsBackWhenFkBlocksStudentDeletion(): void
    {
        $builder = new StudentGoldenMasterDatasetBuilder($this->db());
        $base = $builder->seedBase();
        $this->mountStudentWebHarness($base['schoolInepId'], $base['schoolYear'], $base['userId']);

        $studentId = $builder->insertExistingStudent('Aluno Delete Rollback', ['inep_id' => '991700000002']);
        $this->db()->createCommand()->insert('student_enrollment', [
            'school_inep_id_fk' => $base['schoolInepId'],
            'student_fk' => $studentId,
            'classroom_fk' => $base['classrooms']['turma-1'],
            'status' => 1,
            'enrollment_date' => '2026-02-01',
        ]);
        $enrollmentId = (int) $this->db()->getLastInsertID();

        // Insere uma falta/vacina ou historico que bloqueia a exclusao do aluno por FK apos apagar matricula
        $this->db()->createCommand()->insert('student_vaccine', [
            'student_id' => $studentId,
            'vaccine_id' => $base['vaccines']['vacina-1'],
        ]);

        $repo = new StudentDeletionRepository();

        try {
            $repo->deleteStudentCascade($studentId, rollbackOnFailure: true);
            self::fail('Esperava excecao de FK ao apagar aluno com student_vaccine.');
        } catch (Throwable) {
            self::addToAssertionCount(1);
        }

        // Com rollbackOnFailure=true, a matricula apagada antes da falha deve ter sido restaurada
        $enrollmentExists = (int) $this->db()->createCommand(
            'SELECT COUNT(*) FROM student_enrollment WHERE id = :id',
        )->queryScalar([':id' => $enrollmentId]);
        self::assertSame(1, $enrollmentExists);
    }

    public function testCountAndDeleteEnrollmentWithHistory(): void
    {
        $builder = new StudentGoldenMasterDatasetBuilder($this->db());
        $base = $builder->seedBase();
        $this->mountStudentWebHarness($base['schoolInepId'], $base['schoolYear'], $base['userId']);

        $studentId = $builder->insertExistingStudent('Aluno Ficha Matricula', ['inep_id' => '991700000003']);
        $this->db()->createCommand()->insert('student_enrollment', [
            'school_inep_id_fk' => $base['schoolInepId'],
            'student_fk' => $studentId,
            'classroom_fk' => $base['classrooms']['turma-1'],
            'status' => 1,
            'enrollment_date' => '2026-02-01',
        ]);
        $enrollmentId = (int) $this->db()->getLastInsertID();

        $this->db()->createCommand()->insert('student_enrollment_history', [
            'student_enrollment_fk' => $enrollmentId,
            'status' => 1,
            'enrollment_date' => '2026-02-01',
        ]);

        $manager = new UserContext(
            userId: $base['userId'],
            isMachine: false,
            school: $base['schoolInepId'],
            year: $base['schoolYear'],
            roles: ['manager'],
            scopes: [],
        );

        $repo = new StudentDeletionRepository();
        $counts = $repo->countStudentFileEnrollmentDependencies($enrollmentId, $manager);
        self::assertSame($enrollmentId, $counts->enrollmentId);
        self::assertSame(0, $counts->faults);
        self::assertSame(0, $counts->nonZeroGrades);

        $repo->deleteEnrollmentWithHistory($enrollmentId);

        $enrCount = (int) $this->db()->createCommand(
            'SELECT COUNT(*) FROM student_enrollment WHERE id = :id',
        )->queryScalar([':id' => $enrollmentId]);
        $histCount = (int) $this->db()->createCommand(
            'SELECT COUNT(*) FROM student_enrollment_history WHERE student_enrollment_fk = :id',
        )->queryScalar([':id' => $enrollmentId]);
        self::assertSame(0, $enrCount);
        self::assertSame(0, $histCount);
    }
}
