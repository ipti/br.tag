<?php

declare(strict_types=1);

namespace Tag\ClassDiary\Infrastructure\Yii;

use CDbCriteria;
use Classroom;
use PDO;
use Tag\ClassDiary\Domain\DiaryClassroomCard;
use Tag\ClassDiary\Domain\DiaryClassroomOption;
use Yii;

use function is_array;
use function is_int;
use function is_numeric;
use function is_string;

/**
 * Repositorio Yii/ActiveRecord para listagem de turmas e disciplinas do diario de classe.
 *
 * Concreto e nao-`final` para permitir dubles em memoria nos testes unitarios.
 * Nenhum ActiveRecord sai desta camada.
 */
class DiaryClassroomRepository
{
    /**
     * Turmas das paginas (`actionClassContents`, `actionValidateClassContents`, `actionFrequency`)
     * para professor: filtra por escola, ano e lecionacao do usuario.
     *
     * @return list<DiaryClassroomOption>
     */
    public function findPageClassroomsForInstructor(int $userId, string $schoolInep, int $year): array
    {
        $criteria = new CDbCriteria();
        $criteria->alias = 'c';
        $criteria->select = 'c.id, c.name, c.edcenso_stage_vs_modality_fk';
        $criteria->join = ' JOIN instructor_teaching_data ON instructor_teaching_data.classroom_id_fk = c.id '
            . 'JOIN instructor_identification ON instructor_teaching_data.instructor_fk = instructor_identification.id ';
        $criteria->condition = 'c.school_year = :school_year AND c.school_inep_fk = :school_inep_fk AND instructor_identification.users_fk = :users_fk';
        $criteria->order = 'name';
        $criteria->params = [
            ':school_year' => $year,
            ':school_inep_fk' => $schoolInep,
            ':users_fk' => $userId,
        ];

        return $this->mapOptions(Classroom::model()->findAll($criteria));
    }

    /**
     * Turmas das paginas para demais perfis: todas da escola e ano da sessao, ordenadas por nome.
     *
     * @return list<DiaryClassroomOption>
     */
    public function findPageClassroomsForNonInstructor(string $schoolInep, int $year): array
    {
        $criteria = new CDbCriteria();
        $criteria->select = 'id, name, edcenso_stage_vs_modality_fk';
        $criteria->condition = 'school_year = :school_year AND school_inep_fk = :school_inep_fk';
        $criteria->order = 'name';
        $criteria->params = [
            ':school_year' => $year,
            ':school_inep_fk' => $schoolInep,
        ];

        return $this->mapOptions(Classroom::model()->findAll($criteria));
    }

