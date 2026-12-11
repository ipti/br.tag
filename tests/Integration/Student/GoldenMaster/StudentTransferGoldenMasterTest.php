<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\GoldenMaster;

use Tag\Tests\Support\Builders\StudentTransferGoldenMasterDatasetBuilder;
use Throwable;

use function date;
use function is_array;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function sprintf;
use function str_repeat;
use function str_replace;

/**
 * Golden master da transferencia de aluno (`StudentController::actionTransfer` e
 * `StudentController::actionGetTransferClassrooms`, R4-STUDENT-07).
 *
 * Caracteriza o comportamento ATUAL (pos R4-STUDENT-02) sem alterar codigo de producao.
 */
final class StudentTransferGoldenMasterTest extends StudentGoldenMasterTestCase
{
    private const string SNAPSHOT_RELATIVE_PATH = 'tests/_data/student-golden-master/transfer-delete/transfer.snapshot.json';

    public function testTransferAndGetTransferClassroomsMatchGoldenMasterSnapshot(): void
    {
        $builder = new StudentTransferGoldenMasterDatasetBuilder($this->db());
        $d = $builder->seedTransferDeleteDataset();

        $this->mountStudentWebHarness($d['originSchoolInepId'], $d['schoolYear'], $d['userId']);

        $cls = $d['classrooms'];
        $stu = $d['students'];
        $enr = $d['enrollments'];

        $classroomLabels = [
            $cls['origin'] => '<turma-origem>',
            $cls['destLivre'] => '<turma-dest-livre>',
            $cls['destUmaVaga'] => '<turma-dest-1-vaga>',
            $cls['destLotada'] => '<turma-dest-lotada>',
            $cls['destOutroAno'] => '<turma-dest-2025>',
        ];

        $results = [
            '01_transfer_destino_livre' => $this->runTransferCase($stu['ativo'], [
                'origin_enrollment_id' => (string) $enr['ativoOrigem'],
                'StudentEnrollment' => [
                    'school_inep_id_fk' => $d['destSchoolInepId'],
                    'classroom_fk' => (string) $cls['destLivre'],
                    'transfer_date' => '15/03/2026',
                    'observation' => 'Transferencia GM',
                ],
            ], $d['userId'], $classroomLabels),

            '02_transfer_destino_com_matricula_existente' => $this->runTransferCase($stu['comDestinoExistente'], [
                'origin_enrollment_id' => (string) $enr['comDestinoOrigem'],
                'StudentEnrollment' => [
                    'school_inep_id_fk' => $d['destSchoolInepId'],
                    'classroom_fk' => (string) $cls['destLivre'],
                    'transfer_date' => '16/03/2026',
                    'observation' => 'Reaproveitamento GM',
                ],
            ], $d['userId'], $classroomLabels),

            '03_transfer_origem_de_outro_aluno' => $this->runTransferCase($stu['ativo'], [
                'origin_enrollment_id' => (string) $enr['outroOrigem'],
                'StudentEnrollment' => [
                    'school_inep_id_fk' => $d['destSchoolInepId'],
                    'classroom_fk' => (string) $cls['destLivre'],
                    'transfer_date' => '15/03/2026',
                    'observation' => '',
                ],
            ], $d['userId'], $classroomLabels),

            '04_transfer_origem_ausente' => $this->runTransferCase($stu['ativo'], [
                'StudentEnrollment' => [
                    'school_inep_id_fk' => $d['destSchoolInepId'],
                    'classroom_fk' => (string) $cls['destLivre'],
                    'transfer_date' => '15/03/2026',
                    'observation' => '',
                ],
            ], $d['userId'], $classroomLabels),

            '05_transfer_data_invalida_estado_parcial' => $this->runTransferCase($stu['ativo'], [
                'origin_enrollment_id' => (string) $enr['ativoOrigem'],
                'StudentEnrollment' => [
                    'school_inep_id_fk' => $d['destSchoolInepId'],
                    'classroom_fk' => (string) $cls['destLivre'],
                    'transfer_date' => 'data-invalida',
                    'observation' => '',
                ],
            ], $d['userId'], $classroomLabels),

            '06_transfer_destino_nao_valida_flash_sucesso' => $this->runTransferCase($stu['ativo'], [
                'origin_enrollment_id' => (string) $enr['ativoOrigem'],
                'StudentEnrollment' => [
                    'school_inep_id_fk' => $d['destSchoolInepId'],
                    'classroom_fk' => (string) $cls['destLivre'],
                    'transfer_date' => '15/03/2026',
                    'observation' => str_repeat('X', 250),
                ],
            ], $d['userId'], $classroomLabels),

            '07_transfer_turma_lotada' => $this->runTransferCase($stu['ativo'], [
                'origin_enrollment_id' => (string) $enr['ativoOrigem'],
                'StudentEnrollment' => [
                    'school_inep_id_fk' => $d['destSchoolInepId'],
                    'classroom_fk' => (string) $cls['destLotada'],
                    'transfer_date' => '15/03/2026',
                    'observation' => 'Turma lotada GM',
                ],
            ], $d['userId'], $classroomLabels),

            '08_transfer_turma_outro_ano' => $this->runTransferCase($stu['ativo'], [
                'origin_enrollment_id' => (string) $enr['ativoOrigem'],
                'StudentEnrollment' => [
                    'school_inep_id_fk' => $d['destSchoolInepId'],
                    'classroom_fk' => (string) $cls['destOutroAno'],
                    'transfer_date' => '15/03/2026',
                    'observation' => 'Turma outro ano GM',
                ],
            ], $d['userId'], $classroomLabels),

            '09_get_transfer_classrooms_vagas' => $this->runGetTransferClassroomsCase($d['destSchoolInepId'], $classroomLabels),

            '10_get_transfer_classrooms_escola_sem_turma' => $this->runGetTransferClassroomsCase($d['emptySchoolInepId'], $classroomLabels),

            '11_get_transfer_classrooms_inep_inexistente' => $this->runGetTransferClassroomsCase('00000000', $classroomLabels),
        ];

        $this->assertMatchesSnapshot(self::SNAPSHOT_RELATIVE_PATH, $results);
    }

