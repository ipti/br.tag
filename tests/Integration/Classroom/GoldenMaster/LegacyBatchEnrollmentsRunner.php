<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\GoldenMaster;

use CDbConnection;
use CDbCriteria;
use CHttpException;
use Classroom;
use InvalidArgumentException;
use RuntimeException;
use StudentEnrollment;
use Throwable;
use Yii;

use function array_filter;
use function array_key_exists;
use function array_keys;
use function array_map;
use function ctype_digit;
use function implode;
use function in_array;
use function is_array;
use function is_int;
use function is_scalar;
use function ksort;
use function preg_match;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;

use const E_DEPRECATED;
use const E_USER_DEPRECATED;

/**
 * Copia literal e comentada das quatro actions de lote de matricula de
 * `app/modules/classroom/controllers/DefaultController.php` (R4-CLASSROOM-08), ja com o SEC-4:
 * `actionBatchupdate` (L337-357), `actionBatchUpdateTotal` (L359-386), `actionBatchUpdateTransport` (L388-412) e
 * `actionBatchupdatEnrollment` (L414-444), mais os auxiliares `collectBatchEnrollments` (L289-335),
 * `loadModel` (L786-832, so o ramo Classroom) e `loadClassroomOfSession` (L838-850). As tres primeiras telas
 * consultam as matriculas DENTRO da view (`batchupdate.php`, `batchupdatetotal.php` e `batchupdatetransport.php`,
 * linhas 32-39, ordem `s.name`); `viewEnrollments()` reproduz essa consulta sem alterar as views.
 *
 * Adaptacoes, as unicas diferencas em relacao ao controller:
 * 1. `$this->render(...)` some: o runner devolve a lista que a tela mostraria (ids de matricula, como rotulo).
 * 2. A consulta das telas tem `ORDER BY s.name, e.id` (o original so tem `s.name`): o desempate por id torna
 *    deterministico o que o MySQL deixa indefinido para nomes iguais (ou iguais sob a collation, como `Ana` e `ana`).
 * 3. O `CHttpException` nao sobe: o runner registra o `statusCode` (200 quando a action termina sem excecao).
 * 4. Cada cenario roda dentro de um SAVEPOINT desfeito no fim (o IntegrationTestCase ja mantem a transacao aberta e os
 *    cenarios nao enxergam o que o anterior gravou).
 *
 * Nenhuma logica de negocio nova: executa o fluxo atual e serializa o que ele gravou, trocando ids do banco por
 * rotulos e omitindo timestamps.
 */
final class LegacyBatchEnrollmentsRunner
{
    private const string INVALID_REQUEST = 'Requisição inválida.';

    /** Colunas de `student_enrollment` que as actions deste golden master podem alterar. */
    private const array COLUMNS = [
        'admission_type',
        'current_stage_situation',
        'daily_order',
        'edcenso_stage_vs_modality_fk',
        'public_transport',
        'reenrollment',
        'status',
        'transport_responsable_government',
        'vehicle_type_bus',
    ];

    private const string SAVEPOINT = 'gm_batch_enrollments';

    public string $modelClassroom = 'Classroom';

    /**
     * @param array<int, string> $enrollmentLabels id da matricula => rotulo (todas as matriculas do dataset)
     */
    public function __construct(private readonly array $enrollmentLabels)
    {
    }

    /**
     * @param list<array<string, mixed>> $scenarios cada um com `key`, `rule`, `action`, `urlId` e `post`
     * @return array<string, array<string, mixed>>
     */
    public function runAll(array $scenarios): array
    {
        $output = [];
        foreach ($scenarios as $scenario) {
            /** @var string $key */
            $key = $scenario['key'];
            $output[$key] = $this->runScenario($scenario);
        }

        ksort($output);

        return $output;
    }

    /**
     * @param array<string, mixed> $scenario
     * @return array<string, mixed>
     */
    private function runScenario(array $scenario): array
    {
        /** @var string $action */
        $action = $scenario['action'];
        $urlId = (string) $scenario['urlId'];
        /** @var array<int|string, mixed> $post */
        $post = $scenario['post'];

        Yii::app()->db->createCommand('SAVEPOINT ' . self::SAVEPOINT)->execute();

        $before = $this->enrollmentRows();
        $originalPost = $_POST;
        $_POST = $post;

        $status = 200;
        $error = null;
        $screen = null;
        $optionsStage = null;
        $warnings = [];

        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            if (($severity & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0) {
                return true;
            }
            $warnings[] = $message;

            return true;
        });

