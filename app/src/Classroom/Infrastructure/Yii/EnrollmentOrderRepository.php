<?php

declare(strict_types=1);

namespace Tag\Classroom\Infrastructure\Yii;

use StudentEnrollment;
use Yii;

use function array_keys;
use function implode;
use function is_array;
use function is_scalar;

/**
 * Leituras e gravações da ordem diária das matrículas (R4-CLASSROOM-15). Nenhum ActiveRecord sai desta classe, e toda
 * consulta usa parâmetros.
 *
 * Não é `final` para o teste unitário do service poder substituí-la por um dublê.
 */
class EnrollmentOrderRepository
{
    /** @var array<int, StudentEnrollment> cache local para evitar N+1 em updateDailyOrder() (#1519) */
    private array $loaded = [];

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

        if (!is_array($school)) {
            return null;
        }

        $value = $school['school_inep_fk'] ?? null;

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * O nome do aluno e a turma de cada matrícula que existe (e, quando `$school` é informado, pertence à escola da
     * sessão — evitando enumeração cross-tenant 404 vs 403, #1560), numa só consulta.
     *
     * @param list<int> $enrollmentIds
     *
     * @return array<int, array{name: string, classroom: int}> id da matrícula => nome do aluno e id da turma
     */
    public function enrollmentsOf(array $enrollmentIds, ?string $school = null): array
    {
        $this->loaded = [];
        if ($enrollmentIds === []) {
            return [];
        }

        $params = [];
        $placeholders = [];
        foreach ($enrollmentIds as $index => $id) {
            $placeholders[] = ':id' . $index;
            $params[':id' . $index] = $id;
        }

        $command = Yii::app()->db->createCommand()
            ->select('e.id, e.classroom_fk, s.name AS student_name')
            ->from('student_enrollment e')
            ->join('student_identification s', 's.id = e.student_fk');

        $where = 'e.id IN (' . implode(', ', $placeholders) . ')';
        if ($school !== null) {
            $command->join('classroom c', 'c.id = e.classroom_fk');
            $where .= ' AND c.school_inep_fk = :school';
            $params[':school'] = $school;
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = $command->where($where, $params)->order('e.id')->queryAll();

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

        if ($enrollments !== []) {
            foreach (StudentEnrollment::model()->findAllByPk(array_keys($enrollments)) as $model) {
                $id = $model->getAttribute('id');
                if (is_scalar($id)) {
                    $this->loaded[(int) $id] = $model;
                }
            }
        }

        return $enrollments;
    }

    /**
     * Grava só o `daily_order` (e o carimbo `updated_at` do model) da matrícula, reaproveitando o registro pré-carregado
     * em lote por `enrollmentsOf()` (#1519).
     */
    public function updateDailyOrder(int $enrollmentId, int $position): bool
    {
        $enrollment = $this->loaded[$enrollmentId] ?? StudentEnrollment::model()->findByPk($enrollmentId);
        unset($this->loaded[$enrollmentId]);
        if (!$enrollment instanceof StudentEnrollment) {
            return false;
        }

        $enrollment->setAttribute('daily_order', $position);

        return $enrollment->update(['daily_order', 'updated_at']);
    }
}
