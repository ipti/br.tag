<?php

declare(strict_types=1);

namespace Tag\Classroom\Infrastructure\Yii;

use CurricularMatrix;
use InstructorTeachingData;
use Tag\Classroom\Application\TeachingAssignmentInput;
use TeachingMatrixes;
use Yii;

use function is_array;
use function is_string;

/**
 * Valida e grava os vínculos de professor da turma (`InstructorTeachingData`) e as linhas de matriz curricular
 * (`TeachingMatrixes`). Nenhum ActiveRecord sai desta classe.
 *
 * Não é `final` para o teste unitário do service poder substituí-la por um dublê.
 */
class TeachingDataWriteRepository
{
    /**
     * Valida os vínculos ainda sem turma gravada (o `classroom_id_fk` fica de fora: é sempre o da turma recém-criada).
     *
     * Como o legado, a validação para no primeiro vínculo inválido: os seguintes não são validados e voltam sem erros.
     *
     * @param list<TeachingAssignmentInput> $assignments
     *
     * @return list<array<string, list<string>>> erros de cada vínculo, na ordem recebida
     */
    public function validate(?string $school, array $assignments): array
    {
        return $this->validateAssignments(null, $school, $assignments, false);
    }

    /**
     * Valida os vínculos da atualização, já com a turma gravada (o `classroom_id_fk` entra na validação, como no
     * legado) e com o `instructor_inep_id` que a atualização grava. Para no primeiro vínculo inválido, como `validate()`.
     *
     * @param list<TeachingAssignmentInput> $assignments
     *
     * @return list<array<string, list<string>>> erros de cada vínculo, na ordem recebida
     */
    public function validateForUpdate(int $classroomId, ?string $school, array $assignments): array
    {
        return $this->validateAssignments($classroomId, $school, $assignments, true);
    }

    /**
     * Verifica se todos os componentes curriculares dos vínculos possuem matriz curricular cadastrada para a etapa e ano
     * letivo (#1440 e #1447).
     *
     * @param list<TeachingAssignmentInput> $assignments
     *
     * @return list<array<string, list<string>>> erros de matriz por vínculo, na ordem recebida
     */
    public function validateCurricularMatrices(string|int|null $stageFk, ?int $year, array $assignments): array
    {
        $result = [];
        foreach ($assignments as $assignment) {
            $errors = [];
            foreach ($assignment->disciplines as $disciplineId) {
                $curricularMatrix = CurricularMatrix::model()->find(
                    'stage_fk = :stage_fk and discipline_fk = :discipline_fk and school_year = :year',
                    [':stage_fk' => $stageFk, ':discipline_fk' => $disciplineId, ':year' => $year],
                );
                if (!$curricularMatrix instanceof CurricularMatrix) {
                    $errors['disciplines'][] = "Componente curricular {$disciplineId} sem matriz curricular cadastrada para a etapa e ano letivo.";
                }
            }
            $result[] = $errors;
        }

        return $result;
    }

    /**
     * Substitui os vínculos de professor da turma: apaga os atuais (as linhas de matriz saem junto, como no legado) e grava os novos
     * com as linhas de matriz de cada componente. Quem chama valida antes (`validateForUpdate` e `validateCurricularMatrices`) e roda numa transação.
     *
     * @param list<TeachingAssignmentInput> $assignments
     */
    public function replaceAll(int $classroomId, ?string $school, string|int|null $stageFk, ?int $year, array $assignments): bool
    {
        foreach (InstructorTeachingData::model()->findAllByAttributes(['classroom_id_fk' => $classroomId]) as $existing) {
            $existing->delete();
        }

        return $this->persist($classroomId, $school, $stageFk, $year, $assignments, true);
    }

    /**
     * Grava os vínculos e, para cada componente curricular, a linha em `teaching_matrixes`.
     *
     * Como o legado, para de gravar vínculos ao primeiro que falhar e devolve `false`. Defeito preservado (issue
     * #1440 na criação, #1447 na atualização): componente sem matriz curricular na etapa e ano lê `->id` de `null`
     * (aviso do PHP) e a linha de matriz é recusada em silêncio pela validação, sem derrubar o cadastro.
     *
     * @param list<TeachingAssignmentInput> $assignments
     */
    public function saveAll(int $classroomId, ?string $school, string|int|null $stageFk, ?int $year, array $assignments): bool
    {
        return $this->persist($classroomId, $school, $stageFk, $year, $assignments, false);
    }

