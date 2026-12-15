<?php

declare(strict_types=1);

namespace Tag\Classroom\Infrastructure\Yii;

use Classroom;
use ClassroomVsGradeRules;
use InstructorTeachingData;
use StudentAeeRecord;
use StudentEnrollment;
use Yii;

use function is_scalar;
use function is_string;

/**
 * Leituras e gravações da exclusão de turma. Nenhum ActiveRecord sai desta classe, e toda consulta usa parâmetros.
 *
 * Não é `final` para o teste unitário do service poder substituí-la por um dublê.
 */
class ClassroomDeletionRepository
{
    public function __construct()
    {
        // `StudentAeeRecord` mora no módulo `aeerecord`, que só o `ClassroomModule::init()` importa. Fora de uma requisição
        // do módulo (teste, console) a classe precisa ser importada aqui.
        Yii::import('application.modules.aeerecord.models.*');
    }

    /**
     * A escola e o nome da turma, ou `null` se ela não existir.
     *
     * @return array{school: string|null, name: string|null}|null
     */
    public function find(int $classroomId): ?array
    {
        $classroom = Classroom::model()->findByPk($classroomId);
        if (!$classroom instanceof Classroom) {
            return null;
        }

        $school = $classroom->getAttribute('school_inep_fk');
        $name = $classroom->getAttribute('name');

        return [
            'school' => is_scalar($school) ? (string) $school : null,
            'name' => is_string($name) ? $name : null,
        ];
    }

    /**
     * Matrículas da turma, de qualquer status.
     */
    public function countEnrollments(int $classroomId): int
    {
        return (int) StudentEnrollment::model()->countByAttributes(['classroom_fk' => $classroomId]);
    }

    /**
     * Vínculos de professor da turma.
     */
    public function countTeachingAssignments(int $classroomId): int
    {
        return (int) InstructorTeachingData::model()->countByAttributes(['classroom_id_fk' => $classroomId]);
    }

    /**
     * Apaga os registros de AEE da turma (só os dela) e devolve quantos foram removidos.
     */
    public function deleteAeeRecords(int $classroomId): int
    {
        return StudentAeeRecord::model()->deleteAllByAttributes(['classroom_fk' => $classroomId]);
    }

    /**
     * Apaga os vínculos de regra de avaliação da turma (`classroom_vs_grade_rules`), que não possuem ON DELETE CASCADE.
     */
    public function deleteGradeRules(int $classroomId): void
    {
        ClassroomVsGradeRules::model()->deleteAllByAttributes(['classroom_fk' => $classroomId]);
    }

    /**
     * Apaga a turma. `false` quando o `delete()` do model recusa (por exemplo, usuário com papel somente leitura).
     * Um erro de banco (FK) sobe como exceção.
     */
    public function delete(int $classroomId): bool
    {
        $classroom = Classroom::model()->findByPk($classroomId);

        return $classroom instanceof Classroom && $classroom->delete();
    }
}
