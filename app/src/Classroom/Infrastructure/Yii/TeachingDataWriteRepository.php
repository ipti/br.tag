<?php

declare(strict_types=1);

namespace Tag\Classroom\Infrastructure\Yii;

use CurricularMatrix;
use InstructorTeachingData;
use Tag\Classroom\Application\TeachingAssignmentInput;
use TeachingMatrixes;

use function is_array;
use function is_string;
use function trigger_error;

use const E_USER_WARNING;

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
        $result = [];
        $valid = true;

        foreach ($assignments as $assignment) {
            $errors = [];
            if ($valid) {
                $model = $this->build(null, $school, $assignment);
                $attributes = [];
                foreach ($model->attributeNames() as $name) {
                    if (is_string($name) && $name !== 'classroom_id_fk') {
                        $attributes[] = $name;
                    }
                }
                $valid = $model->validate($attributes);
                $errors = self::errorsOf($model);
            }
            $result[] = $errors;
        }

        return $result;
    }

    /**
     * Grava os vínculos e, para cada componente curricular, a linha em `teaching_matrixes`.
     *
     * Como o legado, para de gravar vínculos ao primeiro que falhar e devolve `false`. Defeito preservado (issue
     * #1438): componente sem matriz curricular na etapa e ano lê `->id` de `null` (aviso do PHP) e a linha de
     * matriz é recusada em silêncio pela validação, sem derrubar o cadastro.
     *
     * @param list<TeachingAssignmentInput> $assignments
     */
    public function saveAll(int $classroomId, ?string $school, string|int|null $stageFk, ?int $year, array $assignments): bool
    {
        foreach ($assignments as $assignment) {
            $teachingData = $this->build($classroomId, $school, $assignment);
            $saved = $teachingData->save();

            foreach ($assignment->disciplines as $disciplineId) {
                $curricularMatrix = CurricularMatrix::model()->find(
                    'stage_fk = :stage_fk and discipline_fk = :discipline_fk and school_year = :year',
                    [':stage_fk' => $stageFk, ':discipline_fk' => $disciplineId, ':year' => $year],
                );
                if ($curricularMatrix === null) {
                    // Defeito preservado (issue #1438): o legado lia `$curricularMatrix->id` sobre `null`, o que no PHP 8
                    // é um aviso (não uma exceção) e deixa o id nulo. O aviso, com o mesmo texto, segue sendo emitido.
                    trigger_error('Attempt to read property "id" on null', E_USER_WARNING);
                    $matrixId = null;
                } else {
                    $matrixId = $curricularMatrix->id;
                }
                $teachingMatrixes = new TeachingMatrixes();
                $teachingMatrixes->setAttribute('curricular_matrix_fk', $matrixId);
                $teachingMatrixes->setAttribute('teaching_data_fk', $teachingData->getPrimaryKey());
                $teachingMatrixes->save();
            }

            if (!$saved) {
                return false;
            }
        }

        return true;
    }

    private function build(?int $classroomId, ?string $school, TeachingAssignmentInput $assignment): InstructorTeachingData
    {
        $teachingData = new InstructorTeachingData();
        $teachingData->setAttribute('classroom_id_fk', $classroomId);
        $teachingData->setAttribute('school_inep_id_fk', $school);
        $teachingData->setAttribute('instructor_fk', $assignment->instructor);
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
