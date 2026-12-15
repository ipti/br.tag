<?php

declare(strict_types=1);

namespace Tag\Student\Infrastructure\Yii\Transfer;

use Classroom;
use DateTime;
use IAuthManager;
use SchoolIdentification;
use StudentEnrollment;
use StudentEnrollmentHistory;
use StudentIdentification;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Student\Domain\Transfer\EnrollmentHistorySnapshot;
use Tag\Student\Domain\Transfer\TransferClassroomOption;
use Tag\Student\Domain\Transfer\TransferOutcome;
use Tag\Student\Domain\Transfer\TransferPersistenceResult;
use Throwable;
use Yii;

use function is_array;
use function is_scalar;
use function trim;

/**
 * Repositorio concreto (nao final, para duble em testes) da transferencia de alunos
 * sobre ActiveRecord Yii 1.1.
 *
 * Devolve apenas DTOs `readonly`; nenhum ActiveRecord vaza para `Application` ou `Domain`.
 */
class TransferRepository
{
    public function transfer(
        int $studentId,
        ?int $originEnrollmentId,
        string $targetSchoolInep,
        int $targetClassroomId,
        string $transferDate,
        string $observation,
        string $today,
        UserContext $user,
    ): TransferPersistenceResult {
        $student = $this->loadScopedStudent($studentId, $user);
        $resolvedStudentId = $this->intAttr($student->getAttribute('id'));

        $targetClassroom = Classroom::model()->findByAttributes([
            'id' => $targetClassroomId,
            'school_inep_fk' => $targetSchoolInep,
        ]);
        if (!$targetClassroom instanceof Classroom) {
            throw new NotFoundException('Turma de destino não encontrada.');
        }

        $currentEnrollment = $originEnrollmentId !== null
            ? StudentEnrollment::model()->findByPk($originEnrollmentId)
            : null;
        if (
            !$currentEnrollment instanceof StudentEnrollment
            || $this->intAttr($currentEnrollment->getAttribute('student_fk')) !== $resolvedStudentId
        ) {
            return new TransferPersistenceResult(
                outcome: TransferOutcome::OriginNotSelected,
                originEnrollmentId: null,
                originSaved: false,
                originLogInfo: null,
                destinationEnrollmentId: null,
                destinationSaved: false,
                destinationReused: false,
            );
        }

        $trimmedDate = trim($transferDate);
        $parsedDate = DateTime::createFromFormat('!d/m/Y', $trimmedDate);
        if ($parsedDate === false || $parsedDate->format('d/m/Y') !== $trimmedDate) {
            return new TransferPersistenceResult(
                outcome: TransferOutcome::ValidationFailed,
                originEnrollmentId: $this->intAttr($currentEnrollment->getAttribute('id')),
                originSaved: false,
                originLogInfo: null,
                destinationEnrollmentId: null,
                destinationSaved: false,
                destinationReused: false,
                errorMessage: 'Data de transferência inválida. Use o formato dd/mm/aaaa.',
            );
        }
        $transferDateYmd = $parsedDate->format('Y-m-d');

        $targetYear = $this->intAttr($targetClassroom->getAttribute('school_year'));
        if ($user->year !== null && $targetYear !== $user->year) {
            return new TransferPersistenceResult(
                outcome: TransferOutcome::ValidationFailed,
                originEnrollmentId: $this->intAttr($currentEnrollment->getAttribute('id')),
                originSaved: false,
                originLogInfo: null,
                destinationEnrollmentId: null,
                destinationSaved: false,
                destinationReused: false,
                errorMessage: 'A turma de destino pertence a outro ano letivo.',
            );
        }

        $failureResult = null;
        $committed = $this->runAtomically('r4_student_transfer', function () use (
            $currentEnrollment,
            $student,
            $resolvedStudentId,
            $targetSchoolInep,
            $targetClassroomId,
            $transferDateYmd,
            $observation,
            $today,
            &$failureResult,
        ): ?TransferPersistenceResult {
            // Trava a turma destino para checar capacidade sem corrida de concorrencia (#1490).
            Yii::app()->getDb()->createCommand(
                'SELECT id FROM classroom WHERE id = :id FOR UPDATE',
            )->queryScalar([':id' => $targetClassroomId]);

            $lockedClassroom = Classroom::model()->findByPk($targetClassroomId);
            if ($lockedClassroom instanceof Classroom) {
                $capacity = $this->intAttr($lockedClassroom->getAttribute('capacity'));
                $activeCount = $this->intAttr($lockedClassroom->getRelated('activeEnrollmentsCount'));
                if ($capacity > 0 && $activeCount >= $capacity) {
                    $failureResult = new TransferPersistenceResult(
                        outcome: TransferOutcome::ValidationFailed,
                        originEnrollmentId: $this->intAttr($currentEnrollment->getAttribute('id')),
                        originSaved: false,
                        originLogInfo: null,
                        destinationEnrollmentId: null,
                        destinationSaved: false,
                        destinationReused: false,
                        errorMessage: 'A turma de destino não possui vagas disponíveis.',
                    );

                    return null;
                }
            }

            $this->saveHistory($this->snapshotFromModel($currentEnrollment));

            $currentEnrollment->setAttribute('status', 2);
            $currentEnrollment->setAttribute('transfer_date', $transferDateYmd);
            $currentEnrollment->setAttribute('current_enrollment', 0);
            $originSaved = $currentEnrollment->save();

            $originLogInfo = null;
            if ($originSaved) {
                $studentFk = $currentEnrollment->getRelated('studentFk');
                $classroomFk = $currentEnrollment->getRelated('classroomFk');
                $studentName = $studentFk instanceof StudentIdentification
                    ? $this->stringAttr($studentFk->getAttribute('name'))
                    : '';
                $classroomName = $classroomFk instanceof Classroom
                    ? $this->stringAttr($classroomFk->getAttribute('name'))
                    : '';
                $originLogInfo = $studentName . '|' . $classroomName;
            }

            $destinationEnrollment = StudentEnrollment::model()->findByAttributes([
                'student_fk' => $resolvedStudentId,
                'classroom_fk' => $targetClassroomId,
            ]);

            $destinationReused = false;
            if ($destinationEnrollment instanceof StudentEnrollment) {
                $destinationReused = true;
                $this->saveHistory($this->snapshotFromModel($destinationEnrollment));
            } else {
                $destinationEnrollment = new StudentEnrollment();
            }

            $destinationEnrollment->setAttribute('school_inep_id_fk', $targetSchoolInep);
            $destinationEnrollment->setAttribute('classroom_fk', $targetClassroomId);
            $destinationEnrollment->setAttribute('student_fk', $resolvedStudentId);
            $destinationEnrollment->setAttribute('student_inep_id', $student->getAttribute('inep_id'));
            $destinationEnrollment->setAttribute('status', 1);
            $destinationEnrollment->setAttribute('observation', $observation);
            $destinationEnrollment->setAttribute('create_date', $today);
            $destinationEnrollment->setAttribute('daily_order', $destinationEnrollment->getDailyOrder());
            $destinationEnrollment->setAttribute('enrollment_date', $transferDateYmd);
            $destinationEnrollment->setAttribute('current_enrollment', 1);

            $destinationSaved = false;
            if ($destinationEnrollment->validate()) {
                $destinationSaved = $destinationEnrollment->save();
            }

            if (!$originSaved || !$destinationSaved) {
                $failureResult = new TransferPersistenceResult(
                    outcome: TransferOutcome::ValidationFailed,
                    originEnrollmentId: $this->intAttr($currentEnrollment->getAttribute('id')),
                    originSaved: false,
                    originLogInfo: null,
                    destinationEnrollmentId: null,
                    destinationSaved: false,
                    destinationReused: $destinationReused,
                    errorMessage: 'Não foi possível concluir a transferência do aluno.',
                );

                return null;
            }

            return new TransferPersistenceResult(
                outcome: TransferOutcome::Transferred,
                originEnrollmentId: $this->intAttr($currentEnrollment->getAttribute('id')),
                originSaved: true,
                originLogInfo: $originLogInfo,
                destinationEnrollmentId: $this->intAttr($destinationEnrollment->getAttribute('id')),
                destinationSaved: true,
                destinationReused: $destinationReused,
            );
        });

        if ($committed instanceof TransferPersistenceResult) {
            return $committed;
        }

        return $failureResult ?? new TransferPersistenceResult(
            outcome: TransferOutcome::ValidationFailed,
            originEnrollmentId: $this->intAttr($currentEnrollment->getAttribute('id')),
            originSaved: false,
            originLogInfo: null,
            destinationEnrollmentId: null,
            destinationSaved: false,
            destinationReused: false,
            errorMessage: 'Não foi possível concluir a transferência do aluno.',
        );
    }

