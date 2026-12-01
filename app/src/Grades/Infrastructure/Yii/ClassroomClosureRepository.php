<?php

declare(strict_types=1);

namespace Tag\Grades\Infrastructure\Yii;

use CDbConnection;
use Classroom;
use RuntimeException;
use Tag\Grades\Domain\ClassroomStageContext;
use TagUtils;
use Yii;

use function class_exists;
use function is_array;
use function is_callable;
use function is_int;
use function is_numeric;

/**
 * Repositório Yii de fechamento de turma (`DefaultController::actionClassClosure`).
 *
 * Encapsula as duas consultas de seleção de turmas (lote de até 10 ou turma única da escola),
 * a consulta parametrizada de disciplinas da matriz curricular (`ed.id < 100`), o disparo do
 * `CalculateGradeResultsUsecase` e a gravação de `classroom.is_closed = 1`.
 *
 * Devolve apenas DTOs `readonly` (nenhum ActiveRecord sai de `Infrastructure/Yii`).
 * Não é `final` para permitir dublês em memória nos testes unitários mantendo autowiring PHP-DI.
 */
class ClassroomClosureRepository
{
    public const int BATCH_LIMIT = 10;

    /**
     * @return list<ClassroomStageContext>
     */
    public function findClassroomsToClose(string $schoolInep, int $schoolYear, ?int $classroomId): array
    {
        $command = $this->db()->createCommand()
            ->select('c.id, c.edcenso_stage_vs_modality_fk, esvm.edcenso_associated_stage_id')
            ->from('classroom c')
            ->leftJoin('edcenso_stage_vs_modality esvm', 'esvm.id = c.edcenso_stage_vs_modality_fk');

        if ($classroomId === null) {
            $command
                ->where(
                    'c.school_inep_fk = :school AND c.school_year = :year AND c.aee = 0 AND c.is_closed = 0',
                    [
                        ':school' => $schoolInep,
                        ':year' => $schoolYear,
                    ],
                )
                ->limit(self::BATCH_LIMIT);
        } else {
            $command->where(
                'c.school_inep_fk = :school AND c.id = :classroomId',
                [
                    ':school' => $schoolInep,
                    ':classroomId' => $classroomId,
                ],
            );
        }

        $rows = $command->queryAll();

        $contexts = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !isset($row['id'], $row['edcenso_stage_vs_modality_fk'])) {
                continue;
            }

            $classroomStageId = $this->toInt($row['edcenso_stage_vs_modality_fk']);
            $associatedStageId = $this->toNullableInt($row['edcenso_associated_stage_id'] ?? null);

            $contexts[] = new ClassroomStageContext(
                classroomId: $this->toInt($row['id']),
                classroomStageId: $classroomStageId,
                isMultiStage: (bool) TagUtils::isMultiStage($classroomStageId),
                isMinorEducation: (bool) TagUtils::isStageMinorEducation($associatedStageId),
            );
        }

        return $contexts;
    }

    /**
     * Consulta parametrizada das disciplinas da matriz curricular (`ed.id < 100`).
     *
     * @return list<int>
     */
    public function findCurricularDisciplineIds(int $stageId, int $schoolYear): array
    {
        $rows = $this->db()->createCommand()
            ->select('cm.discipline_fk')
            ->from('curricular_matrix cm')
            ->join('edcenso_discipline ed', 'ed.id = cm.discipline_fk')
            ->where('cm.stage_fk = :stage_fk AND cm.school_year = :year AND ed.id < 100', [
                ':stage_fk' => $stageId,
                ':year' => $schoolYear,
            ])
            ->order('ed.name ASC')
            ->queryAll();

        $ids = [];
        foreach ($rows as $row) {
            if (is_array($row) && isset($row['discipline_fk'])) {
                $ids[] = $this->toInt($row['discipline_fk']);
            }
        }

        return $ids;
    }

    /**
     * Executa o cálculo inicial de `grade_results` por disciplina (equivalente a `DefaultController::saveGradeResults`).
     */
    public function calculateGradeResults(int $classroomId, int $disciplineId, int $stageId): void
    {
        Yii::import('application.modules.grades.usecases.CalculateGradeResultsUsecase', true);
        $usecaseClass = 'CalculateGradeResultsUsecase';
        if (!class_exists($usecaseClass)) {
            throw new RuntimeException('Classe CalculateGradeResultsUsecase não encontrada.');
        }

        $instance = new $usecaseClass($classroomId, $disciplineId, $stageId);
        $callable = [$instance, 'exec'];
        if (!is_callable($callable)) {
            throw new RuntimeException('Método exec() ausente em CalculateGradeResultsUsecase.');
        }

        $callable();
    }

    public function markClosed(int $classroomId): void
    {
        $classroom = Classroom::model()->findByPk($classroomId);
        if (!$classroom instanceof Classroom) {
            return;
        }

        $classroom->setAttribute('is_closed', 1);
        $classroom->save();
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

    private function toNullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $this->toInt($value);
    }
}
