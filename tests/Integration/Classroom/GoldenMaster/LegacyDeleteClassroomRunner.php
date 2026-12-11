<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\GoldenMaster;

use CDbConnection;
use CHttpException;
use Classroom;
use CLogger;
use Exception;
use InstructorTeachingData;
use Log;
use RuntimeException;
use StudentAeeRecord;
use StudentEnrollment;
use Throwable;
use Yii;

use function array_key_exists;
use function array_push;
use function array_slice;
use function count;
use function ctype_digit;
use function get_class;
use function is_array;
use function is_scalar;
use function is_string;
use function json_decode;
use function json_encode;
use function ksort;
use function preg_replace;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;

use const E_DEPRECATED;
use const E_USER_DEPRECATED;
use const JSON_THROW_ON_ERROR;

/**
 * Copia literal e comentada da orquestracao de `actionDelete` em
 * `app/modules/classroom/controllers/DefaultController.php` (L743-775 no estado atual, ja com o SEC-3: `postOnly` e o
 * controle de acesso ficam nos filtros do controller, fora da action), mais os auxiliares que ela chama:
 * `loadModel` (L786-832, so os ramos Classroom e InstructorTeachingData) e `loadClassroomOfSession` (L838-850).
 *
 * Duas adaptacoes, as unicas diferencas em relacao ao controller:
 * 1. O `echo json_encode(...)` vira atribuicao a `$output` (a saida e capturada, nao impressa).
 * 2. O `IntegrationTestCase` ja mantem uma transacao aberta na mesma conexao e o MySQL/PDO nao aninha transacoes
 *    (`Yii::app()->db->beginTransaction()` estouraria "There is already an active transaction"). A transacao da action
 *    vira um SAVEPOINT com a mesma interface `commit()`/`rollback()`: `commit()` libera o savepoint (o que a action
 *    gravou fica) e `rollback()` volta ao savepoint (desfaz so o que a action gravou). O resultado observavel no banco
 *    e o mesmo; o snapshot registra `committed` ou `rolled_back`.
 *
 * Nenhuma logica de negocio nova: executa o fluxo atual e serializa o que ele gravou e devolveu, trocando ids do
 * banco por rotulos e omitindo timestamps (`log.date`, `created_at` e `updated_at`).
 */
final class LegacyDeleteClassroomRunner
{
    private const string INVALID_REQUEST = 'Requisição inválida.';

    private const string ERROR_LOG_CATEGORY = 'system.controllers.ClassroomController';

    /**
     * @param array<string, array<int, string>> $labels rotulos por tipo (instructor, user, student)
     * @param callable(bool): void $configureReader liga ou desliga o papel `reader` do usuario da sessao falsa
     */
    public function __construct(
        private readonly string $schoolInepId,
        private readonly array $labels,
        private $configureReader
    ) {
        // Equivale ao `ClassroomModule::init()` (que o harness nao executa): `StudentAeeRecord` mora no modulo aeerecord.
        Yii::import('application.modules.aeerecord.models.*');
    }

    /**
     * @param list<array<string, mixed>> $scenarios cada um com `key`, `rule`, `classroomId`, `requestId` (opcional,
     *        o `$id` da requisicao quando difere do id da turma), `reader` (opcional) e `siblingClassroomId` (opcional)
     * @return array<string, array<string, mixed>>
     */
    public function runAll(array $scenarios): array
    {
        $output = [];
        foreach ($scenarios as $index => $scenario) {
            /** @var string $key */
            $key = $scenario['key'];
            $output[$key] = $this->runScenario($scenario, sprintf('turma-%d', $index + 1));
        }

        ksort($output);

        return $output;
    }

    /**
     * @param array<string, mixed> $scenario
     * @return array<string, mixed>
     */
    private function runScenario(array $scenario, string $classroomLabel): array
    {
        /** @var int $classroomId */
        $classroomId = $scenario['classroomId'];
        $requestId = array_key_exists('requestId', $scenario) ? (string) $scenario['requestId'] : (string) $classroomId;
        $siblingId = array_key_exists('siblingClassroomId', $scenario) ? (int) $scenario['siblingClassroomId'] : null;

        ($this->configureReader)((bool) ($scenario['reader'] ?? false));

        $user = Yii::app()->user;
        $user->recordedFlashes = [];

        $before = $this->tables($classroomId, $classroomLabel);
        $siblingBefore = $siblingId === null ? null : $this->aeeRows($siblingId, 'turma-irma');
        $errorLogsBefore = count($this->errorLogs());

        $output = null;
        $transaction = null;
        $exception = null;
        $warnings = [];

        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            if (($severity & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0) {
                return true;
            }
            $warnings[] = $message;

            return true;
        });

        try {
            $this->delete($requestId, $output, $transaction);
        } catch (Throwable $e) {
            $exception = ['class' => get_class($e), 'message' => $this->maskMessage($e->getMessage())];
            if ($e instanceof CHttpException) {
                $exception['status'] = $e->statusCode;
            }
        } finally {
            restore_error_handler();
        }