    /**
     * Origem: `ClassesService::getClassroomsInstructor` (etapa maior, `unified_frequency = 0`).
     * Preservado sem filtro de escola (pergunta 7 do epico).
     *
     * @return list<DiaryClassroomCard>
     */
    public function findHomeMajorClassroomsForInstructor(int $userId, int $year, ?int $disciplineId): array
    {
        if ($disciplineId !== null) {
            $sql = 'SELECT c.id, esvm.id AS stage_fk, ii.name AS instructor_name, ed.id AS edcenso_discipline_fk,
                ed.name AS discipline_name, esvm.name AS stage_name, c.name
                FROM instructor_teaching_data itd
                JOIN teaching_matrixes tm ON itd.id = tm.teaching_data_fk
                JOIN instructor_identification ii ON itd.instructor_fk = ii.id
                JOIN curricular_matrix cm ON tm.curricular_matrix_fk = cm.id
                JOIN edcenso_discipline ed ON ed.id = cm.discipline_fk
                JOIN classroom c ON c.id = itd.classroom_id_fk
                JOIN edcenso_stage_vs_modality esvm ON esvm.id = c.edcenso_stage_vs_modality_fk
                WHERE ii.users_fk = :users_fk AND esvm.id NOT BETWEEN 14 AND 18 AND esvm.unified_frequency = :unified_frequency
                AND ed.id = :discipline_id AND c.school_year = :user_year
                ORDER BY ii.name';

            $rows = Yii::app()->db->createCommand($sql)
                ->bindValue(':users_fk', $userId, PDO::PARAM_INT)
                ->bindValue(':discipline_id', $disciplineId, PDO::PARAM_INT)
                ->bindValue(':unified_frequency', 0, PDO::PARAM_INT)
                ->bindValue(':user_year', $year, PDO::PARAM_INT)
                ->queryAll();
        } else {
            $sql = 'SELECT c.id, esvm.id AS stage_fk, ii.name AS instructor_name, ed.id AS edcenso_discipline_fk,
                ed.name AS discipline_name, esvm.name AS stage_name, c.name
                FROM instructor_teaching_data itd
                JOIN teaching_matrixes tm ON itd.id = tm.teaching_data_fk
                JOIN instructor_identification ii ON itd.instructor_fk = ii.id
                JOIN curricular_matrix cm ON tm.curricular_matrix_fk = cm.id
                JOIN edcenso_discipline ed ON ed.id = cm.discipline_fk
                JOIN classroom c ON c.id = itd.classroom_id_fk
                JOIN edcenso_stage_vs_modality esvm ON esvm.id = c.edcenso_stage_vs_modality_fk
                WHERE ii.users_fk = :users_fk AND esvm.id NOT BETWEEN 14 AND 18 AND c.school_year = :user_year
                AND esvm.unified_frequency = :unified_frequency
                ORDER BY ii.name';

            $rows = Yii::app()->db->createCommand($sql)
                ->bindValue(':users_fk', $userId, PDO::PARAM_INT)
                ->bindValue(':unified_frequency', 0, PDO::PARAM_INT)
                ->bindValue(':user_year', $year, PDO::PARAM_INT)
                ->queryAll();
        }

        return $this->mapMajorCards($rows);
    }

    /**
     * Origem: `ClassesService::getMinorSchoolingClassrooms` (etapas 14..18 ou `unified_frequency = 1`).
     * Preservado sem filtro de escola (pergunta 7 do epico).
     *
     * @return list<DiaryClassroomCard>
     */
    public function findHomeMinorClassroomsForInstructor(int $userId, int $year): array
    {
        $sql = 'SELECT c.id, esvm.name AS stage_name, c.name, c.edcenso_stage_vs_modality_fk AS stage_fk
            FROM classroom c
            JOIN instructor_teaching_data ON instructor_teaching_data.classroom_id_fk = c.id
            JOIN instructor_identification ON instructor_teaching_data.instructor_fk = instructor_identification.id
            JOIN edcenso_stage_vs_modality esvm ON esvm.id = c.edcenso_stage_vs_modality_fk
            WHERE c.school_year = :school_year AND instructor_identification.users_fk = :users_fk
            AND (esvm.id BETWEEN 14 AND 18 OR esvm.unified_frequency = :unified_frequency)';

        $rows = Yii::app()->db->createCommand($sql)
            ->bindValue(':school_year', $year, PDO::PARAM_INT)
            ->bindValue(':unified_frequency', 1, PDO::PARAM_INT)
            ->bindValue(':users_fk', $userId, PDO::PARAM_INT)
            ->queryAll();

        return $this->mapMinorCards($rows);
    }

    /**
     * Cartoes de etapa maior para perfis nao-professor (corrige tela em branco em `classdiary/default/index`):
     * turmas da escola e ano da sessao, uma entrada por disciplina da matriz curricular da etapa.
     *
     * @return list<DiaryClassroomCard>
     */
    public function findHomeMajorClassroomsForNonInstructor(
        string $schoolInep,
        int $year,
        ?int $disciplineId,
    ): array {
        $sql = 'SELECT DISTINCT c.id, esvm.id AS stage_fk, NULL AS instructor_name, ed.id AS edcenso_discipline_fk,
            ed.name AS discipline_name, esvm.name AS stage_name, c.name
            FROM classroom c
            JOIN edcenso_stage_vs_modality esvm ON esvm.id = c.edcenso_stage_vs_modality_fk
            JOIN curricular_matrix cm ON cm.stage_fk = c.edcenso_stage_vs_modality_fk AND cm.school_year = c.school_year
            JOIN edcenso_discipline ed ON ed.id = cm.discipline_fk
            WHERE c.school_inep_fk = :school_inep_fk AND c.school_year = :school_year
            AND esvm.id NOT BETWEEN 14 AND 18 AND esvm.unified_frequency = :unified_frequency';

        if ($disciplineId !== null) {
            $sql .= ' AND ed.id = :discipline_id';
        }
        $sql .= ' ORDER BY c.name, ed.name';

        $command = Yii::app()->db->createCommand($sql)
            ->bindValue(':school_inep_fk', $schoolInep)
            ->bindValue(':school_year', $year, PDO::PARAM_INT)
            ->bindValue(':unified_frequency', 0, PDO::PARAM_INT);

        if ($disciplineId !== null) {
            $command->bindValue(':discipline_id', $disciplineId, PDO::PARAM_INT);
        }

        return $this->mapMajorCards($command->queryAll());
    }

