<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Grades\ClassClosure;

use CApplication;
use CInlineAction;
use CPhpAuthManager;
use CWebApplication;
use CWebModule;
use CWebUser;
use DefaultController;
use GradeUnity;
use RuntimeException;
use Tag\Shared\Auth\LoginInfo;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;
use Tag\Tests\Support\Builders\StudentDataBuilder;
use Tag\Tests\Support\IntegrationTestCase;
use Throwable;

use Yii;

use function dirname;
use function json_decode;
use function json_encode;
use function ob_get_clean;
use function ob_start;
use function restore_error_handler;

use function set_error_handler;

use const E_DEPRECATED;
use const E_WARNING;
use const JSON_THROW_ON_ERROR;

/**
 * Teste de caracterização de `DefaultController::actionClassClosure` (R2-GRADES-07, Passo 1).
 *
 * Escrito ANTES da extração do `CloseClassroomService` para garantir equivalência integral:
 * - turma não multietapa fechada (`is_closed = 1`, notas/média/situação/matrícula atualizados,
 *   disciplinas `ed.id >= 100` ignoradas);
 * - turma multietapa permanece aberta (`is_closed = 0`);
 * - `classroomId` vazio/0 fecha no máximo 10 turmas abertas não-AEE da escola e ano da sessão;
 * - regra `C` fecha a turma sem alterar `grade_results.situation`.
 *
 * Nota: `DiaryEntryLock` não existe na branch `docs/plano-modernizacao`, logo o cenário de trava
 * não é aplicável nesta base (registrado no Handoff de R2-GRADES-07).
 */
final class ClassClosureCharacterizationTest extends IntegrationTestCase
{
    private const string SCHOOL_INEP = '99070001';
    private const string OTHER_SCHOOL_INEP = '99070002';
    private const int SCHOOL_YEAR = 2026;
    private const int STAGE_MAJOR = 19;
    private const int STAGE_MINOR = 14;
    private const int STAGE_MULTISTAGE = 22;
    private const int DISCIPLINE_MATEMATICA = 3; // ed.id < 100

