<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\GoldenMaster;

use CDbException;
use CInlineAction;
use CModel;
use CWebApplication;
use CWebModule;
use Tag\Tests\Support\Builders\EnrollmentGoldenMasterDatasetBuilder;
use Throwable;
use Yii;

use function is_array;
use function json_decode;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function sprintf;
use function str_replace;

use const JSON_THROW_ON_ERROR;

/**
 * Golden master do `EnrollmentController` (R4-STUDENT-06: create, update, delete,
 * checkEnrollmentDelete e updateDependencies).
 *
 * Caracteriza o comportamento ATUAL do controller legado (pos R4-STUDENT-03) sem alterar
 * codigo de producao. Regravar o snapshot exige `GM_UPDATE=1` e aprovacao humana no card.
 */
final class EnrollmentGoldenMasterTest extends StudentGoldenMasterTestCase
{
    private const string SNAPSHOT_RELATIVE_PATH = 'tests/_data/student-golden-master/enrollment/snapshot.json';

    public function testEnrollmentControllerMatchesGoldenMasterSnapshot(): void
    {
        $builder = new EnrollmentGoldenMasterDatasetBuilder($this->db());
        $dataset = $builder->seedEnrollmentDataset();

        $this->mountStudentWebHarness($dataset['schoolInepId'], $dataset['schoolYear'], $dataset['userId']);

        $regular = $dataset['classrooms']['regular'];
        $multi = $dataset['classrooms']['multi'];
        $aluno1 = $dataset['students']['aluno1'];
        $aluno2 = $dataset['students']['aluno2'];
        $aluno3 = $dataset['students']['aluno3'];
        $enr = $dataset['enrollments'];

        $classroomLabels = [
            $regular => '<turma-regular>',
            $multi => '<turma-multi>',
        ];
        // A segunda turma criada por seedBase() tambem pertence a mesma escola/ano
        $extraClassroomId = (int) $this->db()->createCommand(
            'SELECT id FROM classroom WHERE school_inep_fk = :school AND name = :name LIMIT 1'
        )->queryScalar([
            ':school' => $dataset['schoolInepId'],
            ':name' => 'Turma GM Student 1B',
        ]);
        if ($extraClassroomId > 0) {
            $classroomLabels[$extraClassroomId] = '<turma-extra>';
        }

        $studentLabels = [
            $aluno1 => '<aluno-1>',
            $aluno2 => '<aluno-2>',
            $aluno3 => '<aluno-3>',
            $dataset['students']['alunoColisao'] => '<aluno-colisao>',
        ];

        $results = [
            '01_create_valida' => $this->runCreateCase([
                'StudentEnrollment' => [
                    'school_inep_id_fk' => $dataset['schoolInepId'],
                    'student_fk' => (string) $aluno3,
                    'classroom_fk' => (string) $extraClassroomId,
                    'status' => '1',
                ],
            ], $dataset['userId'], $classroomLabels, $studentLabels),

            '02_create_duplicada_mesma_turma' => $this->runCreateCase([
                'StudentEnrollment' => [
                    'school_inep_id_fk' => $dataset['schoolInepId'],
                    'student_fk' => (string) $aluno1,
                    'classroom_fk' => (string) $regular,
                    'status' => '1',
                ],
            ], $dataset['userId'], $classroomLabels, $studentLabels),

            '03_create_sem_aluno' => $this->runCreateCase([
                'StudentEnrollment' => [
                    'school_inep_id_fk' => $dataset['schoolInepId'],
                    'student_fk' => '',
                    'classroom_fk' => (string) $regular,
                    'status' => '1',
                ],
            ], $dataset['userId'], $classroomLabels, $studentLabels),

            '04_create_turma_inexistente' => $this->runCreateCase([
                'StudentEnrollment' => [
                    'school_inep_id_fk' => $dataset['schoolInepId'],
                    'student_fk' => (string) $aluno1,
                    'classroom_fk' => '999999',
                    'status' => '1',
                ],
            ], $dataset['userId'], $classroomLabels, $studentLabels),

            '05_update_troca_de_turma' => $this->runUpdateCase($enr['baseUpdate'], [
                'StudentEnrollment' => [
                    'classroom_fk' => (string) $extraClassroomId,
                    'status' => '1',
                    'enrollment_date' => '10/02/2026',
                ],
            ], $dataset['userId'], $classroomLabels),

            '06_update_troca_status_1_para_2_confere_historico' => $this->runUpdateCase($enr['baseUpdate'], [
                'StudentEnrollment' => [
                    'classroom_fk' => (string) $regular,
                    'status' => '2',
                    'enrollment_date' => '10/02/2026',
                ],
            ], $dataset['userId'], $classroomLabels),

            '07_update_data_invalida' => $this->runUpdateCase($enr['baseUpdate'], [
                'StudentEnrollment' => [
                    'classroom_fk' => (string) $regular,
                    'status' => '1',
                    'enrollment_date' => 'data-invalida',
                ],
            ], $dataset['userId'], $classroomLabels),

            '08_update_sem_post' => $this->runUpdateCase($enr['baseUpdate'], [], $dataset['userId'], $classroomLabels),

            '09_delete_sem_dependencias' => $this->runDeleteCase($enr['cleanDelete'], $dataset['userId']),

            '10_delete_com_tabelas_frequencia' => $this->runDeleteCase($enr['withFrequencyTables'], $dataset['userId']),

            '11_delete_bloqueada_por_fk' => $this->runDeleteCase($enr['withGradeFk'], $dataset['userId']),

            '12_check_delete_sem_dependencias' => $this->runCheckDeleteCase($enr['cleanDelete']),

            '13_check_delete_com_faltas_proprio_aluno' => $this->runCheckDeleteCase($enr['withOwnStudentFault']),

            '14_check_delete_com_notas' => $this->runCheckDeleteCase($enr['withGradeFk']),

            '15_check_delete_com_grade_results' => $this->runCheckDeleteCase($enr['withGradeResults']),

            '16_check_delete_id_confundido_outro_aluno' => $this->runCheckDeleteCase($enr['withCollidingOtherStudentFault']),

            '17_update_dependencies_turmas_da_escola' => $this->runUpdateDependenciesCase($classroomLabels),
        ];

        $this->assertMatchesSnapshot(self::SNAPSHOT_RELATIVE_PATH, $results);
    }

