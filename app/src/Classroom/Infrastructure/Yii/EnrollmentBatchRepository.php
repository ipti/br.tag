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
    /** @var array<int, StudentEnrollment> cache local para evitar N+1 entre classroomsOf() e update() (#1519) */
    private array $loaded = [];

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
     * A turma de cada matrícula que existe (e, quando `$school` é informado, pertence à escola da sessão — evitando
     * enumeração cross-tenant 404 vs 403, #1560). Também preenche o cache local para `update()` evitar N+1 (#1519).
     *
     * @param list<int> $enrollmentIds
     *
     * @return array<int, int> id da matrícula => id da turma
     */
    public function classroomsOf(array $enrollmentIds, ?string $school = null): array
    {
        $this->loaded = [];
        $classrooms = [];
        foreach (StudentEnrollment::model()->findAllByPk($enrollmentIds) as $enrollment) {
            $id = $enrollment->getAttribute('id');
            $enrollmentSchool = $enrollment->getAttribute('school_inep_id_fk');
            if ($school !== null && (!is_scalar($enrollmentSchool) || (string) $enrollmentSchool !== $school)) {
                continue;
            }
            $classroom = $enrollment->getAttribute('classroom_fk');
            if (is_scalar($id)) {
                $intId = (int) $id;
                $classrooms[$intId] = is_scalar($classroom) ? (int) $classroom : 0;
                $this->loaded[$intId] = $enrollment;
            }
        }

        return $classrooms;
    }

    /**
     * Grava só as colunas informadas da matrícula (`update([colunas])`). Reaproveita o registro pré-carregado por
     * `classroomsOf()` quando disponível (#1519). `false` se o model recusar ou a matrícula não existir.
     *
     * @param array<string, string|null> $values coluna => valor
     */
    public function update(int $enrollmentId, array $values): bool
    {
        $enrollment = $this->loaded[$enrollmentId] ?? StudentEnrollment::model()->findByPk($enrollmentId);
        unset($this->loaded[$enrollmentId]);
        if (!$enrollment instanceof StudentEnrollment) {
            return false;
        }

        foreach ($values as $column => $value) {
            $enrollment->setAttribute($column, $value);
        }

        return $enrollment->update(array_keys($values));
    }
}