    private ?CApplication $previousApp = null;
    private int $studentSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db()->createCommand('SET SESSION big_tables = ON')->execute();
        $this->mountMinimalWebHarness();
        $this->seedSchoolsAndStatuses();
    }

    protected function tearDown(): void
    {
        try {
            $this->restorePreviousApplication();
            $this->db()->createCommand('SET SESSION big_tables = OFF')->execute();
        } finally {
            parent::tearDown();
        }
    }

    public function testClosesNonMultistageClassroomCalculatesGradesAndUpdatesStatus(): void
    {
        $classroomId = $this->insertClassroom(self::SCHOOL_INEP, 'Turma Fechamento 6o Ano', self::STAGE_MAJOR);
        $enrollmentId = $this->insertEnrollment($classroomId, self::STAGE_MAJOR, 1);

        $this->insertCurricularMatrix(self::STAGE_MAJOR, self::DISCIPLINE_MATEMATICA);
        $ruleId = $this->createNumericAverageRule($classroomId, self::STAGE_MAJOR, 2, [$enrollmentId => [8.0, 7.0]]);

        self::assertGreaterThan(0, $ruleId);

        $response = $this->invokeActionClassClosure((string) $classroomId);

        self::assertSame(['success' => true], $response);
        self::assertSame(1, $this->classroomIsClosed($classroomId));

        /** @var array{final_media: string, situation: string}|false $row */
        $row = $this->db()->createCommand(
            'SELECT final_media, situation FROM grade_results WHERE enrollment_fk = :e AND discipline_fk = :d'
        )->queryRow(true, [':e' => $enrollmentId, ':d' => self::DISCIPLINE_MATEMATICA]);

        self::assertIsArray($row);
        self::assertSame(7.5, (float) $row['final_media']);
        self::assertSame('APROVADO', $row['situation']);
        self::assertSame(6, $this->enrollmentStatus($enrollmentId));
    }

    public function testMultistageClassroomRemainsOpenAndDoesNotCalculateGrades(): void
    {
        $classroomId = $this->insertClassroom(self::SCHOOL_INEP, 'Turma Multietapa Aberta', self::STAGE_MULTISTAGE);
        $enrollmentId = $this->insertEnrollment($classroomId, self::STAGE_MINOR, 1);
        $this->insertCurricularMatrix(self::STAGE_MULTISTAGE, self::DISCIPLINE_MATEMATICA);
        $this->createNumericAverageRule($classroomId, self::STAGE_MULTISTAGE, 2, [$enrollmentId => [8.0, 8.0]]);

        $response = $this->invokeActionClassClosure((string) $classroomId);

        self::assertSame(['success' => true], $response);
        self::assertSame(0, $this->classroomIsClosed($classroomId));
        $countResults = (int) $this->db()->createCommand(
            'SELECT COUNT(*) FROM grade_results WHERE enrollment_fk = :e'
        )->queryScalar([':e' => $enrollmentId]);
        self::assertSame(0, $countResults);
    }

    public function testEmptyOrZeroClassroomIdClosesAtMostTenOpenNonAeeClassroomsOfSessionSchoolAndYear(): void
    {
        $createdIds = [];
        for ($i = 1; $i <= 12; $i++) {
            $createdIds[] = $this->insertClassroom(self::SCHOOL_INEP, "Turma Lote {$i}", self::STAGE_MAJOR, aee: 0, isClosed: 0);
        }
        $aeeId = $this->insertClassroom(self::SCHOOL_INEP, 'Turma AEE', self::STAGE_MAJOR, aee: 1, isClosed: 0);
        $otherSchoolId = $this->insertClassroom(self::OTHER_SCHOOL_INEP, 'Turma Outra Escola', self::STAGE_MAJOR, aee: 0, isClosed: 0);

        $response = $this->invokeActionClassClosure('0');

        self::assertSame(['success' => true], $response);

        $closedCount = 0;
        foreach ($createdIds as $id) {
            if ($this->classroomIsClosed($id) === 1) {
                $closedCount++;
            }
        }

        self::assertSame(10, $closedCount, 'Limite de 10 turmas por chamada quando classroomId e vazio/0.');
        self::assertSame(0, $this->classroomIsClosed($aeeId), 'Turmas AEE nao entram no fechamento em lote.');
        self::assertSame(0, $this->classroomIsClosed($otherSchoolId), 'Turmas de outra escola nao entram no fechamento.');
    }

    public function testConceptRuleClosesClassroomWithoutRunningNumericStatusUpdate(): void
    {
        $classroomId = $this->insertClassroom(self::SCHOOL_INEP, 'Turma Conceito Fechamento', self::STAGE_MINOR);
        $enrollmentId = $this->insertEnrollment($classroomId, self::STAGE_MINOR, 1);

        $this->insertCurricularMatrix(self::STAGE_MINOR, self::DISCIPLINE_MATEMATICA);
        $this->createConceptRule($classroomId, self::STAGE_MINOR, $enrollmentId);

        $response = $this->invokeActionClassClosure((string) $classroomId);

        self::assertSame(['success' => true], $response);
        self::assertSame(1, $this->classroomIsClosed($classroomId));

        /** @var array{final_media: string, situation: string}|false $row */
        $row = $this->db()->createCommand(
            'SELECT final_media, situation FROM grade_results WHERE enrollment_fk = :e AND discipline_fk = :d'
        )->queryRow(true, [':e' => $enrollmentId, ':d' => self::DISCIPLINE_MATEMATICA]);

        self::assertIsArray($row);
        // CalculateConceptGradeUsecase grava situation='APROVADO' quando todos os conceitos existem;
        // actionClassClosure nao chama ChageStudentStatusByGradeUsecase em regra 'C', logo
        // student_enrollment.status permanece 1 (nao vira 6 como na regra 'N').
        self::assertSame(0.0, (float) $row['final_media']);
        self::assertSame('APROVADO', $row['situation']);
        self::assertSame(1, $this->enrollmentStatus($enrollmentId));
    }

    /**
     * Invoca `DefaultController::actionClassClosure($classroomId)` capturando o JSON impresso.
     *
     * Uma subclasse mínima sobrescreve apenas `renderJson` para imprimir o JSON sem chamar
     * `header()`/`Yii::app()->end()` no processo CLI do PHPUnit — assim o mesmo teste passa
     * tanto na action legada (`echo CJSON::encode(...)`) quanto na action magra (`renderJson(...)`).
     *
     * @return array<string, mixed>
     */
    private function invokeActionClassClosure(mixed $classroomId): array
    {
        $controller = new class ('default', new CWebModule('grades', null)) extends DefaultController {
            public function renderJson(mixed $data, int $status = 200): void
            {
                echo json_encode($data, JSON_THROW_ON_ERROR);
            }
        };
        $controller->setAction(new CInlineAction($controller, 'classClosure'));
        Yii::app()->setController($controller);

        // Suprime apenas warnings/deprecations legados pré-existentes dentro de usecases legados
        // (ex.: ChangeEnrollmentStatusUsecase::$gradeResult L39 na action antiga).
        set_error_handler(static function (int $severity): bool {
            return ($severity & (E_WARNING | E_DEPRECATED)) !== 0;
        });

        ob_start();
        try {
            $controller->actionClassClosure($classroomId);
            $raw = (string) ob_get_clean();
        } catch (Throwable $e) {
            ob_end_clean();
            restore_error_handler();
            throw $e;
        }
        restore_error_handler();

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        return $decoded;
    }

    private function mountMinimalWebHarness(): void
    {
        $rootDir = dirname(__DIR__, 4);
        $this->previousApp = Yii::app();
        $connection = $this->db();

        Yii::setApplication(null);

        $app = new class ([
            'basePath' => $rootDir . '/app',
            'import' => [
                'application.models.*',
                'application.components.*',
                'application.components.utils.*',
                'application.modules.grades.controllers.*',
                'application.modules.grades.exceptions.*',
                'application.modules.grades.usecases.*',
                'application.modules.grades.usecases.Grade.*',
            ],
            'components' => [
                'container' => [
                    'class' => ContainerComponent::class,
                ],
                'authManager' => [
                    'class' => CPhpAuthManager::class,
                ],
            ],
        ]) extends CWebApplication {
            public function end($status = 0, $exit = true): void
            {
                // Nao encerra o processo do PHPUnit.
            }
        };

        $app->setComponent('db', $connection);

        $webUser = new class (self::SCHOOL_INEP, self::SCHOOL_YEAR) extends CWebUser {
            public string $school;
            public int $year;
            public LoginInfo $loginInfos;

            public function __construct(string $school, int $year)
            {
                $this->school = $school;
                $this->year = $year;
                $this->loginInfos = new LoginInfo(1, 'qa_closure', 'QA Closure');
            }

            public function init(): void
            {
            }

            public function getIsGuest(): bool
            {
                return false;
            }

            public function getState($key, $defaultValue = null): mixed
            {
                return match ($key) {
                    'loginInfos' => $this->loginInfos,
                    'school' => $this->school,
                    'year' => $this->year,
                    default => $defaultValue,
                };
            }
        };
        $app->setComponent('user', $webUser);
    }

    private function restorePreviousApplication(): void
    {
        if ($this->previousApp !== null) {
            Yii::setApplication(null);
            Yii::setApplication($this->previousApp);
            $this->previousApp = null;
        }
    }

    private function seedSchoolsAndStatuses(): void
    {
        $exists = (int) $this->db()->createCommand('SELECT COUNT(*) FROM classroom_status WHERE id = 2')->queryScalar();
        if ($exists === 0) {
            $this->db()->createCommand()->insert('classroom_status', [
                'id' => 2,
                'name' => 'ATIVA',
            ]);
        }

        /** @var array{id: string|int, edcenso_city_fk: string|int}|false $district */
        $district = $this->db()->createCommand('SELECT id, edcenso_city_fk FROM edcenso_district LIMIT 1')->queryRow();
        if ($district === false) {
            throw new RuntimeException('Tabela edcenso_district vazia no banco de teste.');
        }

        $ufId = (int) $this->db()->createCommand('SELECT edcenso_uf_fk FROM edcenso_city WHERE id = :id')
            ->queryScalar([':id' => (int) $district['edcenso_city_fk']]);

        foreach ([self::SCHOOL_INEP => 'Escola Closure Principal', self::OTHER_SCHOOL_INEP => 'Escola Closure Outra'] as $inep => $name) {
            $this->db()->createCommand()->insert('school_identification', [
                'inep_id' => $inep,
                'name' => $name,
                'cep' => '49000000',
                'address' => 'Rua Closure, 10',
                'edcenso_uf_fk' => $ufId,
                'edcenso_city_fk' => (int) $district['edcenso_city_fk'],
                'edcenso_district_fk' => (int) $district['id'],
                'administrative_dependence' => 3,
                'location' => 1,
            ]);
        }
    }

    private function insertClassroom(
        string $schoolInep,
        string $name,
        int $stageId,
        int $aee = 0,
        int $isClosed = 0,
    ): int {
        $this->db()->createCommand()->insert('classroom', [
            'school_inep_fk' => $schoolInep,
            'name' => $name,
            'initial_hour' => '07',
            'initial_minute' => '30',
            'final_hour' => '11',
            'final_minute' => '30',
            'week_days_sunday' => 0,
            'week_days_monday' => 1,
            'week_days_tuesday' => 1,
            'week_days_wednesday' => 1,
            'week_days_thursday' => 1,
            'week_days_friday' => 1,
            'week_days_saturday' => 0,
            'assistance_type' => 0,
            'edcenso_stage_vs_modality_fk' => (string) $stageId,
            'school_year' => self::SCHOOL_YEAR,
            'pedagogical_mediation_type' => 1,
            'modality' => 1,
            'aee' => $aee,
            'is_closed' => $isClosed,
        ]);

        return (int) $this->db()->getLastInsertID();
    }

    private function insertEnrollment(int $classroomId, int $stageId, int $status): int
    {
        $this->studentSeq++;
        $studentData = StudentDataBuilder::aStudent(20260700 + $this->studentSeq)
            ->withName("Aluno Closure {$this->studentSeq}")
            ->build();

        $nationId = (int) ($this->db()->createCommand('SELECT id FROM edcenso_nation WHERE id = 76')->queryScalar()
            ?: $this->db()->createCommand('SELECT id FROM edcenso_nation LIMIT 1')->queryScalar());

        $this->db()->createCommand()->insert('student_identification', [
            'school_inep_id_fk' => self::SCHOOL_INEP,
            'name' => (string) $studentData['name'],
            'birthday' => (string) $studentData['birthday'],
            'sex' => 1,
            'color_race' => 0,
            'filiation' => 1,
            'filiation_1' => (string) $studentData['filiation_1'],
            'nationality' => 1,
            'edcenso_nation_fk' => $nationId,
            'deficiency' => 0,
            'send_year' => self::SCHOOL_YEAR,
        ]);
        $studentId = (int) $this->db()->getLastInsertID();

        $this->db()->createCommand()->insert('student_enrollment', [
            'school_inep_id_fk' => self::SCHOOL_INEP,
            'student_fk' => $studentId,
            'classroom_fk' => $classroomId,
            'edcenso_stage_vs_modality_fk' => $stageId,
            'status' => $status,
            'daily_order' => $this->studentSeq,
        ]);

        return (int) $this->db()->getLastInsertID();
    }

    private function insertCurricularMatrix(int $stageId, int $disciplineId): void
    {
        $this->db()->createCommand()->insert('curricular_matrix', [
            'stage_fk' => $stageId,
            'discipline_fk' => $disciplineId,
            'workload' => 80,
            'credits' => 1,
            'school_year' => self::SCHOOL_YEAR,
        ]);
    }

    /**
     * @param array<int, list<float>> $gradesByEnrollment
     */
    private function createNumericAverageRule(
        int $classroomId,
        int $stageId,
        int $unitiesCount,
        array $gradesByEnrollment,
    ): int {
        $mediaCalcId = $this->calcIdByName('Média');

        $this->db()->createCommand()->insert('grade_rules', [
            'name' => 'Regra Numerica Closure',
            'approvation_media' => 6.0,
            'final_recover_media' => 5.0,
            'grade_calculation_fk' => $mediaCalcId,
            'has_final_recovery' => 0,
            'has_partial_recovery' => 0,
            'rule_type' => 'N',
            'school_year' => self::SCHOOL_YEAR,
        ]);
        $ruleId = (int) $this->db()->getLastInsertID();

        $this->db()->createCommand()->insert('grade_rules_vs_edcenso_stage_vs_modality', [
            'grade_rules_fk' => $ruleId,
            'edcenso_stage_vs_modality_fk' => $stageId,
        ]);
        $this->db()->createCommand()->insert('classroom_vs_grade_rules', [
            'classroom_fk' => $classroomId,
            'grade_rules_fk' => $ruleId,
        ]);

        for ($u = 1; $u <= $unitiesCount; $u++) {
            $this->db()->createCommand()->insert('grade_unity', [
                'name' => "Unidade {$u}",
                'type' => GradeUnity::TYPE_UNITY,
                'grade_calculation_fk' => $mediaCalcId,
                'grade_rules_fk' => $ruleId,
            ]);
            $unityId = (int) $this->db()->getLastInsertID();

            $this->db()->createCommand()->insert('grade_unity_modality', [
                'name' => "Prova {$u}",
                'type' => 'C',
                'grade_unity_fk' => $unityId,
            ]);
            $modalityId = (int) $this->db()->getLastInsertID();

            foreach ($gradesByEnrollment as $enrollmentId => $grades) {
                $this->db()->createCommand()->insert('grade', [
                    'enrollment_fk' => $enrollmentId,
                    'discipline_fk' => self::DISCIPLINE_MATEMATICA,
                    'grade_unity_modality_fk' => $modalityId,
                    'grade' => $grades[$u - 1],
                ]);
            }
        }

        return $ruleId;
    }

    private function createConceptRule(int $classroomId, int $stageId, int $enrollmentId): void
    {
        $mediaCalcId = $this->calcIdByName('Média');

        $this->db()->createCommand()->insert('grade_concept', [
            'name' => 'Otimo Closure',
            'acronym' => 'O',
            'value' => 10.0,
        ]);
        $conceptId = (int) $this->db()->getLastInsertID();

        $this->db()->createCommand()->insert('grade_rules', [
            'name' => 'Regra Conceito Closure',
            'approvation_media' => 6.0,
            'final_recover_media' => 5.0,
            'grade_calculation_fk' => $mediaCalcId,
            'has_final_recovery' => 0,
            'has_partial_recovery' => 0,
            'rule_type' => 'C',
            'school_year' => self::SCHOOL_YEAR,
        ]);
        $ruleId = (int) $this->db()->getLastInsertID();

        $this->db()->createCommand()->insert('grade_rules_vs_edcenso_stage_vs_modality', [
            'grade_rules_fk' => $ruleId,
            'edcenso_stage_vs_modality_fk' => $stageId,
        ]);
        $this->db()->createCommand()->insert('classroom_vs_grade_rules', [
            'classroom_fk' => $classroomId,
            'grade_rules_fk' => $ruleId,
        ]);

        for ($u = 1; $u <= 2; $u++) {
            $this->db()->createCommand()->insert('grade_unity', [
                'name' => "Unidade C{$u}",
                'type' => GradeUnity::TYPE_UNITY_BY_CONCEPT,
                'grade_calculation_fk' => $mediaCalcId,
                'grade_rules_fk' => $ruleId,
            ]);
            $unityId = (int) $this->db()->getLastInsertID();

            $this->db()->createCommand()->insert('grade_unity_modality', [
                'name' => "Avaliacao C{$u}",
                'type' => 'C',
                'grade_unity_fk' => $unityId,
            ]);
            $modalityId = (int) $this->db()->getLastInsertID();

            $this->db()->createCommand()->insert('grade', [
                'enrollment_fk' => $enrollmentId,
                'discipline_fk' => self::DISCIPLINE_MATEMATICA,
                'grade_unity_modality_fk' => $modalityId,
                'grade_concept_fk' => $conceptId,
            ]);
        }
    }

    private function classroomIsClosed(int $classroomId): int
    {
        return (int) $this->db()->createCommand('SELECT is_closed FROM classroom WHERE id = :id')
            ->queryScalar([':id' => $classroomId]);
    }

    private function enrollmentStatus(int $enrollmentId): int
    {
        return (int) $this->db()->createCommand('SELECT status FROM student_enrollment WHERE id = :id')
            ->queryScalar([':id' => $enrollmentId]);
    }

    private function calcIdByName(string $name): int
    {
        $id = $this->db()->createCommand('SELECT id FROM grade_calculation WHERE name = :name LIMIT 1')
            ->queryScalar([':name' => $name]);
        if ($id === false || $id === null) {
            throw new RuntimeException("Formula {$name} ausente em grade_calculation.");
        }

        return (int) $id;
    }
}
