<?php

declare(strict_types=1);

namespace Tag\Classroom\Infrastructure\Yii;

use CurricularMatrix;
use InstructorTeachingData;
use Tag\Classroom\Application\TeachingAssignmentInput;
use TeachingMatrixes;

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
     * Substitui os vínculos de professor da turma: apaga os atuais (as linhas de matriz saem junto, como no legado) e grava os novos
     * com as linhas de matriz de cada componente. Quem chama valida antes (`validateForUpdate`) e roda numa transação;
     * diferente do legado, nada é apagado antes de validar (issues #1426 e #1445). Os modelos antigos já apagados não
     * são regravados (issue #1448). Mesmo defeito preservado de `saveAll()` (issue #1447, componente sem matriz).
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
            $saved = $teachingData->save();

            foreach ($assignment->disciplines as $disciplineId) {
                $curricularMatrix = CurricularMatrix::model()->find(
                    'stage_fk = :stage_fk and discipline_fk = :discipline_fk and school_year = :year',
                    [':stage_fk' => $stageFk, ':discipline_fk' => $disciplineId, ':year' => $year],
                );
                // Preserva o defeito #1440 do legado; golden master do card 05; remover quando a issue for corrigida.
                // Sem matriz curricular, `$curricularMatrix` é `null` e a leitura abaixo emite o E_WARNING nativo do PHP 8
                // ('Attempt to read property "id" on null'), que o modo YII_DEBUG do config.php silencia, e o id fica nulo.
                // @phpstan-ignore property.nonObject
                $matrixId = $curricularMatrix->id;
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
            }
            $result[] = $errors;
        }

        return $result;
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
