<?php

declare(strict_types=1);

namespace Tag\Classroom\Infrastructure\Yii;

use Tag\Classroom\Domain\EnrollmentBatchKind;
use Yii;

use function implode;
use function is_scalar;

/**
 * O que as telas de lote da turma mostram (`batchupdate`, `batchupdatetotal`, `batchupdatetransport` e
 * `batchupdatenrollment`), no lugar da consulta que três delas faziam dentro da view (R4-CLASSROOM-14).
 *
 * Os valores seguem como o banco os entrega (inteiros ou texto, `null` onde a coluna é nula): as views os passam direto ao
 * `CHtml::dropDownList`, então o HTML é o mesmo do legado.
 *
 * Não é `final` para o teste poder substituí-la por um dublê.
 */
class ClassroomBatchEnrollmentReader
{
    /**
     * Uma linha por matrícula da turma, com o nome do aluno, na ordem das telas: nome do aluno e, em empate, id da
     * matrícula (o legado ordenava só por nome; o desempate torna a ordem determinística).
     *
     * @return list<array{id: mixed, studentName: mixed, admissionType: mixed, currentStageSituation: mixed, stageId: mixed, status: mixed, publicTransport: mixed, reenrollment: mixed}>
     */
    public function enrollmentsOf(int $classroomId): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = Yii::app()->db->createCommand()
            ->select('e.id, e.admission_type, e.current_stage_situation, e.edcenso_stage_vs_modality_fk, e.status, e.public_transport, e.reenrollment, s.name AS student_name')
            ->from('student_enrollment e')
            ->join('student_identification s', 's.id = e.student_fk')
            ->where('e.classroom_fk = :classroom_fk', [':classroom_fk' => $classroomId])
            ->order('s.name, e.id')
            ->queryAll();

        $enrollments = [];
        foreach ($rows as $row) {
            $enrollments[] = [
                'id' => $row['id'],
                'studentName' => $row['student_name'],
                'admissionType' => $row['admission_type'],
                'currentStageSituation' => $row['current_stage_situation'],
                'stageId' => $row['edcenso_stage_vs_modality_fk'],
                'status' => $row['status'],
                'publicTransport' => $row['public_transport'],
                'reenrollment' => $row['reenrollment'],
            ];
        }

        return $enrollments;
    }

    /**
     * As etapas que a tela de etapa e situação oferece (id => nome), na ordem que o banco devolve (por id, sem
     * `ORDER BY`, como o `SELECT` fixo do legado).
     *
     * @return array<int, mixed>
     */
    public function stageOptions(): array
    {
        $ids = EnrollmentBatchKind::STAGE_OPTION_IDS;
        $params = [];
        $placeholders = [];
        foreach ($ids as $index => $id) {
            $placeholders[] = ':stage' . $index;
            $params[':stage' . $index] = $id;
        }

        /** @var list<array<string, mixed>> $stages */
        $stages = Yii::app()->db->createCommand('SELECT id, name FROM edcenso_stage_vs_modality WHERE id IN (' . implode(', ', $placeholders) . ')')
            ->queryAll(true, $params);

        $options = [];
        foreach ($stages as $stage) {
            if (is_scalar($stage['id'])) {
                $options[(int) $stage['id']] = $stage['name'];
            }
        }

        return $options;
    }
}
