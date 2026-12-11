<?php

declare(strict_types=1);

namespace Tag\Classroom\Infrastructure\Yii;

use Classroom;
use StudentEnrollment;
use StudentIdentification;

/**
 * A lista de matrículas da turma que o formulário de edição mostra (abas de alunos e de ordem diária). Nenhum
 * ActiveRecord sai desta classe.
 *
 * Não é `final` para o teste poder substituí-la por um dublê.
 */
class ClassroomEnrollmentReader
{
    /**
     * Uma linha por matrícula, na ordem da relação `Classroom::studentEnrollments` (ordem diária e nome do aluno), com as
     * chaves que `_form.php` lê. Os valores seguem como o legado os entregava à view (inteiros do banco, texto do
     * nome e o status por extenso de `StudentEnrollment::getCurrentStatus()`).
     *
     * @return list<array{enrollmentId: mixed, studentId: mixed, studentName: mixed, dailyOrder: mixed, status: mixed}>
     */
    public function read(int $classroomId): array
    {
        $classroom = Classroom::model()->findByPk($classroomId);
        if (!$classroom instanceof Classroom) {
            return [];
        }

        $enrollments = $classroom->getRelated('studentEnrollments');
        if (!is_iterable($enrollments)) {
            return [];
        }

        $rows = [];
        foreach ($enrollments as $enrollment) {
            if (!$enrollment instanceof StudentEnrollment) {
                continue;
            }
            $student = $enrollment->getRelated('studentFk');

            $rows[] = [
                'enrollmentId' => $enrollment->getAttribute('id'),
                'studentId' => $student instanceof StudentIdentification ? $student->getAttribute('id') : null,
                'studentName' => $student instanceof StudentIdentification ? $student->getAttribute('name') : null,
                'dailyOrder' => $enrollment->getAttribute('daily_order'),
                'status' => $enrollment->getCurrentStatus(),
            ];
        }

        return $rows;
    }
}