    private function createTestableEnrollmentController(string $actionId): TestableEnrollmentController
    {
        $module = new class ('student', null) extends CWebModule {
        };
        $controller = new TestableEnrollmentController('enrollment', $module);
        $controller->setAction(new CInlineAction($controller, $actionId));

        $app = Yii::app();
        if ($app instanceof CWebApplication) {
            $app->setController($controller);
        }

        return $controller;
    }

    /**
     * @param array<string, mixed> $postPayload
     * @param array<int, string>   $classroomLabels
     * @param array<int, string>   $studentLabels
     *
     * @return array<string, mixed>
     */
    private function runCreateCase(
        array $postPayload,
        int $userId,
        array $classroomLabels,
        array $studentLabels
    ): array {
        $db = $this->db();
        $db->createCommand('SAVEPOINT gm_enrollment_case')->execute();

        try {
            $enrWatermark = (int) $db->createCommand('SELECT COALESCE(MAX(id), 0) FROM student_enrollment')->queryScalar();
            $logWatermark = (int) $db->createCommand('SELECT COALESCE(MAX(id), 0) FROM log')->queryScalar();
            $this->clearRecordedFlashes();
            $_POST = $postPayload;
            $_GET = [];

            $controller = $this->createTestableEnrollmentController('create');
            $caught = $this->captureActionExecution(static function () use ($controller): void {
                $controller->actionCreate();
            });

            /** @var list<array<string, mixed>> $newEnrollments */
            $newEnrollments = $db->createCommand(
                'SELECT id, school_inep_id_fk, student_fk, classroom_fk, status, daily_order, student_inep_id, classroom_inep_id '
                . 'FROM student_enrollment WHERE id > :minId ORDER BY id ASC'
            )->queryAll(true, [':minId' => $enrWatermark]);

            $enrollmentIdMap = [];
            $normalizedEnrollments = [];
            foreach ($newEnrollments as $idx => $row) {
                $sym = sprintf('<new_enrollment_%d>', $idx + 1);
                $enrollmentIdMap[(int) $row['id']] = $sym;
                $stuFk = (int) $row['student_fk'];
                $clsFk = (int) $row['classroom_fk'];
                $normalizedEnrollments[] = [
                    'id' => $sym,
                    'school_inep_id_fk' => (string) $row['school_inep_id_fk'],
                    'student_fk' => $studentLabels[$stuFk] ?? sprintf('<unknown_student_%d>', $stuFk),
                    'classroom_fk' => $classroomLabels[$clsFk] ?? sprintf('<unknown_classroom_%d>', $clsFk),
                    'status' => $row['status'] !== null ? (int) $row['status'] : null,
                    'daily_order' => $row['daily_order'] !== null ? (int) $row['daily_order'] : null,
                    'student_inep_id' => $row['student_inep_id'] !== null ? (string) $row['student_inep_id'] : null,
                    'classroom_inep_id' => $row['classroom_inep_id'] !== null ? (string) $row['classroom_inep_id'] : null,
                ];
            }

            return [
                'outcome' => $caught ?? $this->normalizeOutcome($controller),
                'flashes' => $this->getRecordedFlashes(),
                'new_enrollments' => $normalizedEnrollments,
                'new_logs' => $this->collectNewLogs($logWatermark, $userId, $enrollmentIdMap),
            ];
        } finally {
            $db->createCommand('ROLLBACK TO SAVEPOINT gm_enrollment_case')->execute();
            $db->createCommand('RELEASE SAVEPOINT gm_enrollment_case')->execute();
        }
    }

