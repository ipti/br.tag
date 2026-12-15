<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\Transfer;

use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Student\Domain\Transfer\TransferOutcome;
use Tag\Student\Infrastructure\Yii\Transfer\TransferRepository;
use Tag\Tests\Integration\Student\GoldenMaster\StudentGoldenMasterTestCase;
use Tag\Tests\Support\Builders\StudentGoldenMasterDatasetBuilder;

use function restore_error_handler;
use function set_error_handler;

use const E_DEPRECATED;
use const E_NOTICE;
use const E_USER_DEPRECATED;
use const E_USER_NOTICE;

final class TransferStudentRepositoryTest extends StudentGoldenMasterTestCase
{
    public function testTransferCreatesDestinationReusesExistingAndListsAvailableClassrooms(): void
    {
        $builder = new StudentGoldenMasterDatasetBuilder($this->db());
        $base = $builder->seedBase();
        $this->mountStudentWebHarness($base['schoolInepId'], $base['schoolYear'], $base['userId']);

        $studentId = $builder->insertExistingStudent('Aluno Transfer Repo', ['inep_id' => '991600000001']);
        $turma1 = $base['classrooms']['turma-1'];
        $turma2 = $base['classrooms']['turma-2'];

        $this->db()->createCommand()->insert('student_enrollment', [
            'school_inep_id_fk' => $base['schoolInepId'],
            'student_fk' => $studentId,
            'classroom_fk' => $turma1,
            'status' => 1,
            'enrollment_date' => '2026-02-01',
            'current_enrollment' => 1,
        ]);
        $originId = (int) $this->db()->getLastInsertID();

        $manager = new UserContext(
            userId: $base['userId'],
            isMachine: false,
            school: $base['schoolInepId'],
            year: $base['schoolYear'],
            roles: ['manager'],
            scopes: [],
        );

        $repo = new TransferRepository();

        // 1. Lista turmas com vaga na escola
        $options = $repo->listAvailableClassrooms($base['schoolInepId'], $base['schoolYear']);
        self::assertNotEmpty($options);

        // 2. Transfere da turma-1 para turma-2 (nova matricula)
        $first = $this->runWithoutLegacyNoise(static fn () => $repo->transfer(
            studentId: $studentId,
            originEnrollmentId: $originId,
            targetSchoolInep: $base['schoolInepId'],
            targetClassroomId: $turma2,
            transferDate: '15/04/2026',
            observation: 'Troca de turma',
            today: '2026-04-15',
            user: $manager,
        ));

        self::assertSame(TransferOutcome::Transferred, $first->outcome);
        self::assertTrue($first->originSaved);
        self::assertTrue($first->destinationSaved);
        self::assertFalse($first->destinationReused);
        self::assertNotNull($first->destinationEnrollmentId);

        // 3. Transfere de volta da turma-2 para turma-1 (reaproveita matricula existente com historico)
        $second = $this->runWithoutLegacyNoise(static fn () => $repo->transfer(
            studentId: $studentId,
            originEnrollmentId: $first->destinationEnrollmentId,
            targetSchoolInep: $base['schoolInepId'],
            targetClassroomId: $turma1,
            transferDate: '20/04/2026',
            observation: 'Retorno',
            today: '2026-04-20',
            user: $manager,
        ));

        self::assertSame(TransferOutcome::Transferred, $second->outcome);
        self::assertTrue($second->destinationReused);
        self::assertSame($originId, $second->destinationEnrollmentId);
    }

    public function testTransferRejectsMissingTargetInvalidDateAndMissingSchool(): void
    {
        $builder = new StudentGoldenMasterDatasetBuilder($this->db());
        $base = $builder->seedBase();
        $this->mountStudentWebHarness($base['schoolInepId'], $base['schoolYear'], $base['userId']);

        $studentId = $builder->insertExistingStudent('Aluno Transfer Erro', ['inep_id' => '991600000002']);
        $turma1 = $base['classrooms']['turma-1'];
        $turma2 = $base['classrooms']['turma-2'];

        $this->db()->createCommand()->insert('student_enrollment', [
            'school_inep_id_fk' => $base['schoolInepId'],
            'student_fk' => $studentId,
            'classroom_fk' => $turma1,
            'status' => 1,
            'enrollment_date' => '2026-02-01',
            'current_enrollment' => 1,
        ]);
        $originId = (int) $this->db()->getLastInsertID();

        $manager = new UserContext(
            userId: $base['userId'],
            isMachine: false,
            school: $base['schoolInepId'],
            year: $base['schoolYear'],
            roles: ['manager'],
            scopes: [],
        );

        $repo = new TransferRepository();

        try {
            $repo->listAvailableClassrooms('00000000', $base['schoolYear']);
            self::fail('Esperava NotFoundException para escola inexistente.');
        } catch (NotFoundException) {
            self::addToAssertionCount(1);
        }

        try {
            $repo->transfer($studentId, $originId, $base['schoolInepId'], 999999, '15/04/2026', '', '2026-04-15', $manager);
            self::fail('Esperava NotFoundException para turma inexistente.');
        } catch (NotFoundException) {
            self::addToAssertionCount(1);
        }

        $invalidDateResult = $repo->transfer($studentId, $originId, $base['schoolInepId'], $turma2, 'data-invalida', '', '2026-04-15', $manager);
        self::assertSame(TransferOutcome::ValidationFailed, $invalidDateResult->outcome);
        self::assertFalse($invalidDateResult->originSaved);
        self::assertFalse($invalidDateResult->destinationSaved);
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