    /**
     * @param array<string, mixed> $postPayload
     * @param array<int, string>   $classroomLabels
     *
     * @return array<string, mixed>
     */
    private function runTransferCase(
        int $studentId,
        array $postPayload,
        int $userId,
        array $classroomLabels
    ): array {
        $db = $this->db();
        $db->createCommand('SAVEPOINT gm_transfer_case')->execute();

        try {
            $logWatermark = (int) $db->createCommand('SELECT COALESCE(MAX(id), 0) FROM log')->queryScalar();
            $historyWatermark = (int) $db->createCommand('SELECT COALESCE(MAX(id), 0) FROM student_enrollment_history')->queryScalar();
            $this->clearRecordedFlashes();
            $_POST = $postPayload;
            $_GET = [];

            $controller = $this->createTestableStudentController('transfer');
            $caught = null;
            try {
                $this->runTerminableAction(static function () use ($controller, $studentId): void {
                    $controller->actionTransfer($studentId);
                });
            } catch (Throwable $e) {
                $caught = [
                    'type' => 'exception',
                    'exception' => $e::class,
                    'message' => $e->getMessage(),
                ];
            }

            $today = date('Y-m-d');

            /** @var list<array<string, mixed>> $enrollments */
            $enrollments = $db->createCommand(
                'SELECT id, school_inep_id_fk, classroom_fk, status, create_date, enrollment_date, transfer_date, current_enrollment, daily_order, observation '
                . 'FROM student_enrollment WHERE student_fk = :id ORDER BY id ASC'
            )->queryAll(true, [':id' => $studentId]);

            $enrollmentIdMap = [];
            $normalizedEnrollments = [];
            foreach ($enrollments as $idx => $row) {
                $sym = sprintf('<enrollment_%d>', $idx + 1);
                $enrollmentIdMap[(int) $row['id']] = $sym;
                $clsFk = (int) $row['classroom_fk'];
                $createDate = $row['create_date'] !== null ? (string) $row['create_date'] : null;

                $normalizedEnrollments[] = [
                    'id' => $sym,
                    'school_inep_id_fk' => (string) $row['school_inep_id_fk'],
                    'classroom_fk' => $classroomLabels[$clsFk] ?? sprintf('<unknown_classroom_%d>', $clsFk),
                    'status' => $row['status'] !== null ? (int) $row['status'] : null,
                    'create_date' => ($createDate === $today || $createDate === $today . ' 00:00:00') ? '<create_date>' : $createDate,
                    'enrollment_date' => $row['enrollment_date'] !== null ? (string) $row['enrollment_date'] : null,
                    'transfer_date' => $row['transfer_date'] !== null ? (string) $row['transfer_date'] : null,
                    'current_enrollment' => $row['current_enrollment'] !== null ? (int) $row['current_enrollment'] : null,
                    'daily_order' => $row['daily_order'] !== null ? (int) $row['daily_order'] : null,
                    'observation' => $row['observation'] !== null ? (string) $row['observation'] : null,
                ];
            }

            /** @var list<array<string, mixed>> $histories */
            $histories = $db->createCommand(
                'SELECT student_enrollment_fk, status, enrollment_date, transfer_date '
                . 'FROM student_enrollment_history WHERE id > :minId ORDER BY id ASC'
            )->queryAll(true, [':minId' => $historyWatermark]);

            $normalizedHistories = [];
            foreach ($histories as $row) {
                $enrFk = (int) $row['student_enrollment_fk'];
                $normalizedHistories[] = [
                    'student_enrollment_fk' => $enrollmentIdMap[$enrFk] ?? sprintf('<unknown_enrollment_%d>', $enrFk),
                    'status' => (int) $row['status'],
                    'enrollment_date' => $row['enrollment_date'] !== null ? (string) $row['enrollment_date'] : null,
                    'transfer_date' => $row['transfer_date'] !== null ? (string) $row['transfer_date'] : null,
                ];
            }

            /** @var list<array<string, mixed>> $logs */
            $logs = $db->createCommand(
                'SELECT reference, reference_ids, crud, date, additional_info, school_fk, user_fk '
                . 'FROM log WHERE id > :minId ORDER BY id ASC'
            )->queryAll(true, [':minId' => $logWatermark]);

            $normalizedLogs = [];
            foreach ($logs as $row) {
                $refId = (int) $row['reference_ids'];
                $logUser = (int) $row['user_fk'];
                $normalizedLogs[] = [
                    'reference' => (string) $row['reference'],
                    'reference_ids' => $enrollmentIdMap[$refId] ?? (string) $row['reference_ids'],
                    'crud' => (string) $row['crud'],
                    'date' => $row['date'] !== null ? '<timestamp>' : null,
                    'additional_info' => $row['additional_info'] !== null ? (string) $row['additional_info'] : null,
                    'school_fk' => (string) $row['school_fk'],
                    'user_fk' => $logUser === $userId ? '<user_id>' : $logUser,
                ];
            }

            return [
                'outcome' => $caught ?? $this->normalizeOutcome($controller, $studentId),
                'flashes' => $this->getRecordedFlashes(),
                'enrollments_after' => $normalizedEnrollments,
                'new_histories' => $normalizedHistories,
                'new_logs' => $normalizedLogs,
            ];
        } finally {
            $db->createCommand('ROLLBACK TO SAVEPOINT gm_transfer_case')->execute();
            $db->createCommand('RELEASE SAVEPOINT gm_transfer_case')->execute();
        }
    }

