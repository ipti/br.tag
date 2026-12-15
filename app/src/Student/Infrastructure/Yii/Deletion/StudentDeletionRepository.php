<?php

declare(strict_types=1);

namespace Tag\Student\Infrastructure\Yii\Deletion;

use CDbCriteria;
use ClassFaults;
use Classroom;
use Grade;
use GradeResults;
use IAuthManager;
use StudentDocumentsAndAddress;
use StudentEnrollment;
use StudentEnrollmentHistory;
use StudentIdentification;
use StudentRestrictions;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Student\Domain\Deletion\StudentFileEnrollmentCounts;
use Throwable;
use Yii;

use function is_scalar;

/**
 * Repositorio concreto (nao final, para duble em testes) da exclusao de aluno e
 * da exclusao condicional de matricula pela ficha (`actionGetGradesAndFrequency`).
 *
 * Devolve apenas escalares e DTOs `readonly`; nenhum ActiveRecord vaza para `Application` ou `Domain`.
 */
class StudentDeletionRepository
{
    public function assertScopedStudentExists(int $studentId, UserContext $user): void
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
    }

    /**
     * Apaga matriculas, documentos, restricoes e ficha do aluno na ordem legada.
     *
     * Quando `$rollbackOnFailure` e verdadeiro e ja existe transacao ativa (ex.: `IntegrationTestCase`),
     * usa `SAVEPOINT r4_student_delete` para desfazer exclusoes parciais em caso de erro de FK.
     */
    public function deleteStudentCascade(int $studentId, bool $rollbackOnFailure = false): bool
    {
        $useSavepoint = $rollbackOnFailure && $this->hasActiveTransaction();
        if ($useSavepoint) {
            Yii::app()->getDb()->createCommand('SAVEPOINT r4_student_delete')->execute();
        }

        try {
            $enrollments = StudentEnrollment::model()->findAllByAttributes(['student_fk' => $studentId]);
            $allEnrollmentsDeleted = true;
            foreach ($enrollments as $enrollment) {
                if ($this->intAttr($enrollment->getAttribute('id')) > 0) {
                    $allEnrollmentsDeleted = $allEnrollmentsDeleted && $enrollment->delete();
                }
            }

            $documents = StudentDocumentsAndAddress::model()->findByAttributes(['id' => $studentId]);
            if ($documents instanceof StudentDocumentsAndAddress && $this->intAttr($documents->getAttribute('id')) > 0) {
                $documents->delete();
            }

            $restrictions = StudentRestrictions::model()->findByAttributes(['student_fk' => $studentId]);
            if ($restrictions instanceof StudentRestrictions && $this->intAttr($restrictions->getAttribute('id')) > 0) {
                $restrictions->delete();
            }

            $student = StudentIdentification::model()->findByPk($studentId);
            if ($student instanceof StudentIdentification && $this->intAttr($student->getAttribute('id')) > 0) {
                $student->delete();
            }

            if ($useSavepoint) {
                if (!$allEnrollmentsDeleted) {
                    Yii::app()->getDb()->createCommand('ROLLBACK TO SAVEPOINT r4_student_delete')->execute();
                }
                Yii::app()->getDb()->createCommand('RELEASE SAVEPOINT r4_student_delete')->execute();
            }

            return $allEnrollmentsDeleted;
        } catch (Throwable $exception) {
            if ($useSavepoint) {
                try {
                    Yii::app()->getDb()->createCommand('ROLLBACK TO SAVEPOINT r4_student_delete')->execute();
                    Yii::app()->getDb()->createCommand('RELEASE SAVEPOINT r4_student_delete')->execute();
                } catch (Throwable) {
                    // Preserva a excecao original.
                }
            }

            throw $exception;
        }
    }

    /**
     * Conta faltas (por aluno + turma via `schedule`) e notas diferentes de zero da matricula,
     * preservando a regra da ficha do aluno (`actionGetGradesAndFrequency`, pergunta 4 do epico).
     */
    public function countStudentFileEnrollmentDependencies(int $enrollmentId, UserContext $user): StudentFileEnrollmentCounts
    {
        $enrollment = StudentEnrollment::model()->findByPk($enrollmentId);
        if (!$enrollment instanceof StudentEnrollment) {
            throw new NotFoundException('Matrícula não encontrada.');
        }

        $student = $enrollment->getRelated('studentFk');
        $classroom = $enrollment->getRelated('classroomFk');

        if (!$this->canAccessAllSchools($user)) {
            $userSchool = (string) $user->school;
            $enrollmentSchool = $this->stringAttr($enrollment->getAttribute('school_inep_id_fk'));
            $studentSchool = $student instanceof StudentIdentification
                ? $this->stringAttr($student->getAttribute('school_inep_id_fk'))
                : '';
            if ($enrollmentSchool !== $userSchool && $studentSchool !== $userSchool) {
                throw new NotFoundException('Matrícula não encontrada.');
            }
        }

        if (!$student instanceof StudentIdentification || !$classroom instanceof Classroom) {
            throw new NotFoundException('Matrícula não encontrada.');
        }

        $faultsCriteria = new CDbCriteria();
        $faultsCriteria->join = 'INNER JOIN schedule s ON s.id = t.schedule_fk';
        $faultsCriteria->condition = 't.student_fk = :student_fk AND s.classroom_fk = :classroom_id';
        $faultsCriteria->params = [
            ':student_fk' => $this->intAttr($student->getAttribute('id')),
            ':classroom_id' => $this->intAttr($classroom->getAttribute('id')),
        ];
        $faults = (int) ClassFaults::model()->count($faultsCriteria);

        $gradesCriteria = new CDbCriteria();
        $gradesCriteria->condition = 'enrollment_fk = :idEnrollment AND (grade IS NOT NULL AND grade != 0)';
        $gradesCriteria->params = [':idEnrollment' => $enrollmentId];
        $nonZeroGrades = (int) Grade::model()->count($gradesCriteria);

        $gradeResults = (int) GradeResults::model()->countByAttributes(['enrollment_fk' => $enrollmentId]);

        return new StudentFileEnrollmentCounts(
            enrollmentId: $this->intAttr($enrollment->getAttribute('id')),
            faults: $faults,
            nonZeroGrades: $nonZeroGrades,
            gradeResults: $gradeResults,
        );
    }

    public function deleteEnrollmentWithHistory(int $enrollmentId): void
    {
        StudentEnrollmentHistory::model()->deleteAll(
            'student_enrollment_fk = :enrollment_fk',
            [':enrollment_fk' => $enrollmentId],
        );

        $enrollment = StudentEnrollment::model()->findByPk($enrollmentId);
        if ($enrollment instanceof StudentEnrollment) {
            $enrollment->delete();
        }
    }

    private function hasActiveTransaction(): bool
    {
        return $this->isNotNull(Yii::app()->getDb()->getCurrentTransaction());
    }

    private function isNotNull(mixed $value): bool
    {
        return $value !== null;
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

    private function intAttr(mixed $value): int
    {
        return is_scalar($value) ? (int) $value : 0;
    }

    private function stringAttr(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
