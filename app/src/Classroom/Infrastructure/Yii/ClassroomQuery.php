<?php

declare(strict_types=1);

namespace Tag\Classroom\Infrastructure\Yii;

use CDbConnection;
use Tag\Classroom\Domain\ClassroomSummary;
use Tag\Shared\Auth\SqlRowMapper;
use Yii;

use function is_array;

/**
 * Consulta parametrizada de turmas (`classroom`) via `CDbConnection` (sem ActiveRecord).
 *
 * Reproduz as duas consultas de `grades/DefaultController::actionGrades` com `DISTINCT` no join de
 * `instructor_teaching_data` para nunca duplicar turmas quando um professor tem mais de uma linha de ensino.
 * Não é `final` para permitir substituição por dublê em testes unitários preservando o autowiring do PHP-DI.
 */
class ClassroomQuery
{
    public function __construct(private readonly ?CDbConnection $connection = null)
    {
    }

    /**
     * Turmas distintas em que o professor (`instructor_identification.users_fk`) leciona na escola e ano informados.
     *
     * @return list<ClassroomSummary>
     */
    public function findForInstructor(int $userId, string $schoolInep, int $year): array
    {
        $rows = $this->db()
            ->createCommand(
                'SELECT DISTINCT '
                . 'c.id, c.name, c.school_inep_fk, c.school_year, c.edcenso_stage_vs_modality_fk, c.turn '
                . 'FROM classroom c '
                . 'INNER JOIN instructor_teaching_data itd ON itd.classroom_id_fk = c.id '
                . 'INNER JOIN instructor_identification ii ON ii.id = itd.instructor_fk '
                . 'WHERE c.school_year = :school_year '
                . 'AND c.school_inep_fk = :school_inep_fk '
                . 'AND ii.users_fk = :users_fk '
                . 'ORDER BY c.name ASC, c.id ASC',
            )
            ->queryAll(true, [
                ':school_year' => $year,
                ':school_inep_fk' => $schoolInep,
                ':users_fk' => $userId,
            ]);

        return self::hydrateAll($rows);
    }

    /**
     * Todas as turmas da escola e do ano informados (gestor, coordenador, leitor, administrador e superusuário).
     *
     * @return list<ClassroomSummary>
     */
    public function findForSchool(string $schoolInep, int $year): array
    {
        $rows = $this->db()
            ->createCommand(
                'SELECT c.id, c.name, c.school_inep_fk, c.school_year, c.edcenso_stage_vs_modality_fk, c.turn '
                . 'FROM classroom c '
                . 'WHERE c.school_year = :school_year '
                . 'AND c.school_inep_fk = :school_inep_fk '
                . 'ORDER BY c.name ASC, c.id ASC',
            )
            ->queryAll(true, [
                ':school_year' => $year,
                ':school_inep_fk' => $schoolInep,
            ]);

        return self::hydrateAll($rows);
    }

    /**
     * @param array<mixed> $rows
     *
     * @return list<ClassroomSummary>
     */
    private static function hydrateAll(array $rows): array
    {
        $items = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $items[] = new ClassroomSummary(
                    id: SqlRowMapper::asInt($row['id'] ?? null),
                    name: SqlRowMapper::asString($row['name'] ?? ''),
                    schoolInepFk: SqlRowMapper::asString($row['school_inep_fk'] ?? ''),
                    schoolYear: SqlRowMapper::asInt($row['school_year'] ?? null),
                    edcensoStageVsModalityFk: SqlRowMapper::asString($row['edcenso_stage_vs_modality_fk'] ?? ''),
                    turn: SqlRowMapper::asNullableString($row['turn'] ?? null),
                );
            }
        }

        return $items;
    }

    private function db(): CDbConnection
    {
        return $this->connection ?? Yii::app()->getDb();
    }
}
