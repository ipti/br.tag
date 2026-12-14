<?php

declare(strict_types=1);

namespace Tag\Classroom\Infrastructure\Yii;

use CDbConnection;
use stdClass;
use Tag\Shared\Auth\SqlRowMapper;

use Yii;

use function array_key_exists;
use function array_keys;
use function count;
use function implode;
use function is_array;
use function is_float;
use function is_int;
use function is_scalar;
use function is_string;

/**
 * Consultas de leitura do formulário da turma (R4-CLASSROOM-16), extraídas de `DefaultController`: regras de avaliação,
 * estrutura da escola, etapas, atividades complementares, horários e matriz curricular com calendários. Nenhum ActiveRecord
 * sai daqui, e toda consulta usa parâmetros (`bindValue`).
 *
 * Mantém as consultas do legado, com o mesmo conjunto de linhas e a mesma ordem: as listas de catálogo saem por `id`
 * (o legado não tinha `ORDER BY`, e o MySQL as devolvia na ordem do índice primário, que é a de `id`; o `ORDER BY id`
 * só fixa essa ordem, e o golden master do card 09 é o árbitro); as regras da turma não têm `ORDER BY`, como antes.
 *
 * Não é `final` para o teste unitário dos services poder substituí-la por um dublê.
 */
class ClassroomLookupQuery
{
    /** Colunas de `school_configuration` que guardam os horários dos turnos (`ShiftTimes`). */
    private const array SHIFT_COLUMNS = [
        'morning_initial',
        'morning_final',
        'afternoom_initial',
        'afternoom_final',
        'night_initial',
        'night_final',
        'allday_initial',
        'allday_final',
    ];

    public function __construct(private readonly ?CDbConnection $connection = null)
    {
    }

    /**
     * A escola (INEP, como texto) da turma, ou `null` se a turma não existir.
     */
    public function schoolOfClassroom(int $classroomId): ?string
    {
        $command = $this->db()->createCommand('SELECT school_inep_fk FROM classroom WHERE id = :id');
        $command->bindValue(':id', $classroomId);
        $row = $command->queryRow();

        if (!is_array($row)) {
            return null;
        }

        $school = $row['school_inep_fk'] ?? null;

        return is_scalar($school) ? (string) $school : '';
    }

    /**
     * As regras de avaliação ligadas à turma, de qualquer ano e sem `ORDER BY` (como o legado).
     *
     * @return list<array{id: int, name: string}>
     */
    public function gradeRulesOfClassroom(int $classroomId): array
    {
        $command = $this->db()->createCommand(
            'SELECT gr.id, gr.name FROM grade_rules gr '
            . 'JOIN classroom_vs_grade_rules cvgr ON cvgr.grade_rules_fk = gr.id '
            . 'JOIN classroom c ON c.id = cvgr.classroom_fk '
            . 'WHERE c.id = :classroomId',
        );
        $command->bindValue(':classroomId', $classroomId);

        return self::namedOptions($command->queryAll());
    }

    /**
     * Todas as regras de avaliação de um ano letivo.
     *
     * @return list<array{id: int, name: string}>
     */
    public function gradeRulesOfYear(int $year): array
    {
        $command = $this->db()->createCommand('SELECT id, name FROM grade_rules WHERE school_year = :year ORDER BY id');
        $command->bindValue(':year', $year);

        return self::namedOptions($command->queryAll());
    }

    /**
     * Os campos da estrutura da escola que decidem os tipos de atendimento oferecidos, ou `null` se a escola não tem
     * `school_structure`.
     *
     * @return array{complementaryActivities: int|string|null, aee: int|string|null}|null
     */
    public function schoolStructureOf(string $school): ?array
    {
        $command = $this->db()->createCommand(
            'SELECT complementary_activities, aee FROM school_structure WHERE school_inep_id_fk = :school LIMIT 1',
        );
        $command->bindValue(':school', $school);
        $row = $command->queryRow();

        if (!is_array($row)) {
            return null;
        }

        return [
            'complementaryActivities' => self::scalarOrNull($row['complementary_activities'] ?? null),
            'aee' => self::scalarOrNull($row['aee'] ?? null),
        ];
    }

    /**
     * O catálogo de etapas de ensino (`edcenso_stage_vs_modality`), por `id`. Quem filtra por tipo de atendimento é o
     * `StageFilterByAssistance`.
     *
     * @return list<array{id: int, name: string}>
     */
    public function stages(): array
    {
        $command = $this->db()->createCommand('SELECT id, name FROM edcenso_stage_vs_modality ORDER BY id');

        return self::namedOptions($command->queryAll());
    }

