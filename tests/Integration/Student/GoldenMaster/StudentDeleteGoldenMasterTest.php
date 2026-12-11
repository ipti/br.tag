<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Student\GoldenMaster;

use CInlineAction;
use CWebApplication;
use CWebModule;
use StudentController;
use Tag\Tests\Support\Builders\StudentTransferGoldenMasterDatasetBuilder;
use Throwable;
use Yii;

use function class_exists;
use function dirname;
use function json_decode;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;

use const JSON_THROW_ON_ERROR;

if (!class_exists(StudentController::class, false)) {
    require_once dirname(__DIR__, 4) . '/app/modules/student/controllers/StudentController.php';
}

/**
 * Golden master da exclusao de aluno e de matricula pela ficha
 * (`StudentController::actionDelete` e `StudentController::actionGetGradesAndFrequency`, R4-STUDENT-07).
 *
 * Caracteriza o comportamento ATUAL (pos R4-STUDENT-02), incluindo exclusao parcial sem transacao
 * e `getGradesAndFrequency` ignorando `grade_results`.
 */
final class StudentDeleteGoldenMasterTest extends StudentGoldenMasterTestCase
{
    private const string SNAPSHOT_RELATIVE_PATH = 'tests/_data/student-golden-master/transfer-delete/delete.snapshot.json';

    public function testDeleteAndGetGradesAndFrequencyMatchGoldenMasterSnapshot(): void
    {
        $builder = new StudentTransferGoldenMasterDatasetBuilder($this->db());
        $d = $builder->seedTransferDeleteDataset();

        $this->mountStudentWebHarness($d['originSchoolInepId'], $d['schoolYear'], $d['userId']);

        $stu = $d['students'];
        $enr = $d['enrollments'];

        $results = [
            '01_delete_aluno_sem_matricula' => $this->runDeleteStudentCase($stu['semMatricula']),
            '02_delete_aluno_com_matricula_sem_dependencia' => $this->runDeleteStudentCase($stu['comMatriculaLimpa']),
            '03_delete_aluno_com_matricula_bloqueada_estado_parcial' => $this->runDeleteStudentCase($stu['comMatriculaBloqueada']),
            '03b_delete_aluno_com_nota' => $this->runDeleteStudentCase($stu['comNota']),
            '03c_delete_aluno_com_falta' => $this->runDeleteStudentCase($stu['comFalta']),
            '04_get_grades_and_frequency_sem_id' => $this->runGetGradesAndFrequencyCase(null),
            '05_get_grades_and_frequency_sem_faltas_sem_notas_apaga' => $this->runGetGradesAndFrequencyCase($enr['limpa']),
            '06_get_grades_and_frequency_com_falta' => $this->runGetGradesAndFrequencyCase($enr['comFalta']),
            '07_get_grades_and_frequency_com_nota' => $this->runGetGradesAndFrequencyCase($enr['comNota']),
            '08_get_grades_and_frequency_so_grade_results_apaga' => $this->runGetGradesAndFrequencyCase($enr['soGradeResults']),
        ];

        $this->assertMatchesSnapshot(self::SNAPSHOT_RELATIVE_PATH, $results);
    }

