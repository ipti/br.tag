<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\Enrollment;

use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Student\Infrastructure\Yii\Enrollment\EnrollmentRepository;
use Tag\Tests\Integration\Student\GoldenMaster\StudentGoldenMasterTestCase;
use Tag\Tests\Support\Builders\StudentGoldenMasterDatasetBuilder;

final class ChangeEnrollmentRepositoryTest extends StudentGoldenMasterTestCase
{
    public function testUpdateChangesClassroomStatusAndDateAndRecordsHistory(): void
    {
        $builder = new StudentGoldenMasterDatasetBuilder($this->db());
        $base = $builder->seedBase();
        $this->mountStudentWebHarness($base['schoolInepId'], $base['schoolYear'], $base['userId']);

        $studentId = $builder->insertExistingStudent('Aluno Update Repo', ['inep_id' => '991300000001']);
        $turma1 = $base['classrooms']['turma-1'];
        $turma2 = $base['classrooms']['turma-2'];

        $manager = new UserContext(
            userId: $base['userId'],
            isMachine: false,
            school: $base['schoolInepId'],
            year: $base['schoolYear'],
            roles: ['manager'],
            scopes: [],
        );

        $repo = new EnrollmentRepository();
        $created = $repo->create([
            'school_inep_id_fk' => $base['schoolInepId'],
            'student_fk' => $studentId,
            'classroom_fk' => $turma1,
            'status' => 1,
        ], $manager);
        self::assertTrue($created->saved);
        self::assertNotNull($created->enrollment);
        $enrollmentId = $created->enrollment->id;

        $outcome = $repo->update($enrollmentId, [
            'classroom_fk' => (string) $turma2,
            'status' => '2',
            'enrollment_date' => '10/02/2026',
        ], $manager);

        self::assertTrue($outcome->saved);
        self::assertNotNull($outcome->enrollment);
        self::assertSame($turma2, $outcome->enrollment->classroomId);
        self::assertSame('10/02/2026', $outcome->displayEnrollmentDate);
        self::assertTrue($outcome->historyRecorded);

        $historyCount = (int) $this->db()->createCommand(
            'SELECT COUNT(*) FROM student_enrollment_history WHERE student_enrollment_fk = :id',
        )->queryScalar([':id' => $enrollmentId]);
        self::assertSame(1, $historyCount);
    }

    public function testUpdateRejectsOutOfScopeEnrollmentAndInvalidDate(): void
    {
        $builder = new StudentGoldenMasterDatasetBuilder($this->db());
        $base = $builder->seedBase();
        $this->mountStudentWebHarness($base['schoolInepId'], $base['schoolYear'], $base['userId']);

        $studentId = $builder->insertExistingStudent('Aluno Update Escopo', ['inep_id' => '991300000002']);
        $turma1 = $base['classrooms']['turma-1'];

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

        $repo = new EnrollmentRepository();
        $created = $repo->create([
            'school_inep_id_fk' => $base['schoolInepId'],
            'student_fk' => $studentId,
            'classroom_fk' => $turma1,
            'status' => 1,
        ], $manager);
        self::assertNotNull($created->enrollment);
        $enrollmentId = $created->enrollment->id;

        try {
            $repo->update($enrollmentId, [
                'classroom_fk' => (string) $turma1,
                'status' => '1',
                'enrollment_date' => '10/02/2026',
            ], $otherSchoolManager);
            self::fail('Esperava NotFoundException para matricula de outra escola.');
        } catch (NotFoundException) {
            self::addToAssertionCount(1);
        }

        $invalidDateOutcome = $repo->update($enrollmentId, [
            'classroom_fk' => (string) $turma1,
            'status' => '1',
            'enrollment_date' => 'data-invalida',
        ], $manager);
        self::assertFalse($invalidDateOutcome->saved);
        self::assertArrayHasKey('enrollment_date', $invalidDateOutcome->errors);
    }
}
