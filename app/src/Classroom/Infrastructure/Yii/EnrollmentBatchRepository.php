<?php

declare(strict_types=1);

namespace Tag\Classroom\Infrastructure\Yii;

use Classroom;
use StudentEnrollment;

use function array_keys;
use function is_scalar;

/**
 * Leituras e gravações dos lotes de matrícula. Nenhum ActiveRecord sai desta classe, e toda consulta usa parâmetros.
 *
 * A gravação passa pelo `update()` do `StudentEnrollment` (como o legado) para manter os comportamentos do model (por
 * exemplo, o carimbo `updated_at`).
 *
 * Não é `final` para o teste unitário do service poder substituí-la por um dublê.
 */
class EnrollmentBatchRepository
{
    /**
     * A escola (INEP, como texto) da turma, ou `null` se a turma não existir.
     */
    public function schoolOfClassroom(int $classroomId): ?string
    {
        $classroom = Classroom::model()->findByPk($classroomId);
        if (!$classroom instanceof Classroom) {
            return null;
        }

        $school = $classroom->getAttribute('school_inep_fk');

        return is_scalar($school) ? (string) $school : '';
    }

    /**
     * A turma de cada matrícula que existe (as inexistentes não aparecem). Matrícula sem turma vale 0, como o `(int)` do
     * legado.
     *
     * @param list<int> $enrollmentIds
     *
     * @return array<int, int> id da matrícula => id da turma
     */
    public function classroomsOf(array $enrollmentIds): array
    {
        $classrooms = [];
        foreach (StudentEnrollment::model()->findAllByPk($enrollmentIds) as $enrollment) {
            $id = $enrollment->getAttribute('id');
            $classroom = $enrollment->getAttribute('classroom_fk');
            if (is_scalar($id)) {
                $classrooms[(int) $id] = is_scalar($classroom) ? (int) $classroom : 0;
            }
        }

        return $classrooms;
    }

    /**
     * Grava só as colunas informadas da matrícula (`update([colunas])`). `false` se o model recusar ou a matrícula não
     * existir; um erro de banco sobe como exceção.
     *
     * @param array<string, string|null> $values coluna => valor
     */
    public function update(int $enrollmentId, array $values): bool
    {
        $enrollment = StudentEnrollment::model()->findByPk($enrollmentId);
        if (!$enrollment instanceof StudentEnrollment) {
            return false;
        }

        foreach ($values as $column => $value) {
            $enrollment->setAttribute($column, $value);
        }

        return $enrollment->update(array_keys($values));
    }
}
