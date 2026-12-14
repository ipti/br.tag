<?php

declare(strict_types=1);

namespace Tag\Classroom\Infrastructure\Yii;

use StudentEnrollment;
use Yii;

use function array_values;
use function implode;
use function is_scalar;

/**
 * Leituras e gravações da ordem diária das matrículas (R4-CLASSROOM-15). Nenhum ActiveRecord sai desta classe, e toda
 * consulta usa parâmetros.
 *
 * Não é `final` para o teste unitário do service poder substituí-la por um dublê.
 */
class EnrollmentOrderRepository
{
    /**
     * A escola (INEP, como texto) da turma, ou `null` se a turma não existir.
     */
    public function schoolOfClassroom(int $classroomId): ?string
    {
        $school = Yii::app()->db->createCommand()
            ->select('school_inep_fk')
            ->from('classroom')
            ->where('id = :id', [':id' => $classroomId])
            ->queryRow();

        if ($school === false) {
            return null;
        }

        $value = $school['school_inep_fk'] ?? null;

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * O nome do aluno e a turma de cada matrícula que existe (as inexistentes não aparecem), numa só consulta. Matrícula
     * sem turma vale 0, como o `(int)` do legado.
     *
     * @param list<int> $enrollmentIds
     *
     * @return array<int, array{name: string, classroom: int}> id da matrícula => nome do aluno e id da turma
     */
    public function enrollmentsOf(array $enrollmentIds): array
    {
        if ($enrollmentIds === []) {
            return [];
        }

        $params = [];
        $placeholders = [];
        foreach (array_values($enrollmentIds) as $index => $id) {
            $placeholders[] = ':id' . $index;
            $params[':id' . $index] = $id;
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = Yii::app()->db->createCommand()
            ->select('e.id, e.classroom_fk, s.name AS student_name')
            ->from('student_enrollment e')
            ->join('student_identification s', 's.id = e.student_fk')
            ->where('e.id IN (' . implode(', ', $placeholders) . ')', $params)
            ->order('e.id')
            ->queryAll();

        $enrollments = [];
        foreach ($rows as $row) {
            $id = $row['id'] ?? null;
            $classroom = $row['classroom_fk'] ?? null;
            $name = $row['student_name'] ?? null;
            if (is_scalar($id)) {
                $enrollments[(int) $id] = [
                    'name' => is_scalar($name) ? (string) $name : '',
                    'classroom' => is_scalar($classroom) ? (int) $classroom : 0,
                ];
            }
        }

        return $enrollments;
    }

    /**
     * Grava só o `daily_order` (e o carimbo `updated_at` do model) da matrícula, pelo `update()` do `StudentEnrollment`
     * (como o lote do card 14, sem revalidar o registro inteiro). `false` se o model recusar ou a matrícula não existir;
     * um erro de banco sobe como exceção.
     */
    public function updateDailyOrder(int $enrollmentId, int $position): bool
    {
        $enrollment = StudentEnrollment::model()->findByPk($enrollmentId);
        if (!$enrollment instanceof StudentEnrollment) {
            return false;
        }

        $enrollment->setAttribute('daily_order', $position);

        return $enrollment->update(['daily_order', 'updated_at']);
    }
}