    /**
     * @param array<string, mixed> $postPayload
     * @param array<int, string>   $classroomLabels
     *
     * @return array<string, mixed>
     */
    private function runUpdateCase(
        int $enrollmentId,
        array $postPayload,
        int $userId,
        array $classroomLabels
    ): array {
        $db = $this->db();
        $db->createCommand('SAVEPOINT gm_enrollment_case')->execute();

        try {
            $logWatermark = (int) $db->createCommand('SELECT COALESCE(MAX(id), 0) FROM log')->queryScalar();
            $historyBefore = (int) $db->createCommand(
                'SELECT COUNT(*) FROM student_enrollment_history WHERE student_enrollment_fk = :id'
            )->queryScalar([':id' => $enrollmentId]);

            $this->clearRecordedFlashes();
            $_POST = $postPayload;
            $_GET = [];

            $controller = $this->createTestableEnrollmentController('update');
            $caught = $this->captureActionExecution(static function () use ($controller, $enrollmentId): void {
                $controller->actionUpdate($enrollmentId);
            });

            /** @var array<string, mixed>|false $row */
            $row = $db->createCommand(
                'SELECT school_inep_id_fk, classroom_fk, status, enrollment_date '
                . 'FROM student_enrollment WHERE id = :id'
            )->queryRow(true, [':id' => $enrollmentId]);

            $historyAfter = (int) $db->createCommand(
                'SELECT COUNT(*) FROM student_enrollment_history WHERE student_enrollment_fk = :id'
            )->queryScalar([':id' => $enrollmentId]);

            $renderedEnrollmentDate = null;
            if ($controller->lastRender !== null && is_array($controller->lastRender['data'])) {
                $renderedModel = $controller->lastRender['data']['model'] ?? null;
                if ($renderedModel instanceof CModel && isset($renderedModel->enrollment_date)) {
                    $renderedEnrollmentDate = (string) $renderedModel->enrollment_date;
                }
            }

            $clsFk = $row !== false ? (int) $row['classroom_fk'] : 0;

            return [
                'outcome' => $caught ?? $this->normalizeOutcome($controller),
                'rendered_enrollment_date' => $renderedEnrollmentDate,
                'flashes' => $this->getRecordedFlashes(),
                'enrollment_after' => $row === false ? null : [
                    'school_inep_id_fk' => (string) $row['school_inep_id_fk'],
                    'classroom_fk' => $classroomLabels[$clsFk] ?? sprintf('<unknown_classroom_%d>', $clsFk),
                    'status' => $row['status'] !== null ? (int) $row['status'] : null,
                    'enrollment_date' => $row['enrollment_date'] !== null ? (string) $row['enrollment_date'] : null,
                ],
                'history_rows_created' => $historyAfter - $historyBefore,
                'new_logs' => $this->collectNewLogs($logWatermark, $userId, [$enrollmentId => '<enrollment>']),
            ];
        } finally {
            $db->createCommand('ROLLBACK TO SAVEPOINT gm_enrollment_case')->execute();
            $db->createCommand('RELEASE SAVEPOINT gm_enrollment_case')->execute();
        }
    }

