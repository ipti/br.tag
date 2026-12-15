<?php

declare(strict_types=1);

namespace Tag\Student\Domain\Enrollment;

/**
 * Politica de decisao sobre exclusao de matricula.
 *
 * Preserva explicitamente as duas regras legadas divergentes (pergunta 4 do epico / #1483):
 * - regra da tela de matricula (`EnrollmentController::actionCheckEnrollmentDelete`): considera faltas,
 *   notas e `grade_results`;
 * - regra da ficha do aluno (`StudentController::actionGetGradesAndFrequency`, usada no R4-STUDENT-17):
 *   considera faltas e notas diferentes de zero, ignorando `grade_results`.
 */
final class EnrollmentDeletionPolicy
{
    public const string ENROLLMENT_BLOCKED_MESSAGE = 'Essa matrícula não pode ser excluída porque existe frequência ou notas associadas a ela!';
    public const string ENROLLMENT_ALLOWED_MESSAGE = 'Tem certeza que deseja excluir a matrícula? Essa ação não pode ser desfeita!';

    public const string STUDENT_FILE_BLOCKED_MESSAGE = 'A matrícula não pode ser excluída, pois já contém notas e/ou frequência cadastradas.';
    public const string STUDENT_FILE_ALLOWED_MESSAGE = 'matricula excluida com sucesso';

    public function blockedByEnrollmentCheck(int $faults, int $grades, int $gradeResults): bool
    {
        return $faults > 0 || $grades > 0 || $gradeResults > 0;
    }

    public function evaluateEnrollmentCheck(int $faults, int $grades, int $gradeResults): EnrollmentDeletionVerdict
    {
        $blocked = $this->blockedByEnrollmentCheck($faults, $grades, $gradeResults);

        return new EnrollmentDeletionVerdict(
            blocked: $blocked,
            message: $blocked ? self::ENROLLMENT_BLOCKED_MESSAGE : self::ENROLLMENT_ALLOWED_MESSAGE,
        );
    }

    public function blockedByStudentFileCheck(int $faults, int $nonZeroGrades, int $gradeResults = 0): bool
    {
        return $faults > 0 || $nonZeroGrades > 0 || $gradeResults > 0;
    }

    public function evaluateStudentFileCheck(int $faults, int $nonZeroGrades, int $gradeResults = 0): EnrollmentDeletionVerdict
    {
        $blocked = $this->blockedByStudentFileCheck($faults, $nonZeroGrades, $gradeResults);

        return new EnrollmentDeletionVerdict(
            blocked: $blocked,
            message: $blocked ? self::STUDENT_FILE_BLOCKED_MESSAGE : self::STUDENT_FILE_ALLOWED_MESSAGE,
        );
    }
}