    /**
     * O catálogo de atividades complementares, por `id`, menos as já escolhidas (`NOT IN` parametrizado; sem escolhidas, o
     * catálogo inteiro).
     *
     * @param list<int> $selectedIds
     *
     * @return list<array{id: int, name: string}>
     */
    public function complementaryActivitiesExcept(array $selectedIds): array
    {
        $sql = 'SELECT id, name FROM edcenso_complementary_activity_type';
        $placeholders = [];
        foreach (array_keys($selectedIds) as $index) {
            $placeholders[] = ':selected' . $index;
        }
        if (count($placeholders) > 0) {
            $sql .= ' WHERE id NOT IN (' . implode(', ', $placeholders) . ')';
        }
        $command = $this->db()->createCommand($sql . ' ORDER BY id');
        foreach ($selectedIds as $index => $selectedId) {
            $command->bindValue(':selected' . $index, $selectedId);
        }

        return self::namedOptions($command->queryAll());
    }

    /**
     * A configuração de horários da escola (`school_configuration`): um objeto com uma propriedade por coluna de
     * `SHIFT_COLUMNS` (`HH:MM:SS` ou `null`), ou `null` se a escola não tem a configuração. É objeto (e não lista) para o
     * service ler a propriedade como o legado lia (`$config->morning_initial`).
     */
    public function shiftTimesOf(string $school): ?stdClass
    {
        $command = $this->db()->createCommand(
            'SELECT ' . implode(', ', self::SHIFT_COLUMNS) . ' FROM school_configuration WHERE school_inep_id_fk = :school LIMIT 1',
        );
        $command->bindValue(':school', $school);
        $row = $command->queryRow();

        if (!is_array($row)) {
            return null;
        }

        $times = new stdClass();
        foreach (self::SHIFT_COLUMNS as $column) {
            $value = array_key_exists($column, $row) ? $row[$column] : null;
            $times->{$column} = is_string($value) ? $value : null;
        }

        return $times;
    }

    /**
     * Os componentes da matriz curricular da etapa no ano. Os valores seguem como o banco os devolveu.
     *
     * @return list<array{id: int|string|null, name: string|null}>
     */
    public function disciplinesOfStage(int $stageId, int $year): array
    {
        $command = $this->db()->createCommand(
            'SELECT ed.id, ed.name FROM curricular_matrix cm '
            . 'JOIN edcenso_discipline ed ON ed.id = cm.discipline_fk '
            . 'WHERE cm.stage_fk = :id AND cm.school_year = :year',
        );
        $command->bindValue(':id', $stageId);
        $command->bindValue(':year', $year);

        $items = [];
        foreach ($command->queryAll() as $row) {
            if (is_array($row)) {
                $name = self::scalarOrNull($row['name'] ?? null);
                $items[] = ['id' => self::scalarOrNull($row['id'] ?? null), 'name' => $name === null ? null : (string) $name];
            }
        }

        return $items;
    }

    /**
     * Os calendários da etapa no ano. Os valores seguem como o banco os devolveu.
     *
     * @return list<array{id: int|string|null, title: string|null}>
     */
    public function calendarsOfStage(int $stageId, int $year): array
    {
        $command = $this->db()->createCommand(
            'SELECT c.id, c.title FROM calendar c '
            . 'JOIN calendar_stages cs ON c.id = cs.calendar_fk '
            . 'WHERE cs.stage_fk = :id AND c.school_year = :year',
        );
        $command->bindValue(':id', $stageId);
        $command->bindValue(':year', $year);

        $items = [];
        foreach ($command->queryAll() as $row) {
            if (is_array($row)) {
                $title = self::scalarOrNull($row['title'] ?? null);
                $items[] = ['id' => self::scalarOrNull($row['id'] ?? null), 'title' => $title === null ? null : (string) $title];
            }
        }

        return $items;
    }

    /**
     * @param array<array-key, mixed> $rows linhas com `id` e `name`
     *
     * @return list<array{id: int, name: string}>
     */
    private static function namedOptions(array $rows): array
    {
        $options = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $name = $row['name'] ?? null;
                $options[] = [
                    'id' => SqlRowMapper::asInt($row['id'] ?? null),
                    'name' => is_scalar($name) ? (string) $name : '',
                ];
            }
        }

        return $options;
    }

    private static function scalarOrNull(mixed $value): int|string|null
    {
        if (is_int($value) || is_string($value)) {
            return $value;
        }
        if (is_float($value)) {
            return (string) $value;
        }

        return null;
    }

    private function db(): CDbConnection
    {
        return $this->connection ?? Yii::app()->getDb();
    }
}