    /**
     * @param list<TeachingAssignmentInput> $assignments
     */
    private function persist(int $classroomId, ?string $school, string|int|null $stageFk, ?int $year, array $assignments, bool $withInep): bool
    {
        foreach ($assignments as $assignment) {
            $teachingData = $this->build($classroomId, $school, $assignment, $withInep);
            if (!$teachingData->save()) {
                return false;
            }

            foreach ($assignment->disciplines as $disciplineId) {
                $curricularMatrix = CurricularMatrix::model()->find(
                    'stage_fk = :stage_fk and discipline_fk = :discipline_fk and school_year = :year',
                    [':stage_fk' => $stageFk, ':discipline_fk' => $disciplineId, ':year' => $year],
                );
                if (!$curricularMatrix instanceof CurricularMatrix) {
                    return false;
                }
                $teachingMatrixes = new TeachingMatrixes();
                $teachingMatrixes->setAttribute('curricular_matrix_fk', $curricularMatrix->getPrimaryKey());
                $teachingMatrixes->setAttribute('teaching_data_fk', $teachingData->getPrimaryKey());
                if (!$teachingMatrixes->save()) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param list<TeachingAssignmentInput> $assignments
     *
     * @return list<array<string, list<string>>>
     */
    private function validateAssignments(?int $classroomId, ?string $school, array $assignments, bool $withInep): array
    {
        $result = [];
        $valid = true;

        foreach ($assignments as $assignment) {
            $errors = [];
            if ($valid) {
                $model = $this->build($classroomId, $school, $assignment, $withInep);
                $attributes = [];
                foreach ($model->attributeNames() as $name) {
                    // Sem turma gravada (criação), o `classroom_id_fk` fica de fora: é o da turma recém-criada.
                    if (is_string($name) && ($classroomId !== null || $name !== 'classroom_id_fk')) {
                        $attributes[] = $name;
                    }
                }
                $valid = $model->validate($attributes);
                $errors = self::errorsOf($model);

                if ($valid && $school !== null && $assignment->instructor !== null && (string) $assignment->instructor !== '') {
                    if (!$this->instructorBelongsToSchool((string) $assignment->instructor, $school, $classroomId)) {
                        $valid = false;
                        $errors['instructor_fk'][] = 'Professor não pertence à escola da turma.';
                    }
                }
            }
            $result[] = $errors;
        }

        return $result;
    }

    private function instructorBelongsToSchool(string $instructorId, string $school, ?int $classroomId): bool
    {
        $sql = 'SELECT ii.id FROM instructor_identification ii WHERE ii.id = :id AND ('
            . 'ii.school_inep_id_fk = :school '
            . 'OR EXISTS (SELECT 1 FROM instructor_teaching_data itd WHERE itd.instructor_fk = ii.id AND (itd.school_inep_id_fk = :school';
        $params = [':id' => $instructorId, ':school' => $school];

        if ($classroomId !== null) {
            $sql .= ' OR itd.classroom_id_fk = :classroomId';
            $params[':classroomId'] = $classroomId;
        }

        $sql .= '))) LIMIT 1';

        $found = Yii::app()->db->createCommand($sql)->queryScalar($params);

        return $found !== false && $found !== null;
    }

    private function build(?int $classroomId, ?string $school, TeachingAssignmentInput $assignment, bool $withInep): InstructorTeachingData
    {
        $teachingData = new InstructorTeachingData();
        $teachingData->setAttribute('classroom_id_fk', $classroomId);
        $teachingData->setAttribute('school_inep_id_fk', $school);
        $teachingData->setAttribute('instructor_fk', $assignment->instructor);
        if ($withInep) {
            $teachingData->setAttribute('instructor_inep_id', $assignment->inep);
        }
        $teachingData->setAttribute('role', $assignment->role);
        $teachingData->setAttribute('contract_type', $assignment->contractType);
        $teachingData->setAttribute('regent', $assignment->regent);

        return $teachingData;
    }

    /**
     * @return array<string, list<string>>
     */
    private static function errorsOf(InstructorTeachingData $model): array
    {
        $errors = [];
        foreach ($model->getErrors() as $attribute => $messages) {
            $list = [];
            if (is_array($messages)) {
                foreach ($messages as $message) {
                    if (is_string($message)) {
                        $list[] = $message;
                    }
                }
            }
            $errors[(string) $attribute] = $list;
        }

        return $errors;
    }
}