        try {
            $rendered = $this->dispatch($action, $urlId);
            $screen = $this->labelsOf($rendered['enrollments']);
            $optionsStage = $rendered['optionsStage'];
        } catch (CHttpException $e) {
            $status = $e->statusCode;
            $error = $e->getMessage();
        } catch (Throwable $e) {
            // Nao esperado: deixa o teste falhar com a causa real em vez de gravar um snapshot enganoso.
            throw new RuntimeException(sprintf('Cenario %s: %s', (string) $scenario['key'], $e->getMessage()), 0, $e);
        } finally {
            restore_error_handler();
            $_POST = $originalPost;
        }

        $after = $this->enrollmentRows();
        Yii::app()->db->createCommand('ROLLBACK TO SAVEPOINT ' . self::SAVEPOINT)->execute();
        Yii::app()->db->createCommand('RELEASE SAVEPOINT ' . self::SAVEPOINT)->execute();

        $changed = [];
        foreach ($after as $label => $row) {
            if ($row !== $before[$label]) {
                $changed[] = $label;
            }
        }

        return [
            'rule' => $scenario['rule'],
            'action' => $action,
            'result' => [
                'error' => $error,
                'screen_after' => $screen,
                'stage_options' => $optionsStage,
                'status' => $status,
                'warnings' => $warnings,
            ],
            'before' => $before,
            'after' => $after,
            'changed' => $changed,
        ];
    }

    /**
     * @return array{enrollments: list<StudentEnrollment>, optionsStage: array<int|string, string>|null}
     */
    private function dispatch(string $action, string $id): array
    {
        return match ($action) {
            'batchupdate' => ['enrollments' => $this->batchupdate($id), 'optionsStage' => null],
            'batchupdatetotal' => $this->batchUpdateTotal($id),
            'batchupdatetransport' => ['enrollments' => $this->batchUpdateTransport($id), 'optionsStage' => null],
            'batchupdatenrollment' => ['enrollments' => $this->batchupdatEnrollment($id), 'optionsStage' => null],
            default => throw new InvalidArgumentException('Action desconhecida: ' . $action),
        };
    }

    // ------------------------------------------------------------------
    // Copia das actions (DefaultController.php)
    // ------------------------------------------------------------------

    /**
     * Copia de DefaultController::collectBatchEnrollments (L289-335).
     *
     * @param array<string, list<int|string>|null> $fieldOptions
     * @return array<int, array{enrollment: StudentEnrollment, fields: array<int|string, mixed>}>
     */
    private function collectBatchEnrollments($modelClassroom, array $fieldOptions)
    {
        $classroomId = (int) $modelClassroom->id;
        $posted = array_filter($_POST, static fn ($value) => is_array($value));
        $map = [];
        foreach ($posted as $key => $fields) {
            if (is_int($key) && $key > 0) {
                $map[$key] = $fields;
            }
        }
        if ($map === []) {
            return [];
        }

        $byId = [];
        foreach (StudentEnrollment::model()->findAllByPk(array_keys($map)) as $found) {
            $byId[(int) $found->id] = $found;
        }
        foreach (array_keys($map) as $enrollmentId) {
            if (!isset($byId[$enrollmentId])) {
                throw new CHttpException(404, 'The requested page does not exist.');
            }
        }
        foreach ($byId as $found) {
            if ((int) $found->classroom_fk !== $classroomId) {
                throw new CHttpException(403, 'Acesso negado.');
            }
        }
        foreach ($map as $fields) {
            foreach ($fieldOptions as $name => $options) {
                if ($options === null) {
                    continue;
                }
                $value = $fields[$name] ?? null;
                if (!is_scalar($value) || !in_array((string) $value, array_map('strval', $options), true)) {
                    throw new CHttpException(400, self::INVALID_REQUEST);
                }
            }
        }

        $result = [];
        foreach ($map as $enrollmentId => $fields) {
            $result[$enrollmentId] = ['enrollment' => $byId[$enrollmentId], 'fields' => $fields];
        }

        return $result;
    }

    /** Copia de DefaultController::actionBatchupdate (L337-357). */
    private function batchupdate($id)
    {
        $modelClassroom = $this->loadModel($id, $this->modelClassroom);

        if (!empty($_POST)) {
            $batch = $this->collectBatchEnrollments($modelClassroom, [
                'admission_type' => ['0', '1', '3', '4'],
                'current_stage_situation' => ['0', '1', '2'],
            ]);
            foreach ($batch as $item) {
                $enro = $item['enrollment'];
                $enro->admission_type = $item['fields']['admission_type'];
                $enro->current_stage_situation = $item['fields']['current_stage_situation'];
                $enro->update(['admission_type', 'current_stage_situation']);
            }
        }

        // render('batchupdate'): a lista vem da consulta da view.
        return $this->viewEnrollments($modelClassroom);
    }

    /** Copia de DefaultController::actionBatchUpdateTotal (L359-386). */
    private function batchUpdateTotal($id)
    {
        $modelClassroom = $this->loadModel($id, $this->modelClassroom);

        if (!empty($_POST)) {
            $batch = $this->collectBatchEnrollments($modelClassroom, [
                'edcenso_stage_vs_modality_fk' => [1, 2, 14, 15, 16, 17, 18, 19, 20, 21, 41, 39, 40, 69, 70],
                'status' => array_keys(StudentEnrollment::getListStatus()),
            ]);
            foreach ($batch as $item) {
                $enro = $item['enrollment'];
                $enro->edcenso_stage_vs_modality_fk = $item['fields']['edcenso_stage_vs_modality_fk'];
                $enro->status = $item['fields']['status'];
                $enro->update(['edcenso_stage_vs_modality_fk', 'status']);
            }
        }

        $sql1 = 'SELECT id,name FROM edcenso_stage_vs_modality where id in(1, 2, 14, 15, 16, 17, 18, 19, 20, 21,41,39,40,69,70)';
        $stages = Yii::app()->db->createCommand($sql1)->queryAll();
        $optionsStage = [];
        foreach ($stages as $stage) {
            $optionsStage[$stage['id']] = $stage['name'];
        }

        // render('batchupdatetotal', [..., 'optionsStage' => $optionsStage]): a lista vem da consulta da view.
        return ['enrollments' => $this->viewEnrollments($modelClassroom), 'optionsStage' => $optionsStage];
    }

    /** Copia de DefaultController::actionBatchUpdateTransport (L388-412). */
    private function batchUpdateTransport($id)
    {
        $modelClassroom = $this->loadModel($id, $this->modelClassroom);

        if (!empty($_POST)) {
            $batch = $this->collectBatchEnrollments($modelClassroom, ['public_transport' => null]);
            foreach ($batch as $item) {
                $enro = $item['enrollment'];
                if (!empty($item['fields']['public_transport'])) {
                    $enro->public_transport = '1';
                    $enro->transport_responsable_government = '2';
                    $enro->vehicle_type_bus = '1';
                } else {
                    $enro->public_transport = '0';
                    $enro->transport_responsable_government = '';
                    $enro->vehicle_type_bus = '';
                }
                $enro->update(['public_transport', 'transport_responsable_government', 'vehicle_type_bus']);
            }
        }

        // render('batchupdatetransport'): a lista vem da consulta da view.
        return $this->viewEnrollments($modelClassroom);
    }

    /** Copia de DefaultController::actionBatchupdatEnrollment (L414-444). */
    private function batchupdatEnrollment($id)
    {
        if (!ctype_digit((string) $id)) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }

        $modelClassroom = $this->loadModel($id, $this->modelClassroom);
        if (!empty($_POST)) {
            $batch = $this->collectBatchEnrollments($modelClassroom, ['reenrollment' => null]);
            foreach ($batch as $item) {
                $enro = $item['enrollment'];
                $enro->reenrollment = !empty($item['fields']['reenrollment']) ? '1' : '0';
                $enro->update(['reenrollment']);
            }
        }

        $classroom = (int) $id;
        $criteria = new CDbCriteria();
        $criteria->alias = 'e';
        $criteria->select = '*';
        $criteria->join = 'JOIN student_identification s ON s.id = e.student_fk';
        $criteria->condition = 'classroom_fk = :classroom_fk';
        $criteria->params = [':classroom_fk' => $classroom];
        $criteria->order = 's.name, e.id'; // original: 's.name' (ver a adaptacao 2 da classe)
        $enrollments = StudentEnrollment::model()->findAll($criteria);

        // render('batchupdatenrollment', [..., 'enrollments' => $enrollments])
        return $enrollments;
    }

    /**
     * Consulta que `batchupdate.php`, `batchupdatetotal.php` e `batchupdatetransport.php` fazem dentro da view
     * (linhas 30-39: `if (!$modelClassroom->isNewRecord)`; ordem `s.name`, acrescida de `e.id` so para desempate).
     *
     * @return list<StudentEnrollment>
     */
    private function viewEnrollments($modelClassroom): array
    {
        if ($modelClassroom->isNewRecord) {
            return [];
        }
        $classroom = $modelClassroom->id;
        $criteria = new CDbCriteria();
        $criteria->alias = 'e';
        $criteria->select = '*';
        $criteria->join = 'JOIN student_identification s ON s.id = e.student_fk';
        $criteria->condition = 'classroom_fk = :classroom_fk';
        $criteria->params = [':classroom_fk' => (int) $classroom];
        $criteria->order = 's.name, e.id'; // original: 's.name' (ver a adaptacao 2 da classe)

        return StudentEnrollment::model()->findAll($criteria);
    }

    /** Copia de DefaultController::loadModel (L786-832), so o ramo Classroom. */
    private function loadModel($id, $model)
    {
        if (!is_scalar($id) || !ctype_digit((string) $id)) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }

        $return = null;

        switch ($model) {
            case $this->modelClassroom:
                $return = $this->loadClassroomOfSession($id);
                $complementaryActivitiesArray = [];
                if ($return->complementary_activity_type_1 != null) {
                    $complementaryActivitiesArray[] = $return->complementary_activity_type_1;
                }
                if ($return->complementary_activity_type_2 != null) {
                    $complementaryActivitiesArray[] = $return->complementary_activity_type_2;
                }
                if ($return->complementary_activity_type_3 != null) {
                    $complementaryActivitiesArray[] = $return->complementary_activity_type_3;
                }
                if ($return->complementary_activity_type_4 != null) {
                    $complementaryActivitiesArray[] = $return->complementary_activity_type_4;
                }
                if ($return->complementary_activity_type_5 != null) {
                    $complementaryActivitiesArray[] = $return->complementary_activity_type_5;
                }
                if ($return->complementary_activity_type_6 != null) {
                    $complementaryActivitiesArray[] = $return->complementary_activity_type_6;
                }
                $return->complementary_activity_type_1 = $complementaryActivitiesArray;
                break;
        }

        if ($return === null) {
            throw new CHttpException(404, 'The requested page does not exist.');
        }
        return $return;
    }

    /** Copia de DefaultController::loadClassroomOfSession (L838-850). */
    private function loadClassroomOfSession($id)
    {
        if (!is_scalar($id) || !ctype_digit((string) $id)) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }

        $classroom = Classroom::model()->findByPk((int) $id);
        if ($classroom === null || (string) $classroom->school_inep_fk !== (string) Yii::app()->user->school) {
            throw new CHttpException(404, 'The requested page does not exist.');
        }

        return $classroom;
    }

    // ------------------------------------------------------------------
    // Serializacao (ids trocados por rotulos, sem timestamps)
    // ------------------------------------------------------------------

    /**
     * @param list<StudentEnrollment> $enrollments
     * @return list<string>
     */
    private function labelsOf(array $enrollments): array
    {
        $out = [];
        foreach ($enrollments as $enrollment) {
            $out[] = $this->label((int) $enrollment->id);
        }

        return $out;
    }

    /**
     * Colunas alteradas por todas as matriculas do dataset, por rotulo.
     *
     * @return array<string, array<string, int|null>>
     */
    private function enrollmentRows(): array
    {
        /** @var CDbConnection $db */
        $db = Yii::app()->db;
        $ids = implode(',', array_map('intval', array_keys($this->enrollmentLabels)));
        /** @var list<array<string, mixed>> $rows */
        $rows = $db->createCommand(sprintf(
            'SELECT id, %s FROM student_enrollment WHERE id IN (%s) ORDER BY id',
            implode(', ', self::COLUMNS),
            $ids
        ))->queryAll();

        $out = [];
        foreach ($rows as $row) {
            $values = [];
            foreach (self::COLUMNS as $column) {
                $values[$column] = $row[$column] === null ? null : (int) $row[$column];
            }
            $out[$this->label((int) $row['id'])] = $values;
        }
        ksort($out);

        return $out;
    }

    private function label(int $id): string
    {
        if (!array_key_exists($id, $this->enrollmentLabels)) {
            throw new RuntimeException(sprintf('Sem rotulo para a matricula %d: o dataset precisa registrar o rotulo.', $id));
        }
        if (preg_match('/^m\d+-/', $this->enrollmentLabels[$id]) !== 1) {
            throw new RuntimeException('Rotulo de matricula fora do padrao: ' . $this->enrollmentLabels[$id]);
        }

        return $this->enrollmentLabels[$id];
    }
}