        $response = null;
        if (is_string($output)) {
            /** @var array<string, mixed> $decoded */
            $decoded = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
            if (isset($decoded['message']) && is_string($decoded['message'])) {
                $decoded['message'] = $this->maskMessage($decoded['message']);
            }
            ksort($decoded);
            $response = $decoded;
        }

        $loggedErrors = [];
        foreach (array_slice($this->errorLogs(), $errorLogsBefore) as $message) {
            $loggedErrors[] = $this->maskMessage($message);
        }

        $flash = $user->recordedFlashes;
        ksort($flash);

        return [
            'rule' => $scenario['rule'],
            'result' => [
                'exception' => $exception,
                'flash' => $flash,
                'logged_errors' => $loggedErrors,
                'response' => $response,
                'transaction' => $transaction === null ? 'not_started' : $transaction->outcome,
                'warnings' => $warnings,
            ],
            'before' => $before,
            'after' => $this->tables($classroomId, $classroomLabel),
            'sibling_classroom_aee_records' => $siblingId === null ? null : [
                'before' => $siblingBefore,
                'after' => $this->aeeRows($siblingId, 'turma-irma'),
            ],
        ];
    }

    /**
     * Copia literal de DefaultController::actionDelete (L743-775): `echo json_encode(...)` vira `$output = ...` e
     * `beginTransaction()` vira um savepoint com a mesma interface.
     *
     * @param-out string|null $output
     */
    private function delete(string $id, ?string &$output, ?object &$transactionOut): void
    {
        $classroom = $this->loadModel($id, 'Classroom');
        $teachingDatas = $this->loadModel($id, 'InstructorTeachingData');
        $transaction = $this->beginTransaction();
        $transactionOut = $transaction;
        try {
            $enrollments = StudentEnrollment::model()->findAllByAttributes(['classroom_fk' => $classroom->id]);

            if (count($enrollments) > 0) {
                throw new Exception('Não foi possível excluir a turma porque existem alunos matriculados.');
            }

            if (count($teachingDatas) > 0) {
                throw new Exception('Não se pode remover turma com professores vinculados.');
            }

            StudentAeeRecord::model()->deleteAllByAttributes(['classroom_fk' => $classroom->id]);

            if ($classroom->delete()) {
                Log::model()->saveAction('classroom', $id, 'D', $classroom->name);
                $transaction->commit();
                $output = json_encode(['valid' => true, 'message' => 'Turma excluída com sucesso!']);
            } else {
                throw new Exception('Falha ao excluir a turma.');
            }
        } catch (Exception $e) {
            if (isset($transaction)) {
                $transaction->rollback();
            }
            Yii::log("Exception: {$e->getMessage()}", CLogger::LEVEL_ERROR, 'system.controllers.ClassroomController');
            $output = json_encode(['valid' => false, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Substitui `Yii::app()->db->beginTransaction()` (ver a nota da classe): um SAVEPOINT dentro da transacao do teste.
     */
    private function beginTransaction(): object
    {
        $db = Yii::app()->db;
        $db->createCommand('SAVEPOINT gm_delete_classroom')->execute();

        return new class ($db) {
            public string $outcome = 'open';

            public function __construct(private readonly CDbConnection $db)
            {
            }

            public function commit(): void
            {
                $this->db->createCommand('RELEASE SAVEPOINT gm_delete_classroom')->execute();
                $this->outcome = 'committed';
            }

            public function rollback(): void
            {
                $this->db->createCommand('ROLLBACK TO SAVEPOINT gm_delete_classroom')->execute();
                $this->db->createCommand('RELEASE SAVEPOINT gm_delete_classroom')->execute();
                $this->outcome = 'rolled_back';
            }
        };
    }

    /** Copia literal de DefaultController::loadModel (L786-832), so os ramos Classroom e InstructorTeachingData. */
    private function loadModel($id, $model)
    {
        if (!is_scalar($id) || !ctype_digit((string) $id)) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }

        $return = null;

        switch ($model) {
            case 'Classroom':
                $return = $this->loadClassroomOfSession($id);
                $complementaryActivitiesArray = [];
                if ($return->complementary_activity_type_1 != null) {
                    array_push($complementaryActivitiesArray, $return->complementary_activity_type_1);
                }
                if ($return->complementary_activity_type_2 != null) {
                    array_push($complementaryActivitiesArray, $return->complementary_activity_type_2);
                }
                if ($return->complementary_activity_type_3 != null) {
                    array_push($complementaryActivitiesArray, $return->complementary_activity_type_3);
                }
                if ($return->complementary_activity_type_4 != null) {
                    array_push($complementaryActivitiesArray, $return->complementary_activity_type_4);
                }
                if ($return->complementary_activity_type_5 != null) {
                    array_push($complementaryActivitiesArray, $return->complementary_activity_type_5);
                }
                if ($return->complementary_activity_type_6 != null) {
                    array_push($complementaryActivitiesArray, $return->complementary_activity_type_6);
                }
                $return->complementary_activity_type_1 = $complementaryActivitiesArray;
                break;
            case 'InstructorTeachingData':
                $this->loadClassroomOfSession($id);
                $return = InstructorTeachingData::model()->findAllByAttributes(['classroom_id_fk' => (int) $id]);
                break;
        }

        if ($return === null) {
            throw new CHttpException(404, 'The requested page does not exist.');
        }
        return $return;
    }

    /** Copia literal de DefaultController::loadClassroomOfSession (L838-850). */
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
    // Serializacao do que foi gravado (ids trocados por rotulos, sem timestamps)
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function tables(int $classroomId, string $classroomLabel): array
    {
        return [
            'classroom' => $this->classroomRows($classroomId, $classroomLabel),
            'log' => $this->logRows($classroomId, $classroomLabel),
            'related_counts' => [
                'classroom_vs_grade_rules' => $this->count('classroom_vs_grade_rules', 'classroom_fk', $classroomId),
                'instructor_teaching_data' => $this->count('instructor_teaching_data', 'classroom_id_fk', $classroomId),
                'student_enrollment' => $this->count('student_enrollment', 'classroom_fk', $classroomId),
            ],
            'student_aee_record' => $this->aeeRows($classroomId, $classroomLabel),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function classroomRows(int $classroomId, string $classroomLabel): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = Yii::app()->db->createCommand('SELECT name, school_inep_fk, school_year, edcenso_stage_vs_modality_fk FROM classroom WHERE id = :id')
            ->queryAll(true, [':id' => $classroomId]);

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'label' => $classroomLabel,
                'name' => $row['name'],
                'school_inep_fk' => $row['school_inep_fk'],
                'school_year' => $row['school_year'] === null ? null : (int) $row['school_year'],
                'edcenso_stage_vs_modality_fk' => $row['edcenso_stage_vs_modality_fk'],
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function aeeRows(int $classroomId, string $classroomLabel): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = Yii::app()->db->createCommand('SELECT student_fk, instructor_fk, school_fk, learning_needs, characterization FROM student_aee_record WHERE classroom_fk = :c ORDER BY id')
            ->queryAll(true, [':c' => $classroomId]);

        $out = [];
        foreach ($rows as $index => $row) {
            $out[] = [
                'label' => sprintf('aee-%d', $index + 1),
                'classroom' => $classroomLabel,
                'student' => $this->label('student', $row['student_fk']),
                'instructor' => $this->label('instructor', $row['instructor_fk']),
                'school_fk' => $row['school_fk'],
                'learning_needs' => $row['learning_needs'],
                'characterization' => $row['characterization'],
            ];
        }

        return $out;
    }

    /**
     * Linhas do log da turma e da escola de teste; `date` e omitido.
     *
     * @return list<array<string, mixed>>
     */
    private function logRows(int $classroomId, string $classroomLabel): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = Yii::app()->db->createCommand('SELECT reference, crud, additional_info, school_fk, user_fk FROM log WHERE reference_ids = :id AND school_fk = :school ORDER BY id')
            ->queryAll(true, [':id' => (string) $classroomId, ':school' => $this->schoolInepId]);

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'reference' => $row['reference'],
                'reference_ids' => $classroomLabel,
                'crud' => $row['crud'],
                'additional_info' => $row['additional_info'],
                'school_fk' => $row['school_fk'],
                'user_fk' => $this->label('user', $row['user_fk']),
            ];
        }

        return $out;
    }

    private function count(string $table, string $column, int $classroomId): int
    {
        return (int) Yii::app()->db->createCommand(sprintf('SELECT COUNT(*) FROM %s WHERE %s = :c', $table, $column))
            ->queryScalar([':c' => $classroomId]);
    }

    /**
     * Mensagens de erro ja registradas pela action na categoria `system.controllers.ClassroomController`.
     *
     * @return list<string>
     */
    private function errorLogs(): array
    {
        $out = [];
        foreach (Yii::getLogger()->getLogs(CLogger::LEVEL_ERROR, self::ERROR_LOG_CATEGORY) as $entry) {
            if (is_array($entry) && is_string($entry[0] ?? null)) {
                // Com YII_DEBUG e trace ligado o Yii acrescenta linhas "in <arquivo>:<linha>" (caminho do ambiente).
                $out[] = (string) preg_replace('/\R.*$/s', '', $entry[0]);
            }
        }

        return $out;
    }

    /**
     * Tira o que muda de ambiente para ambiente numa mensagem de erro do banco: o nome do schema e o SQL executado
     * (que traz o id gerado da turma).
     */
    private function maskMessage(string $message): string
    {
        $message = (string) preg_replace('/\(`[^`]+`\.`/', '(`<schema>`.`', $message);

        return (string) preg_replace('/\. The SQL statement executed was:.*$/s', '', $message);
    }

    private function label(string $type, mixed $id): ?string
    {
        if ($id === null) {
            return null;
        }
        $intId = (int) $id;
        if (!array_key_exists($type, $this->labels) || !array_key_exists($intId, $this->labels[$type])) {
            throw new RuntimeException(sprintf('Sem rotulo para %s id %d: o dataset precisa registrar o rotulo.', $type, $intId));
        }

        return $this->labels[$type][$intId];
    }
}