    /**
     * @param array<int, string> $classroomLabels
     *
     * @return array<string, mixed>
     */
    private function runGetTransferClassroomsCase(string $inepId, array $classroomLabels): array
    {
        $this->clearRecordedFlashes();
        $_POST = ['inep_id' => $inepId];
        $_GET = [];

        $controller = $this->createTestableStudentController('getTransferClassrooms');
        ob_start();
        try {
            $this->runTerminableAction(static function () use ($controller): void {
                $controller->actionGetTransferClassrooms();
            });
            $html = (string) ob_get_clean();
        } catch (Throwable $e) {
            ob_end_clean();

            return [
                'type' => 'exception',
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ];
        }

        foreach ($classroomLabels as $realId => $label) {
            $html = str_replace(
                sprintf("value='%d'", $realId),
                sprintf("value='%s'", $label),
                $html
            );
        }

        return [
            'type' => 'html',
            'output' => $html,
        ];
    }

    /** @return array<string, mixed> */
    private function normalizeOutcome(TestableStudentController $controller, int $studentId): array
    {
        if ($controller->lastRedirect !== null) {
            $url = $controller->lastRedirect['url'];
            if (is_array($url) && isset($url['id']) && (int) $url['id'] === $studentId) {
                $url['id'] = '<student>';
            }

            return [
                'type' => 'redirect',
                'statusCode' => $controller->lastRedirect['statusCode'],
                'url' => $url,
            ];
        }

        if ($controller->lastRender !== null) {
            return [
                'type' => 'render',
                'view' => $controller->lastRender['view'],
            ];
        }

        return ['type' => 'none'];
    }
}
