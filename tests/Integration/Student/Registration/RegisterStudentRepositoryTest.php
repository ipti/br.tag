<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\Registration;

use Tag\Student\Infrastructure\Yii\Registration\StudentRegistrationRepository;
use Tag\Tests\Integration\Student\GoldenMaster\StudentGoldenMasterTestCase;
use Tag\Tests\Support\Builders\StudentGoldenMasterDatasetBuilder;

final class RegisterStudentRepositoryTest extends StudentGoldenMasterTestCase
{
    public function testSaveStudentWithEnrollmentVaccinesAndDuplicateChecks(): void
    {
        $builder = new StudentGoldenMasterDatasetBuilder($this->db());
        $base = $builder->seedBase();
        $this->mountStudentWebHarness($base['schoolInepId'], $base['schoolYear'], $base['userId']);

        $post = $builder->buildValidRegistrationPost('repo-registro', [
            'StudentIdentification' => ['name' => '  Aluno Repo Registro  ', 'id_indigenous_people' => ''],
            'StudentDocumentsAndAddress' => [
                'cpf' => '52998224725',
                'civil_certification_term_number' => '12345678',
            ],
            'StudentEnrollment' => [
                'classroom_fk' => (string) $base['classrooms']['turma-1'],
                'status' => '2',
                'enrollment_date' => '10/02/2026',
            ],
        ]);

        $repo = new StudentRegistrationRepository();
        self::assertFalse($repo->cpfExists('52998224725'));
        self::assertFalse($repo->certificateTermExists('12345678'));

        $result = $this->runWithoutLegacyNoise(static fn () => $repo->saveStudent(
            identification: $post['StudentIdentification'],
            documentsAndAddress: $post['StudentDocumentsAndAddress'],
            restrictions: $post['StudentRestrictions'],
            disorder: $post['StudentDisorder'],
            enrollment: $post['StudentEnrollment'],
            vaccineIds: [$base['vaccines']['vacina-1']],
            today: '2026-04-15',
            lastChange: '2026-04-15 10:00:00',
        ));

        self::assertTrue($result->saved);
        self::assertNotNull($result->studentId);
        self::assertSame('Aluno Repo Registro', $result->studentName);
        self::assertTrue($repo->cpfExists('52998224725'));
        self::assertTrue($repo->certificateTermExists('12345678'));

        $vaccineCount = (int) $this->db()->createCommand(
            'SELECT COUNT(*) FROM student_vaccine WHERE student_id = :id',
        )->queryScalar([':id' => $result->studentId]);
        self::assertSame(1, $vaccineCount);
    }

    public function testSaveStudentWithAtomicRollbackLeavesZeroRowsOnInvalidEnrollment(): void
    {
        $builder = new StudentGoldenMasterDatasetBuilder($this->db());
        $base = $builder->seedBase();
        $this->mountStudentWebHarness($base['schoolInepId'], $base['schoolYear'], $base['userId']);

        $post = $builder->buildValidRegistrationPost('repo-rollback', [
            'StudentIdentification' => ['name' => 'Aluno Rollback Atomico'],
            'StudentEnrollment' => [
                'classroom_fk' => (string) $base['classrooms']['turma-1'],
                'status' => 'invalido',
            ],
        ]);

        $repo = new StudentRegistrationRepository();
        $result = $this->runWithoutLegacyNoise(static fn () => $repo->saveStudent(
            identification: $post['StudentIdentification'],
            documentsAndAddress: $post['StudentDocumentsAndAddress'],
            restrictions: $post['StudentRestrictions'],
            disorder: $post['StudentDisorder'],
            enrollment: $post['StudentEnrollment'],
            vaccineIds: [$base['vaccines']['vacina-1']],
            today: '2026-04-15',
            lastChange: '2026-04-15 10:00:00',
            rollbackOnFailure: true,
        ));

        self::assertFalse($result->saved);
        self::assertArrayHasKey('status', $result->errors->enrollment);

        $orphanCount = (int) $this->db()->createCommand(
            'SELECT COUNT(*) FROM student_identification WHERE name = :name',
        )->queryScalar([':name' => 'Aluno Rollback Atomico']);
        self::assertSame(0, $orphanCount);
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