    /** @return array<string, mixed> */
    private function runDeleteStudentCase(int $studentId): array
    {
        $db = $this->db();
        $db->createCommand('SAVEPOINT gm_delete_case')->execute();

        try {
            $enrollmentsBefore = (int) $db->createCommand(
                'SELECT COUNT(*) FROM student_enrollment WHERE student_fk = :id'
            )->queryScalar([':id' => $studentId]);

            $this->clearRecordedFlashes();
            $_POST = [];
            $_GET = [];

            // `actionDelete` envolve `$this->redirect(['index'])` em `try { ... } catch (\Throwable)`.
            // Em producao `redirect()` chama `exit(0)` (nao capturado por `catch (\Throwable)`).
            // Aqui usamos uma subclasse sem throw no `redirect()` para reproduzir o desfecho real sem cair no `catch`.
            $module = new class ('student', null) extends CWebModule {
            };
            $controller = new class ('student', $module) extends StudentController {
                /** @var array{url: mixed, statusCode: int}|null */
                public ?array $lastRedirect = null;

                /**
                 * @param mixed $url
                 * @param bool  $terminate
                 * @param int   $statusCode
                 */
                public function redirect($url, $terminate = true, $statusCode = 302): void
                {
                    $this->lastRedirect = [
                        'url' => $url,
                        'statusCode' => (int) $statusCode,
                    ];
                }
            };
            $controller->setAction(new CInlineAction($controller, 'delete'));
            $app = Yii::app();
            if ($app instanceof CWebApplication) {
                $app->setController($controller);
            }

            $caught = null;
            try {
                $this->runTerminableAction(static function () use ($controller, $studentId): void {
                    $controller->actionDelete($studentId);
                });
            } catch (Throwable $e) {
                $caught = [
                    'type' => 'exception',
                    'exception' => $e::class,
                    'message' => $e->getMessage(),
                ];
            }

            $identExists = (int) $db->createCommand(
                'SELECT COUNT(*) FROM student_identification WHERE id = :id'
            )->queryScalar([':id' => $studentId]) > 0;
            $docsExists = (int) $db->createCommand(
                'SELECT COUNT(*) FROM student_documents_and_address WHERE id = :id'
            )->queryScalar([':id' => $studentId]) > 0;
            $restrictionsExists = (int) $db->createCommand(
                'SELECT COUNT(*) FROM student_restrictions WHERE student_fk = :id'
            )->queryScalar([':id' => $studentId]) > 0;
            $enrollmentsAfter = (int) $db->createCommand(
                'SELECT COUNT(*) FROM student_enrollment WHERE student_fk = :id'
            )->queryScalar([':id' => $studentId]);
            $gradesRemaining = (int) $db->createCommand(
                'SELECT COUNT(*) FROM grade g INNER JOIN student_enrollment se ON se.id = g.enrollment_fk WHERE se.student_fk = :id'
            )->queryScalar([':id' => $studentId]);
            $faultsRemaining = (int) $db->createCommand(
                'SELECT COUNT(*) FROM class_faults WHERE student_fk = :id'
            )->queryScalar([':id' => $studentId]);

            $outcome = $caught ?? ($controller->lastRedirect !== null ? [
                'type' => 'redirect',
                'statusCode' => $controller->lastRedirect['statusCode'],
                'url' => $controller->lastRedirect['url'],
            ] : ['type' => 'none']);

            return [
                'outcome' => $outcome,
                'flashes' => $this->getRecordedFlashes(),
                'enrollments_before' => $enrollmentsBefore,
                'enrollments_after' => $enrollmentsAfter,
                'grades_remaining' => $gradesRemaining,
                'faults_remaining' => $faultsRemaining,
                'documents_still_exists' => $docsExists,
                'restrictions_still_exists' => $restrictionsExists,
                'student_still_exists' => $identExists,
            ];
        } finally {
            $db->createCommand('ROLLBACK TO SAVEPOINT gm_delete_case')->execute();
            $db->createCommand('RELEASE SAVEPOINT gm_delete_case')->execute();
        }
    }

    /** @return array<string, mixed> */
    private function runGetGradesAndFrequencyCase(?int $enrollmentId): array
    {
        $db = $this->db();
        $db->createCommand('SAVEPOINT gm_delete_case')->execute();

        try {
            $this->clearRecordedFlashes();
            $_POST = $enrollmentId !== null ? ['enrollmentId' => (string) $enrollmentId] : [];
            $_GET = [];

            $controller = $this->createTestableStudentController('getGradesAndFrequency');
            ob_start();
            try {
                $this->runTerminableAction(static function () use ($controller): void {
                    $controller->actionGetGradesAndFrequency();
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

            $stillExists = $enrollmentId !== null && (int) $db->createCommand(
                'SELECT COUNT(*) FROM student_enrollment WHERE id = :id'
            )->queryScalar([':id' => $enrollmentId]) > 0;

            $historyRemaining = $enrollmentId !== null ? (int) $db->createCommand(
                'SELECT COUNT(*) FROM student_enrollment_history WHERE student_enrollment_fk = :id'
            )->queryScalar([':id' => $enrollmentId]) : 0;

            return [
                'type' => 'json',
                'response' => $decoded,
                'enrollment_still_exists' => $stillExists,
                'history_remaining' => $historyRemaining,
            ];
        } finally {
            $db->createCommand('ROLLBACK TO SAVEPOINT gm_delete_case')->execute();
            $db->createCommand('RELEASE SAVEPOINT gm_delete_case')->execute();
        }
    }
}
