<?php

declare(strict_types=1);

namespace Tag\Grades\Infrastructure\Yii;

use CDbConnection;
use CDbCriteria;
use GradeResults;
use StudentEnrollment;
use Tag\Grades\Domain\EnrollmentGradeContext;
use Tag\Grades\Domain\GradeResultData;
use Tag\Grades\Domain\Situation;
use Yii;

use function in_array;
use function is_array;
use function is_float;
use function is_int;
use function is_numeric;
use function is_string;

/**
 * Repositório Yii de matrículas, `grade_results` e sincronização de status de matrícula.
 *
 * Não retorna ActiveRecord fora de `Infrastructure/Yii`: devolve DTOs `readonly`.
 * Não é `final` para permitir dublês em memória nos testes unitários dos services mantendo
 * o autowiring direto no container PHP-DI.
 */
class GradeResultRepository
{
    /**
     * Status de matrícula elegíveis para atualização automática de aprovação/reprovação
     * (1 = MATRICULADO, 6 = APROVADO, 8 = REPROVADO, 13 = REINTEGRADO — igual a ChangeEnrollmentStatusUsecase).
     */
    private const array UPDATABLE_ENROLLMENT_STATUSES = [1, 6, 8, 13];

    /**
     * @return list<EnrollmentGradeContext>
     */
    public function findActiveEnrollmentsForCalculation(
        int $classroomId,
        ?int $filterByStageId,
        int $disciplineId,
        bool $isMinorEducation,
    ): array {
        $criteria = new CDbCriteria();
        $criteria->alias = 'se';
        $criteria->join = 'JOIN student_identification si ON si.id = se.student_fk';
        $criteria->condition = 'se.classroom_fk = :classroomId AND (se.status IN (1, 2, 6, 7, 8, 9, 10) OR se.status IS NULL)';
        $criteria->params = [':classroomId' => $classroomId];

        if ($filterByStageId !== null) {
            $criteria->condition .= ' AND se.edcenso_stage_vs_modality_fk = :stageId';
            $criteria->params[':stageId'] = $filterByStageId;
        }

        $criteria->order = 'se.daily_order ASC, si.name ASC';

        $enrollments = StudentEnrollment::model()->findAll($criteria);

        $contexts = [];
        foreach ($enrollments as $enrollment) {
            $frequency = $isMinorEducation
                ? $enrollment->totalStudentEnrolmentFrequency()
                : $enrollment->studentEnrolmentFrequencyPerDiscipline($disciplineId);

            $currentStatus = $enrollment->getCurrentStatus();

            $contexts[] = new EnrollmentGradeContext(
                enrollmentId: $this->toInt($enrollment->getAttribute('id')),
                currentStatus: is_string($currentStatus) ? $currentStatus : null,
                frequency: $this->toScalarOrNull($frequency),
            );
        }

        return $contexts;
    }

    public function findOrCreateForEnrollmentDiscipline(
        int $enrollmentId,
        int $disciplineId,
        ?int $finalRecoveryUnityId = null,
    ): GradeResultData {
        $record = GradeResults::model()->find(
            'enrollment_fk = :enrollment_fk and discipline_fk = :discipline_fk',
            [
                ':enrollment_fk' => $enrollmentId,
                ':discipline_fk' => $disciplineId,
            ]
        );

        if (!$record instanceof GradeResults) {
            $record = new GradeResults();
            $record->enrollment_fk = $enrollmentId;
            $record->discipline_fk = $disciplineId;
            $record->save();
        }

        $unitGrades = [];
        for ($i = 1; $i <= 8; $i++) {
            $unitGrades[] = $this->toScalarOrNull($record->getAttribute('grade_' . $i));
        }

        $partialRecoveryGrades = [];
        for ($order = 1; $order <= 8; $order++) {
            $partialRecoveryGrades[$order] = $this->toScalarOrNull($record->getAttribute('rec_partial_' . $order));
        }

        $finalRecoveryGrade = $finalRecoveryUnityId !== null
            ? $this->loadFinalRecoveryGrade($enrollmentId, $disciplineId, $finalRecoveryUnityId)
            : null;

        $situationRaw = $record->getAttribute('situation');

        return new GradeResultData(
            id: $this->toInt($record->getAttribute('id')),
            enrollmentId: $enrollmentId,
            disciplineId: $disciplineId,
            unitGrades: $unitGrades,
            partialRecoveryGrades: $partialRecoveryGrades,
            semAverage1: $this->toScalarOrNull($record->getAttribute('sem_avarage_1')),
            semAverage2: $this->toScalarOrNull($record->getAttribute('sem_avarage_2')),
            semRecPartial1: $this->toScalarOrNull($record->getAttribute('sem_rec_partial_1')),
            semRecPartial2: $this->toScalarOrNull($record->getAttribute('sem_rec_partial_2')),
            finalMedia: $this->toScalarOrNull($record->getAttribute('final_media')),
            recFinal: $this->toScalarOrNull($record->getAttribute('rec_final')),
            situation: is_string($situationRaw) ? $situationRaw : null,
            finalRecoveryGrade: $finalRecoveryGrade,
        );
    }

