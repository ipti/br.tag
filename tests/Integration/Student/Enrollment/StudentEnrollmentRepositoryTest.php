<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\Enrollment;

use CDbAuthManager;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Student\Infrastructure\Yii\Enrollment\EnrollmentRepository;
use Tag\Tests\Integration\Student\GoldenMaster\StudentGoldenMasterTestCase;
use Tag\Tests\Support\Builders\StudentGoldenMasterDatasetBuilder;
use Yii;

final class StudentEnrollmentRepositoryTest extends StudentGoldenMasterTestCase
{
    public function testCreateFindCountAndDeleteScopedEnrollment(): void
    {
        $builder = new StudentGoldenMasterDatasetBuilder($this->db());
        $base = $builder->seedBase();
        $this->mountStudentWebHarness($base['schoolInepId'], $base['schoolYear'], $base['userId']);
        $this->registerAuthManager();

        $studentId = $builder->insertExistingStudent('Aluno Repo Matricula', ['inep_id' => '991200000001']);
        $classroomId = $base['classrooms']['turma-1'];

        $managerUser = new UserContext(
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
        $adminUser = new UserContext(
            userId: $base['userId'],
            isMachine: false,
            school: '00000000',
            year: $base['schoolYear'],
            roles: ['admin'],
            scopes: [],
        );

        $repo = new EnrollmentRepository();

        // 1. Criacao valida
        $created = $repo->create([
            'school_inep_id_fk' => $base['schoolInepId'],
            'student_fk' => $studentId,
            'classroom_fk' => $classroomId,
            'status' => 1,
        ], $managerUser);

        self::assertTrue($created->saved);
        self::assertNotNull($created->enrollment);
        $enrollmentId = $created->enrollment->id;

        // 2. Escopo de leitura por escola (manager mesma escola vs outra escola vs admin)
        self::assertNotNull($repo->findScopedEnrollment($enrollmentId, $managerUser));
        self::assertNull($repo->findScopedEnrollment($enrollmentId, $otherSchoolManager));
        self::assertNotNull($repo->findScopedEnrollment($enrollmentId, $adminUser));

        // 3. Contagem de dependencias limpa
        $counts = $repo->countEnrollmentCheckDependencies($enrollmentId);
        self::assertSame(0, $counts->faults);
        self::assertSame(0, $counts->grades);
        self::assertSame(0, $counts->gradeResults);

        // 4. Duplicidade na mesma turma retorna erros legados
        $duplicate = $repo->create([
            'school_inep_id_fk' => $base['schoolInepId'],
            'student_fk' => $studentId,
            'classroom_fk' => $classroomId,
            'status' => 1,
        ], $managerUser);
        self::assertFalse($duplicate->saved);
        self::assertArrayHasKey('student_fk', $duplicate->errors);
        self::assertArrayHasKey('classroom_fk', $duplicate->errors);

        // 5. Exclusao
        self::assertTrue($repo->deleteById($enrollmentId));
        self::assertNull($repo->findScopedEnrollment($enrollmentId, $managerUser));
    }

    public function testCreateRejectsClassroomFromAnotherSchoolForManager(): void
    {
        $builder = new StudentGoldenMasterDatasetBuilder($this->db());
        $base = $builder->seedBase();
        $this->mountStudentWebHarness($base['schoolInepId'], $base['schoolYear'], $base['userId']);
        $this->registerAuthManager();

        $studentId = $builder->insertExistingStudent('Aluno Repo Escopo', ['inep_id' => '991200000002']);
        $classroomId = $base['classrooms']['turma-1'];

        $otherSchoolManager = new UserContext(
            userId: $base['userId'],
            isMachine: false,
            school: '00000000',
            year: $base['schoolYear'],
            roles: ['manager'],
            scopes: [],
        );

        $repo = new EnrollmentRepository();

        $this->expectException(NotFoundException::class);
        $repo->create([
            'school_inep_id_fk' => '00000000',
            'student_fk' => $studentId,
            'classroom_fk' => $classroomId,
            'status' => 1,
        ], $otherSchoolManager);
    }

    public function testInheritedAdminRoleBypassesSchoolScope(): void
    {
        $builder = new StudentGoldenMasterDatasetBuilder($this->db());
        $base = $builder->seedBase();
        $this->mountStudentWebHarness($base['schoolInepId'], $base['schoolYear'], $base['userId']);
        $this->registerAuthManager();

        $studentId = $builder->insertExistingStudent('Aluno Repo Heranca Admin', ['inep_id' => '991200000003']);
        $classroomId = $base['classrooms']['turma-1'];

        $db = $this->db();
        $db->createCommand(
            'INSERT IGNORE INTO auth_item (name, type, description) VALUES (:name, 2, :desc)',
        )->execute([':name' => 'admin', ':desc' => 'admin']);
        $db->createCommand(
            'INSERT IGNORE INTO auth_item (name, type, description) VALUES (:name, 2, :desc)',
        )->execute([':name' => 'r4_student12_parent_admin', ':desc' => 'parent']);
        $db->createCommand(
            'INSERT IGNORE INTO auth_item_child (parent, child) VALUES (:parent, :child)',
        )->execute([':parent' => 'r4_student12_parent_admin', ':child' => 'admin']);
        $db->createCommand(
            'INSERT IGNORE INTO auth_assignment (itemname, userid) VALUES (:item, :user)',
        )->execute([':item' => 'r4_student12_parent_admin', ':user' => (string) $base['userId']]);

        $inheritedAdmin = new UserContext(
            userId: $base['userId'],
            isMachine: false,
            school: '00000000',
            year: $base['schoolYear'],
            roles: ['r4_student12_parent_admin'],
            scopes: [],
        );

        $repo = new EnrollmentRepository();

        $created = $repo->create([
            'school_inep_id_fk' => $base['schoolInepId'],
            'student_fk' => $studentId,
            'classroom_fk' => $classroomId,
            'status' => 1,
        ], $inheritedAdmin);

        self::assertTrue($created->saved);
        self::assertNotNull($created->enrollment);

        $found = $repo->findScopedEnrollment($created->enrollment->id, $inheritedAdmin);
        self::assertNotNull($found);
        self::assertSame($created->enrollment->id, $found->id);
    }

    private function registerAuthManager(): void
    {
        $authManager = new CDbAuthManager();
        $authManager->connectionID = 'db';
        $authManager->itemTable = 'auth_item';
        $authManager->itemChildTable = 'auth_item_child';
        $authManager->assignmentTable = 'auth_assignment';
        $authManager->init();
        Yii::app()->setComponent('authManager', $authManager);
    }
}