    /**
     * @return list<TransferClassroomOption>
     */
    public function listAvailableClassrooms(string $schoolInepId, int $schoolYear): array
    {
        $school = SchoolIdentification::model()->findByPk($schoolInepId);
        if (!$school instanceof SchoolIdentification) {
            throw new NotFoundException('Escola não encontrada.');
        }

        $classrooms = $school->getRelated('classrooms');
        if (!is_array($classrooms)) {
            return [];
        }

        $options = [];
        foreach ($classrooms as $classroom) {
            if (!$classroom instanceof Classroom) {
                continue;
            }
            $classroomYear = $this->intAttr($classroom->getAttribute('school_year'));
            $capacity = $this->intAttr($classroom->getAttribute('capacity'));
            $activeCount = $this->intAttr($classroom->getRelated('activeEnrollmentsCount'));
            if ($classroomYear === $schoolYear && $capacity > $activeCount) {
                $options[] = new TransferClassroomOption(
                    classroomId: $this->intAttr($classroom->getAttribute('id')),
                    name: $this->stringAttr($classroom->getAttribute('name')),
                    availableSeats: $capacity - $activeCount,
                );
            }
        }

        return $options;
    }

    private function snapshotFromModel(StudentEnrollment $enrollment): EnrollmentHistorySnapshot
    {
        $rawStatus = $enrollment->getAttribute('status');
        $status = is_scalar($rawStatus) && $rawStatus !== '' ? (int) $rawStatus : null;

        return EnrollmentHistorySnapshot::fromEnrollment(
            enrollmentId: $this->intAttr($enrollment->getAttribute('id')),
            status: $status,
            enrollmentDate: $this->nullableStringAttr($enrollment->getAttribute('enrollment_date')),
            transferDate: $this->nullableStringAttr($enrollment->getAttribute('transfer_date')),
            classTransferDate: $this->nullableStringAttr($enrollment->getAttribute('class_transfer_date')),
            schoolReadmissionDate: $this->nullableStringAttr($enrollment->getAttribute('school_readmission_date')),
        );
    }