    public function saveFinalMedia(int $gradeResultId, float $finalMedia): void
    {
        $record = GradeResults::model()->findByPk($gradeResultId);
        if (!$record instanceof GradeResults) {
            return;
        }

        $record->setAttribute('final_media', $finalMedia);
        $record->save();
    }

    public function saveFinalRecoveryMedia(int $gradeResultId, float $recFinal): void
    {
        $record = GradeResults::model()->findByPk($gradeResultId);
        if (!$record instanceof GradeResults) {
            return;
        }

        $record->setAttribute('rec_final', $recFinal);
        $record->save();
    }

    public function saveSituation(int $gradeResultId, string $situation): bool
    {
        $record = GradeResults::model()->findByPk($gradeResultId);
        if (!$record instanceof GradeResults) {
            return false;
        }

        $record->setAttribute('situation', $situation);

        return $record->save();
    }

    /**
     * Atualiza `student_enrollment.status` para 6 (APROVADO) ou 8 (REPROVADO)
     * com base nas disciplinas com `requires_exam = 1`, replicando `ChangeEnrollmentStatusUsecase`.
     */
    public function syncEnrollmentStatus(int $enrollmentId): void
    {
        $enrollment = StudentEnrollment::model()->findByPk($enrollmentId);
        if (!$enrollment instanceof StudentEnrollment) {
            return;
        }

        $statusRaw = $enrollment->getAttribute('status');
        if ($statusRaw === null || $statusRaw === '') {
            return;
        }

        $currentStatus = is_int($statusRaw) ? $statusRaw : (is_string($statusRaw) ? (int) $statusRaw : -1);
        if (!in_array($currentStatus, self::UPDATABLE_ENROLLMENT_STATUSES, true)) {
            return;
        }

        $rows = $this->db()->createCommand()
            ->select('gr.situation')
            ->from('grade_results gr')
            ->join('edcenso_discipline d', 'd.id = gr.discipline_fk')
            ->where('gr.enrollment_fk = :enrollmentId AND d.requires_exam = 1', [
                ':enrollmentId' => $enrollmentId,
            ])
            ->queryAll();

        $approvedInAll = true;
        foreach ($rows as $row) {
            if (is_array($row) && ($row['situation'] ?? null) === Situation::Disapproved->value) {
                $approvedInAll = false;
                break;
            }
        }

        $enrollment->status = $approvedInAll ? 6 : 8;
        $enrollment->save();
    }

    private function loadFinalRecoveryGrade(int $enrollmentId, int $disciplineId, int $finalRecoveryUnityId): float|int|string|null
    {
        $row = $this->db()->createCommand()
            ->select('g.grade')
            ->from('grade g')
            ->join('grade_unity_modality gum', 'g.grade_unity_modality_fk = gum.id')
            ->join('grade_unity gu', 'gum.grade_unity_fk = gu.id')
            ->where(
                'g.discipline_fk = :disciplineId AND g.enrollment_fk = :enrollmentId AND gu.id = :finalRecoveryId',
                [
                    ':disciplineId' => $disciplineId,
                    ':enrollmentId' => $enrollmentId,
                    ':finalRecoveryId' => $finalRecoveryUnityId,
                ]
            )
            ->order('g.id ASC')
            ->limit(1)
            ->queryRow();

        if (!is_array($row)) {
            return null;
        }

        return $this->toScalarOrNull($row['grade'] ?? null);
    }

    private function db(): CDbConnection
    {
        return Yii::app()->getDb();
    }

    private function toInt(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (int) $value;
        }

        return 0;
    }

    private function toScalarOrNull(mixed $value): float|int|string|null
    {
        if (is_float($value) || is_int($value) || is_string($value)) {
            return $value;
        }

        return null;
    }
}