    /**
     * Cartoes de etapa menor (ou frequencia unificada) para perfis nao-professor:
     * turmas da escola e ano da sessao nas etapas 14..18 ou com `unified_frequency = 1`.
     *
     * @return list<DiaryClassroomCard>
     */
    public function findHomeMinorClassroomsForNonInstructor(string $schoolInep, int $year): array
    {
        $sql = 'SELECT c.id, esvm.name AS stage_name, c.name, c.edcenso_stage_vs_modality_fk AS stage_fk
            FROM classroom c
            JOIN edcenso_stage_vs_modality esvm ON esvm.id = c.edcenso_stage_vs_modality_fk
            WHERE c.school_inep_fk = :school_inep_fk AND c.school_year = :school_year
            AND (esvm.id BETWEEN 14 AND 18 OR esvm.unified_frequency = :unified_frequency)
            ORDER BY c.name';

        $rows = Yii::app()->db->createCommand($sql)
            ->bindValue(':school_inep_fk', $schoolInep)
            ->bindValue(':school_year', $year, PDO::PARAM_INT)
            ->bindValue(':unified_frequency', 1, PDO::PARAM_INT)
            ->queryAll();

        return $this->mapMinorCards($rows);
    }

    /**
     * Origem: `InstructorService::getDisciplines`.
     *
     * @return array<int, string>
     */
    public function findInstructorDisciplines(int $userId, int $year): array
    {
        $sql = 'SELECT ed.id, ed.name
            FROM teaching_matrixes tm
            JOIN instructor_teaching_data itd ON itd.id = tm.teaching_data_fk
            JOIN instructor_identification ii ON ii.id = itd.instructor_fk
            JOIN curricular_matrix cm ON cm.id = tm.curricular_matrix_fk
            JOIN edcenso_discipline ed ON ed.id = cm.discipline_fk
            JOIN classroom c ON c.id = itd.classroom_id_fk
            WHERE ii.users_fk = :users_fk AND c.school_year = :user_year
            ORDER BY ed.name';

        $rows = Yii::app()->db->createCommand($sql)
            ->bindValue(':users_fk', $userId, PDO::PARAM_INT)
            ->bindValue(':user_year', $year, PDO::PARAM_INT)
            ->queryAll();

        $disciplines = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (is_numeric($row['id'] ?? null)) {
                $disciplines[(int) $row['id']] = is_string($row['name'] ?? null) ? $row['name'] : '';
            }
        }