    private function saveHistory(EnrollmentHistorySnapshot $snapshot): void
    {
        $history = new StudentEnrollmentHistory();
        $history->setAttribute('student_enrollment_fk', $snapshot->studentEnrollmentId);
        $history->setAttribute('status', $snapshot->status);
        $history->setAttribute('enrollment_date', $snapshot->enrollmentDate);
        if ($snapshot->transferDate !== null) {
            $history->setAttribute('transfer_date', $snapshot->transferDate);
        }
        if ($snapshot->classTransferDate !== null) {
            $history->setAttribute('class_transfer_date', $snapshot->classTransferDate);
        }
        if ($snapshot->schoolReadmissionDate !== null) {
            $history->setAttribute('school_readmission_date', $snapshot->schoolReadmissionDate);
        }
        $history->save();
    }

    private function loadScopedStudent(int $studentId, UserContext $user): StudentIdentification
    {
        $student = StudentIdentification::model()->findByPk($studentId);
        if (!$student instanceof StudentIdentification) {
            throw new NotFoundException('Aluno não encontrado.');
        }

        if (!$this->canAccessAllSchools($user)) {
            $studentSchool = $this->stringAttr($student->getAttribute('school_inep_id_fk'));
            if ($studentSchool !== (string) $user->school) {
                throw new NotFoundException('Aluno não encontrado.');
            }
        }

        return $student;
    }

    private function canAccessAllSchools(UserContext $user): bool
    {
        if ($user->hasRole('admin') || $user->hasRole('superuser')) {
            return true;
        }

        if ($user->userId <= 0) {
            return false;
        }

        $authManager = Yii::app()->getComponent('authManager');
        if (!$authManager instanceof IAuthManager) {
            return false;
        }

        return $authManager->checkAccess('admin', $user->userId)
            || $authManager->checkAccess('superuser', $user->userId);
    }

    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    private function runAtomically(string $savepoint, callable $operation): mixed
    {
        $db = Yii::app()->getDb();
        $hasOuterTransaction = $this->isNotNull($db->getCurrentTransaction());
        $transaction = $hasOuterTransaction ? null : $db->beginTransaction();
        if ($hasOuterTransaction) {
            $db->createCommand('SAVEPOINT ' . $savepoint)->execute();
        }

        try {
            $result = $operation();

            if ($result === null) {
                if ($hasOuterTransaction) {
                    $db->createCommand('ROLLBACK TO SAVEPOINT ' . $savepoint)->execute();
                    $db->createCommand('RELEASE SAVEPOINT ' . $savepoint)->execute();
                } elseif ($transaction !== null) {
                    $transaction->rollback();
                }

                return $result;
            }

            if ($hasOuterTransaction) {
                $db->createCommand('RELEASE SAVEPOINT ' . $savepoint)->execute();
            } elseif ($transaction !== null) {
                $transaction->commit();
            }

            return $result;
        } catch (Throwable $exception) {
            try {
                if ($hasOuterTransaction) {
                    $db->createCommand('ROLLBACK TO SAVEPOINT ' . $savepoint)->execute();
                    $db->createCommand('RELEASE SAVEPOINT ' . $savepoint)->execute();
                } elseif ($transaction !== null) {
                    $transaction->rollback();
                }
            } catch (Throwable) {
                // Preserva a excecao original.
            }

            throw $exception;
        }
    }

    private function isNotNull(mixed $value): bool
    {
        return $value !== null;
    }

    private function intAttr(mixed $value): int
    {
        return is_scalar($value) ? (int) $value : 0;
    }

    private function stringAttr(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function nullableStringAttr(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }
}
