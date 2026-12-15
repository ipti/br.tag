<?php

declare(strict_types=1);

namespace Tag\Student\Infrastructure\Yii\Enrollment;

use CDbCriteria;
use CDbException;
use ClassFaults;
use Classroom;
use DateTime;
use Grade;
use GradeResults;
use IAuthManager;
use StudentEnrollment;
use StudentEnrollmentHistory;
use StudentIdentification;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Student\Domain\Enrollment\EnrollmentDeletionCounts;
use Tag\Student\Domain\Enrollment\EnrollmentPersistenceResult;
use Tag\Student\Domain\Enrollment\EnrollmentStatusChange;
use Tag\Student\Domain\Enrollment\EnrollmentStatusChangeOutcome;
use Tag\Student\Domain\Enrollment\EnrollmentSummary;
use Throwable;
use Yii;

use function array_key_exists;
use function filter_var;
use function is_array;
use function is_scalar;
use function is_string;
use function str_contains;
use function trim;

use const FILTER_VALIDATE_INT;

/**
 * Repositorio concreto (nao final, para duble em testes) de matriculas sobre ActiveRecord Yii 1.1.
 *
 * Devolve apenas DTOs `readonly`; nenhum ActiveRecord vaza para `Application` ou `Domain`.
 */
class EnrollmentRepository
{
    public function findScopedEnrollment(int $enrollmentId, UserContext $user): ?EnrollmentSummary
    {
        $model = StudentEnrollment::model()->with('studentFk', 'classroomFk')->findByPk($enrollmentId);
        if (!$model instanceof StudentEnrollment) {
            return null;
        }

        $schoolInepId = $this->stringAttr($model->getAttribute('school_inep_id_fk'));
        if (!$this->canAccessAllSchools($user) && $schoolInepId !== (string) $user->school) {
            return null;
        }

        return $this->toSummary($model);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function create(array $attributes, UserContext $user): EnrollmentPersistenceResult
    {
        $model = new StudentEnrollment();
        $model->attributes = $attributes;

        if (!$model->validate()) {
            return new EnrollmentPersistenceResult(
                saved: false,
                enrollment: null,
                errors: $this->normalizeModelErrors($model->getErrors()),
            );
        }

        $classroomId = $this->parsePositiveInt($model->getAttribute('classroom_fk'));
        if ($classroomId === null) {
            throw ValidationFailedException::forField('classroom_fk', 'Turma inválida.');
        }

        $classroom = Classroom::model()->findByPk($classroomId);
        if (!$classroom instanceof Classroom) {
            throw new NotFoundException('Turma não encontrada.');
        }

        $classroomSchool = $this->stringAttr($classroom->getAttribute('school_inep_fk'));
        $classroomYear = $this->intAttr($classroom->getAttribute('school_year'));
        if (!$this->canAccessAllSchools($user) && ($classroomSchool !== (string) $user->school || $classroomYear !== (int) $user->year)) {
            throw new NotFoundException('Turma não encontrada.');
        }

        $studentId = $this->parsePositiveInt($model->getAttribute('student_fk'));
        $student = $studentId !== null ? StudentIdentification::model()->findByPk($studentId) : null;
        if (!$student instanceof StudentIdentification) {
            throw new NotFoundException('Estudante não encontrado.');
        }

        $model->setAttribute('school_inep_id_fk', $classroomSchool);
        $model->setAttribute('classroom_inep_id', $classroom->getAttribute('inep_id'));
        $model->setAttribute('student_inep_id', $student->getAttribute('inep_id'));

        try {
            return $this->runAtomically('r4_enrollment_create', function () use (
                $model,
                $student,
                $classroom,
                $classroomId,
                $classroomSchool,
            ): EnrollmentPersistenceResult {
                // Trava a linha da turma (funciona mesmo em turma vazia) durante a alocacao de daily_order + INSERT.
                Yii::app()->getDb()->createCommand(
                    'SELECT id FROM classroom WHERE id = :classroom_fk FOR UPDATE',
                )->queryScalar([':classroom_fk' => $classroomId]);

                $existing = StudentEnrollment::model()->exists(
                    'student_fk = :student_fk AND classroom_fk = :classroom_fk',
                    [
                        ':student_fk' => $this->intAttr($student->getAttribute('id')),
                        ':classroom_fk' => $classroomId,
                    ],
                );
                if ($existing) {
                    return $this->duplicateEnrollmentResult();
                }

                if ($model->getAttribute('daily_order') === null || $model->getAttribute('daily_order') === '') {
                    $maxOrder = Yii::app()->getDb()->createCommand(
                        'SELECT COALESCE(MAX(daily_order), 0) FROM student_enrollment WHERE classroom_fk = :classroom_fk FOR UPDATE',
                    )->queryScalar([':classroom_fk' => $classroomId]);
                    $model->setAttribute('daily_order', (is_scalar($maxOrder) ? (int) $maxOrder : 0) + 1);
                }

                if ($model->save()) {
                    return new EnrollmentPersistenceResult(
                        saved: true,
                        enrollment: new EnrollmentSummary(
                            id: $this->intAttr($model->getAttribute('id')),
                            schoolInepId: $classroomSchool,
                            studentId: $this->intAttr($student->getAttribute('id')),
                            studentName: $this->stringAttr($student->getAttribute('name')),
                            classroomId: $this->intAttr($classroom->getAttribute('id')),
                            classroomName: $this->stringAttr($classroom->getAttribute('name')),
                        ),
                        errors: [],
                    );
                }

                return new EnrollmentPersistenceResult(
                    saved: false,
                    enrollment: null,
                    errors: $this->normalizeModelErrors($model->getErrors()),
                );
            });
        } catch (CDbException $exception) {
            if ($this->isDuplicateKeyException($exception)) {
                return $this->duplicateEnrollmentResult();
            }

            throw $exception;
        }
    }

    /**
     * Atualiza uma matricula existente preservando validacao dupla, conversao de data,
     * regra legada de historico de status (pergunta 5 / issue #1481) e gravacao sem transacao nova.
     *
     * @param array<string, mixed> $attributes
     */
    public function update(int $enrollmentId, array $attributes, UserContext $user): EnrollmentStatusChangeOutcome
    {
        $model = StudentEnrollment::model()->with('studentFk')->findByPk($enrollmentId);
        if (!$model instanceof StudentEnrollment) {
            throw new NotFoundException('The requested page does not exist.');
        }

        if (!$this->canAccessAllSchools($user)) {
            $enrollmentSchool = $this->stringAttr($model->getAttribute('school_inep_id_fk'));
            if ($enrollmentSchool !== (string) $user->school) {
                throw new NotFoundException('The requested page does not exist.');
            }
        }

        $model->setAttribute(
            'enrollment_date',
            EnrollmentStatusChange::formatDateForForm($this->nullableStringAttr($model->getAttribute('enrollment_date'))),
        );

        if ($model->getAttribute('student_fk') === null && $model->getAttribute('classroom_fk') === null) {
            $studentByInep = StudentIdentification::model()->findByAttributes([
                'inep_id' => $model->getAttribute('student_inep_id'),
            ]);
            if ($studentByInep instanceof StudentIdentification) {
                $model->setAttribute('student_fk', $studentByInep->getAttribute('id'));
            }

            $classroomByInep = Classroom::model()->findByAttributes([
                'inep_id' => $model->getAttribute('classroom_inep_id'),
            ]);
            if ($classroomByInep instanceof Classroom) {
                $model->setAttribute('classroom_fk', $classroomByInep->getAttribute('id'));
            }
        }

        if (!$model->validate()) {
            return new EnrollmentStatusChangeOutcome(
                saved: false,
                enrollment: null,
                displayEnrollmentDate: null,
                historyRecorded: false,
                statusChange: null,
                errors: $this->normalizeModelErrors($model->getErrors()),
            );
        }

        $classroomId = filter_var($attributes['classroom_fk'] ?? null, FILTER_VALIDATE_INT);
        if ($classroomId === false || $classroomId <= 0) {
            throw new ValidationFailedException(['classroom_fk' => ['Turma inválida.']], 'Turma inválida.');
        }

        $classroom = Classroom::model()->findByPk($classroomId);
        if (!$classroom instanceof Classroom) {
            throw new NotFoundException('Turma não encontrada.');
        }

        $classroomSchool = $this->stringAttr($classroom->getAttribute('school_inep_fk'));
        if (!$this->canAccessAllSchools($user)) {
            $classroomYear = $this->intAttr($classroom->getAttribute('school_year'));
            if ($classroomSchool !== (string) $user->school || $classroomYear !== (int) $user->year) {
                throw new NotFoundException('Turma não encontrada.');
            }
        }

        $previousStatus = $this->nullableStringAttr($model->getAttribute('status'));

        $model->attributes = $attributes;

        $rawEnrollmentDate = trim($this->stringAttr($model->getAttribute('enrollment_date')));
        $parsedDate = DateTime::createFromFormat('!d/m/Y', $rawEnrollmentDate);
        if ($parsedDate === false || $parsedDate->format('d/m/Y') !== $rawEnrollmentDate) {
            return new EnrollmentStatusChangeOutcome(
                saved: false,
                enrollment: null,
                displayEnrollmentDate: null,
                historyRecorded: false,
                statusChange: null,
                errors: ['enrollment_date' => ['Data de matrícula inválida. Use o formato dd/mm/aaaa.']],
            );
        }
        $model->setAttribute('enrollment_date', $parsedDate->format('Y-m-d'));
        $model->setAttribute('school_inep_id_fk', $classroomSchool);

        if (!$model->validate()) {
            return new EnrollmentStatusChangeOutcome(
                saved: false,
                enrollment: null,
                displayEnrollmentDate: null,
                historyRecorded: false,
                statusChange: null,
                errors: $this->normalizeModelErrors($model->getErrors()),
            );
        }

        $assignedStatus = $this->nullableStringAttr($model->getAttribute('status'));
        $postedStatus = array_key_exists('status', $attributes)
            ? $this->nullableStringAttr($attributes['status'])
            : null;
        $statusChange = new EnrollmentStatusChange($previousStatus, $assignedStatus, $postedStatus);

        $rollbackOutcome = null;
        $result = $this->runAtomically('r4_enrollment_update', function () use (
            $model,
            $classroom,
            $classroomSchool,
            $statusChange,
            &$rollbackOutcome,
        ): ?EnrollmentStatusChangeOutcome {
            $historyRecorded = false;
            if ($statusChange->hasRealStatusChange()) {
                $history = new StudentEnrollmentHistory();
                $history->setAttribute('student_enrollment_fk', $model->getAttribute('id'));
                $history->setAttribute('status', $model->getAttribute('status'));
                $history->setAttribute('enrollment_date', $model->getAttribute('enrollment_date'));
                $history->setAttribute('transfer_date', $model->getAttribute('transfer_date'));
                $history->setAttribute('class_transfer_date', $model->getAttribute('class_transfer_date'));
                $history->setAttribute('school_readmission_date', $model->getAttribute('school_readmission_date'));
                $historyRecorded = $history->save();
                if (!$historyRecorded) {
                    $rollbackOutcome = new EnrollmentStatusChangeOutcome(
                        saved: false,
                        enrollment: null,
                        displayEnrollmentDate: null,
                        historyRecorded: false,
                        statusChange: $statusChange,
                        errors: $this->normalizeModelErrors($history->getErrors()),
                    );

                    return null;
                }
            }

            if ($model->save()) {
                $savedDate = DateTime::createFromFormat('Y-m-d', $this->stringAttr($model->getAttribute('enrollment_date')));
                $displayDate = $savedDate !== false
                    ? $savedDate->format('d/m/Y')
                    : $this->stringAttr($model->getAttribute('enrollment_date'));

                $studentFk = $model->getRelated('studentFk');
                $studentName = $studentFk instanceof StudentIdentification
                    ? $this->stringAttr($studentFk->getAttribute('name'))
                    : '';

                return new EnrollmentStatusChangeOutcome(
                    saved: true,
                    enrollment: new EnrollmentSummary(
                        id: $this->intAttr($model->getAttribute('id')),
                        schoolInepId: $classroomSchool,
                        studentId: $this->intAttr($model->getAttribute('student_fk')),
                        studentName: $studentName,
                        classroomId: $this->intAttr($classroom->getAttribute('id')),
                        classroomName: $this->stringAttr($classroom->getAttribute('name')),
                    ),
                    displayEnrollmentDate: $displayDate,
                    historyRecorded: $historyRecorded,
                    statusChange: $statusChange,
                    errors: [],
                );
            }

            $rollbackOutcome = new EnrollmentStatusChangeOutcome(
                saved: false,
                enrollment: null,
                displayEnrollmentDate: null,
                historyRecorded: false,
                statusChange: $statusChange,
                errors: $this->normalizeModelErrors($model->getErrors()),
            );

            return null;
        });

        if ($result instanceof EnrollmentStatusChangeOutcome) {
            return $result;
        }

        return $rollbackOutcome ?? new EnrollmentStatusChangeOutcome(
            saved: false,
            enrollment: null,
            displayEnrollmentDate: null,
            historyRecorded: false,
            statusChange: $statusChange,
            errors: [],
        );
    }

    public function deleteById(int $enrollmentId): bool
    {
        $model = StudentEnrollment::model()->findByPk($enrollmentId);
        if (!$model instanceof StudentEnrollment) {
            return false;
        }

        return $model->delete();
    }

    /**
     * Conta dependencias da matricula para decisao de exclusao:
     * faltas por `(student_fk, classroom_fk)` via `schedule`, notas e `grade_results` (#1482 / #1483).
     */
    public function countEnrollmentCheckDependencies(int $enrollmentId): EnrollmentDeletionCounts
    {
        $enrollment = StudentEnrollment::model()->findByPk($enrollmentId);
        $faults = 0;
        if ($enrollment instanceof StudentEnrollment) {
            $studentId = $this->intAttr($enrollment->getAttribute('student_fk'));
            $classroomId = $this->intAttr($enrollment->getAttribute('classroom_fk'));
            if ($studentId > 0 && $classroomId > 0) {
                $faultsCriteria = new CDbCriteria();
                $faultsCriteria->join = 'INNER JOIN schedule s ON s.id = t.schedule_fk';
                $faultsCriteria->condition = 't.student_fk = :student_fk AND s.classroom_fk = :classroom_id';
                $faultsCriteria->params = [
                    ':student_fk' => $studentId,
                    ':classroom_id' => $classroomId,
                ];
                $faults = (int) ClassFaults::model()->count($faultsCriteria);
            }
        }

        $grades = (int) Grade::model()->countByAttributes(['enrollment_fk' => $enrollmentId]);
        $gradeResults = (int) GradeResults::model()->countByAttributes(['enrollment_fk' => $enrollmentId]);

        return new EnrollmentDeletionCounts(
            faults: $faults,
            grades: $grades,
            gradeResults: $gradeResults,
        );
    }

    /**
     * Executa `$operation` de forma atomica: abre transacao propria em autocommit ou usa `SAVEPOINT`
     * quando ja ha transacao ativa (ex.: `IntegrationTestCase`). Se `$operation` devolver `null` ou
     * lancar excecao, desfaz todas as gravacoes do bloco.
     *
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

    private function duplicateEnrollmentResult(): EnrollmentPersistenceResult
    {
        return new EnrollmentPersistenceResult(
            saved: false,
            enrollment: null,
            errors: [
                'student_fk' => [Yii::t('default', 'Student Fk') . ' ' . Yii::t('default', 'already enrolled in this classroom.')],
                'classroom_fk' => [Yii::t('default', 'Classroom') . ' ' . Yii::t('default', 'already have in this student enrolled.')],
            ],
        );
    }

    private function isDuplicateKeyException(CDbException $exception): bool
    {
        $errorInfo = $exception->errorInfo;
        if (is_array($errorInfo)) {
            $sqlState = isset($errorInfo[0]) && is_scalar($errorInfo[0]) ? (string) $errorInfo[0] : '';
            $driverCode = isset($errorInfo[1]) && is_scalar($errorInfo[1]) ? (int) $errorInfo[1] : 0;
            if ($sqlState === '23000' && $driverCode === 1062) {
                return true;
            }
        }

        return str_contains($exception->getMessage(), '1062');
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

    private function toSummary(StudentEnrollment $model): EnrollmentSummary
    {
        $studentFk = $model->getRelated('studentFk');
        $classroomFk = $model->getRelated('classroomFk');

        $studentName = $studentFk instanceof StudentIdentification
            ? $this->stringAttr($studentFk->getAttribute('name'))
            : '';
        $classroomName = $classroomFk instanceof Classroom
            ? $this->stringAttr($classroomFk->getAttribute('name'))
            : '';

        return new EnrollmentSummary(
            id: $this->intAttr($model->getAttribute('id')),
            schoolInepId: $this->stringAttr($model->getAttribute('school_inep_id_fk')),
            studentId: $this->intAttr($model->getAttribute('student_fk')),
            studentName: $studentName,
            classroomId: $this->intAttr($model->getAttribute('classroom_fk')),
            classroomName: $classroomName,
        );
    }

    private function parsePositiveInt(mixed $value): ?int
    {
        $parsed = filter_var($value, FILTER_VALIDATE_INT);
        if ($parsed === false || $parsed <= 0) {
            return null;
        }

        return $parsed;
    }

    private function stringAttr(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function nullableStringAttr(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    private function intAttr(mixed $value): int
    {
        return is_scalar($value) ? (int) $value : 0;
    }

    /**
     * @param array<mixed, mixed> $rawErrors
     *
     * @return array<string, list<string>>
     */
    private function normalizeModelErrors(array $rawErrors): array
    {
        $normalized = [];
        foreach ($rawErrors as $field => $messages) {
            if (!is_string($field) || !is_array($messages)) {
                continue;
            }
            $list = [];
            foreach ($messages as $msg) {
                if (is_string($msg)) {
                    $list[] = $msg;
                }
            }
            if ($list !== []) {
                $normalized[$field] = $list;
            }
        }

        return $normalized;
    }
}