        return $disciplines;
    }

    /**
     * Disciplinas que o professor leciona na turma (matriz de ensino), ordenadas por nome.
     *
     * @return list<array{id: int, name: string}>
     */
    public function findClassroomDisciplinesForInstructor(int $userId, int $classroomId): array
    {
        $sql = 'SELECT ed.id, ed.name
            FROM teaching_matrixes tm
            JOIN instructor_teaching_data itd ON itd.id = tm.teaching_data_fk
            JOIN instructor_identification ii ON ii.id = itd.instructor_fk
            JOIN curricular_matrix cm ON cm.id = tm.curricular_matrix_fk
            JOIN edcenso_discipline ed ON ed.id = cm.discipline_fk
            WHERE ii.users_fk = :userid AND itd.classroom_id_fk = :crid
            ORDER BY ed.name';

        $rows = Yii::app()->db->createCommand($sql)
            ->bindValue(':userid', $userId, PDO::PARAM_INT)
            ->bindValue(':crid', $classroomId, PDO::PARAM_INT)
            ->queryAll();

        return $this->mapDisciplineRows($rows);
    }

    /**
     * Disciplinas da matriz curricular da etapa no ano letivo da sessao, ordenadas por nome.
     *
     * @return list<array{id: int, name: string}>
     */
    public function findStageDisciplinesForYear(string $stageFk, int $year): array
    {
        $sql = 'SELECT ed.id, ed.name
            FROM curricular_matrix
            JOIN edcenso_discipline ed ON ed.id = curricular_matrix.discipline_fk
            WHERE stage_fk = :stage_fk AND school_year = :year
            ORDER BY ed.name';

        $rows = Yii::app()->db->createCommand($sql)
            ->bindValue(':stage_fk', $stageFk)
            ->bindValue(':year', $year, PDO::PARAM_INT)
            ->queryAll();

        return $this->mapDisciplineRows($rows);
    }

    /**
     * @param array<mixed> $rows
     * @return list<array{id: int, name: string}>
     */
    private function mapDisciplineRows(array $rows): array
    {
        $disciplines = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !is_numeric($row['id'] ?? null)) {
                continue;
            }
            $disciplines[] = [
                'id' => (int) $row['id'],
                'name' => is_string($row['name'] ?? null) ? $row['name'] : '',
            ];
        }

        return $disciplines;
    }

    /**
     * @param array<Classroom> $rows
     * @return list<DiaryClassroomOption>
     */
    private function mapOptions(array $rows): array
    {
        $options = [];
        foreach ($rows as $row) {
            $rawId = $row->getAttribute('id');
            $rawName = $row->getAttribute('name');
            $rawStage = $row->getAttribute('edcenso_stage_vs_modality_fk');
            $options[] = new DiaryClassroomOption(
                id: is_numeric($rawId) ? (int) $rawId : 0,
                name: is_string($rawName) ? $rawName : '',
                edcenso_stage_vs_modality_fk: is_string($rawStage) ? $rawStage : (is_numeric($rawStage) ? (string) $rawStage : ''),
            );
        }

        return $options;
    }

    /**
     * @param array<mixed> $rows
     * @return list<DiaryClassroomCard>
     */
    private function mapMajorCards(array $rows): array
    {
        $cards = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $rawStage = $row['stage_fk'] ?? 0;
            $stageFk = is_int($rawStage) ? $rawStage : (is_numeric($rawStage) ? (int) $rawStage : '');
            $cards[] = new DiaryClassroomCard(
                id: is_numeric($row['id'] ?? null) ? (int) $row['id'] : 0,
                stage_fk: $stageFk,
                instructor_name: is_string($row['instructor_name'] ?? null) ? $row['instructor_name'] : null,
                edcenso_discipline_fk: is_numeric($row['edcenso_discipline_fk'] ?? null) ? (int) $row['edcenso_discipline_fk'] : null,
                discipline_name: is_string($row['discipline_name'] ?? null) ? $row['discipline_name'] : null,
                stage_name: is_string($row['stage_name'] ?? null) ? $row['stage_name'] : '',
                name: is_string($row['name'] ?? null) ? $row['name'] : '',
            );
        }

        return $cards;
    }

    /**
     * @param array<mixed> $rows
     * @return list<DiaryClassroomCard>
     */
    private function mapMinorCards(array $rows): array
    {
        $cards = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $rawStage = $row['stage_fk'] ?? '';
            $stageFk = is_string($rawStage) ? $rawStage : (is_int($rawStage) ? $rawStage : (is_numeric($rawStage) ? (string) $rawStage : ''));
            $cards[] = new DiaryClassroomCard(
                id: is_numeric($row['id'] ?? null) ? (int) $row['id'] : 0,
                stage_fk: $stageFk,
                instructor_name: null,
                edcenso_discipline_fk: null,
                discipline_name: null,
                stage_name: is_string($row['stage_name'] ?? null) ? $row['stage_name'] : '',
                name: is_string($row['name'] ?? null) ? $row['name'] : '',
            );
        }

        return $cards;
    }
}
