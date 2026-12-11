<?php

declare(strict_types=1);

namespace Tag\Student\Infrastructure\Yii\Enrollment;

use ClassFaults;
use Classroom;
use Exception;
use Grade;
use GradeResults;
use IAuthManager;
use StudentEnrollment;
use StudentIdentification;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Student\Domain\Enrollment\EnrollmentDeletionCounts;
use Tag\Student\Domain\Enrollment\EnrollmentPersistenceResult;
use Tag\Student\Domain\Enrollment\EnrollmentSummary;
use Yii;

use function filter_var;
use function is_array;
use function is_scalar;
use function is_string;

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
        } catch (Exception) {
            // Preserva comportamento legado (R4-STUDENT-06 / #1484): qualquer Exception no save()
            // vira erro fixo de matricula duplicada nos dois campos.
            return new EnrollmentPersistenceResult(
                saved: false,
                enrollment: null,
                errors: [
                    'student_fk' => [Yii::t('default', 'Student Fk') . ' ' . Yii::t('default', 'already enrolled in this classroom.')],
                    'classroom_fk' => [Yii::t('default', 'Classroom') . ' ' . Yii::t('default', 'already have in this student enrolled.')],
                ],
            );
        }

        return new EnrollmentPersistenceResult(
            saved: false,
            enrollment: null,
            errors: $this->normalizeModelErrors($model->getErrors()),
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
     * Conta dependencias segundo a regra atual de `EnrollmentController::actionCheckEnrollmentDelete`.
     *
     * Preserva deliberadamente a consulta legada `ClassFaults` com `student_fk = $enrollmentId`
     * (pergunta 4 do epico / issue #1482), coberta pelo golden master R4-STUDENT-06.
     */
    public function countEnrollmentCheckDependencies(int $enrollmentId): EnrollmentDeletionCounts
    {
        $faults = (int) ClassFaults::model()->countByAttributes(['student_fk' => $enrollmentId]);
        $grades = (int) Grade::model()->countByAttributes(['enrollment_fk' => $enrollmentId]);
        $gradeResults = (int) GradeResults::model()->countByAttributes(['enrollment_fk' => $enrollmentId]);

        return new EnrollmentDeletionCounts(
            faults: $faults,
            grades: $grades,
            gradeResults: $gradeResults,
        );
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