    /** @return array<string, mixed> */
    private function runDeleteCase(int $enrollmentId, int $userId): array
    {
        $db = $this->db();
        $db->createCommand('SAVEPOINT gm_enrollment_case')->execute();

        try {
            $logWatermark = (int) $db->createCommand('SELECT COALESCE(MAX(id), 0) FROM log')->queryScalar();
            $this->clearRecordedFlashes();
            $_POST = [];
            $_GET = [];

            $controller = $this->createTestableEnrollmentController('delete');
            $caught = $this->captureActionExecution(static function () use ($controller, $enrollmentId): void {
                $controller->actionDelete($enrollmentId);
            });

            $stillExists = (int) $db->createCommand(
                'SELECT COUNT(*) FROM student_enrollment WHERE id = :id'
            )->queryScalar([':id' => $enrollmentId]) > 0;

            $freqDisciplineCount = (int) $db->createCommand(
                'SELECT COUNT(*) FROM frequency_and_mean_by_discipline WHERE enrollment_fk = :id'
            )->queryScalar([':id' => $enrollmentId]);

            $freqExamCount = (int) $db->createCommand(
                'SELECT COUNT(*) FROM frequency_by_exam WHERE enrollment_fk = :id'
            )->queryScalar([':id' => $enrollmentId]);

            return [
                'outcome' => $caught ?? $this->normalizeOutcome($controller),
                'flashes' => $this->getRecordedFlashes(),
                'enrollment_still_exists' => $stillExists,
                'frequency_and_mean_by_discipline_remaining' => $freqDisciplineCount,
                'frequency_by_exam_remaining' => $freqExamCount,
                'new_logs' => $this->collectNewLogs($logWatermark, $userId, [$enrollmentId => '<enrollment>']),
            ];
        } finally {
            $db->createCommand('ROLLBACK TO SAVEPOINT gm_enrollment_case')->execute();
            $db->createCommand('RELEASE SAVEPOINT gm_enrollment_case')->execute();
        }
    }

    /** @return array<string, mixed> */
    private function runCheckDeleteCase(int $enrollmentId): array
    {
        $this->clearRecordedFlashes();
        $_POST = [];
        $_GET = [];

        $controller = $this->createTestableEnrollmentController('checkEnrollmentDelete');
        ob_start();
        try {
            $this->runTerminableAction(static function () use ($controller, $enrollmentId): void {
                $controller->actionCheckEnrollmentDelete($enrollmentId);
            });
            $output = (string) ob_get_clean();
        } catch (Throwable $e) {
            ob_end_clean();

            return [
                'type' => 'exception',
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ];
        }

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($output, true, 512, JSON_THROW_ON_ERROR);

        return [
            'type' => 'json',
            'response' => $decoded,
        ];
    }

    /**
     * @param array<int, string> $classroomLabels
     *
     * @return array<string, mixed>
     */
    private function runUpdateDependenciesCase(array $classroomLabels): array
    {
        $this->clearRecordedFlashes();
        $_POST = [];
        $_GET = [];

        $controller = $this->createTestableEnrollmentController('updateDependencies');
        ob_start();
        try {
            $this->runTerminableAction(static function () use ($controller): void {
                $controller->actionUpdateDependencies();
            });
            $output = (string) ob_get_clean();
        } catch (Throwable $e) {
            ob_end_clean();

            return [
                'type' => 'exception',
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ];
        }

        /** @var array<string, string> $decoded */
        $decoded = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        if (isset($decoded['Classrooms'])) {
            foreach ($classroomLabels as $realId => $label) {
                $decoded['Classrooms'] = str_replace(
                    sprintf('value="%d"', $realId),
                    sprintf('value="%s"', $label),
                    $decoded['Classrooms']
                );
            }
        }

        return [
            'type' => 'json',
            'response' => $decoded,
        ];
    }

    /** @return array<string, mixed>|null */
    private function captureActionExecution(callable $fn): ?array
    {
        try {
            $this->runTerminableAction($fn);

            return null;
        } catch (Throwable $e) {
            $message = $e->getMessage();
            // Normaliza CDbException de integridade referencial para nao vazar IDs auto-incremento na mensagem SQL
            if ($e instanceof CDbException) {
                $message = '<CDbException: foreign key constraint>';
            }

            return [
                'type' => 'exception',
                'exception' => $e::class,
                'message' => $message,
            ];
        }
    }

    /**
     * @param array<int, string> $idMap
     *
     * @return list<array<string, mixed>>
     */
    private function collectNewLogs(int $logWatermark, int $userId, array $idMap): array
    {
        /** @var list<array<string, mixed>> $logs */
        $logs = $this->db()->createCommand(
            'SELECT reference, reference_ids, crud, date, additional_info, school_fk, user_fk '
            . 'FROM log WHERE id > :minId ORDER BY id ASC'
        )->queryAll(true, [':minId' => $logWatermark]);

        $normalized = [];
        foreach ($logs as $row) {
            $refId = (int) $row['reference_ids'];
            $logUser = (int) $row['user_fk'];
            $normalized[] = [
                'reference' => (string) $row['reference'],
                'reference_ids' => $idMap[$refId] ?? (string) $row['reference_ids'],
                'crud' => (string) $row['crud'],
                'date' => $row['date'] !== null ? '<timestamp>' : null,
                'additional_info' => $row['additional_info'] !== null ? (string) $row['additional_info'] : null,
                'school_fk' => (string) $row['school_fk'],
                'user_fk' => $logUser === $userId ? '<user_id>' : $logUser,
            ];
        }

        return $normalized;
    }

    /** @return array<string, mixed> */
    private function normalizeOutcome(TestableEnrollmentController $controller): array
    {
        if ($controller->lastRedirect !== null) {
            return [
                'type' => 'redirect',
                'statusCode' => $controller->lastRedirect['statusCode'],
                'url' => $controller->lastRedirect['url'],
            ];
        }

        if ($controller->lastRender !== null) {
            $modelErrors = [];
            $data = $controller->lastRender['data'];
            if (is_array($data) && isset($data['model']) && $data['model'] instanceof CModel) {
                $errors = $data['model']->getErrors();
                if ($errors !== []) {
                    $modelErrors['model'] = $errors;
                }
            }

            return [
                'type' => 'render',
                'view' => $controller->lastRender['view'],
                'errors' => $modelErrors,
            ];
        }

        return ['type' => 'none'];
    }
}
