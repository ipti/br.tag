<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Grades\Infrastructure;

use CApplicationComponent;
use GradeUnity;
use RuntimeException;
use Tag\Grades\Application\RecalculateFinalMediaInput;
use Tag\Grades\Application\RecalculateFinalMediaService;
use Tag\Grades\Application\SaveGradesReleaseInput;
use Tag\Grades\Application\SaveGradesReleaseService;
use Tag\Grades\Domain\EnrollmentGradeContext;
use Tag\Grades\Domain\EnrollmentStatusInfo;
use Tag\Grades\Domain\GradeResultData;
use Tag\Grades\Domain\ReleaseGradeEntry;
use Tag\Grades\Domain\ReleaseStudentGrades;
use Tag\Grades\Domain\Situation;
use Tag\Grades\Infrastructure\Yii\GradeResultRepository;
use Tag\Grades\Infrastructure\Yii\GradeRulesRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Shared\Infrastructure\Yii\YiiTransactionManager;
use Tag\Tests\Support\Builders\StudentDataBuilder;
use Tag\Tests\Support\IntegrationTestCase;
use Yii;

/**
 * Testes de integração de `GradeResultRepository` e da orquestração completa de
 * `RecalculateFinalMediaService` e `SaveGradesReleaseService` contra o MySQL de teste (`IntegrationTestCase`).
 */
final class GradeResultRepositoryTest extends IntegrationTestCase
{
    private const string SCHOOL_INEP = '99050002';
    private const int SCHOOL_YEAR = 2026;
    private const int STAGE_MAJOR = 19;
    private const int STAGE_OTHER = 20;
    private const int DISCIPLINE_MATEMATICA = 3;
    private const int DISCIPLINE_PORTUGUES = 6;

    private GradeResultRepository $repository;
    private int $studentSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // TagModel::beforeSave() consulta Yii::app()->user->isGuest.
        Yii::app()->setComponent('user', new class () extends CApplicationComponent {
            public bool $isGuest = true;
        });

        $this->repository = new GradeResultRepository();
        $this->seedSchool();
    }

    protected function tearDown(): void
    {
        try {
            Yii::app()->setComponent('user', null);
        } finally {
            parent::tearDown();
        }
    }

    public function testFindActiveEnrollmentsFiltersByStatusAndOptionalStage(): void
    {
        $classroomId = $this->insertClassroom('Turma Matriculas Repo', self::STAGE_MAJOR);
        $activeMajor = $this->insertEnrollment($classroomId, self::STAGE_MAJOR, 1);
        $activeOther = $this->insertEnrollment($classroomId, self::STAGE_OTHER, 1);
        $this->insertEnrollment($classroomId, self::STAGE_MAJOR, 3); // CANCELADO (fora de active)

        $allActive = $this->repository->findActiveEnrollmentsForCalculation(
            $classroomId,
            null,
            self::DISCIPLINE_MATEMATICA,
            isMinorEducation: false,
        );
        self::assertCount(2, $allActive);
        self::assertInstanceOf(EnrollmentGradeContext::class, $allActive[0]);
        self::assertSame([$activeMajor, $activeOther], [$allActive[0]->enrollmentId, $allActive[1]->enrollmentId]);

        $filtered = $this->repository->findActiveEnrollmentsForCalculation(
            $classroomId,
            self::STAGE_MAJOR,
            self::DISCIPLINE_MATEMATICA,
            isMinorEducation: true,
        );
        self::assertCount(1, $filtered);
        self::assertSame($activeMajor, $filtered[0]->enrollmentId);
        self::assertSame('MATRICULADO', $filtered[0]->currentStatus);
    }

    public function testFindOrCreateReadsRfGradeAndPersistsMediaRecoveryAndSituation(): void
    {
        $classroomId = $this->insertClassroom('Turma GradeResult Repo', self::STAGE_MAJOR);
        $enrollmentId = $this->insertEnrollment($classroomId, self::STAGE_MAJOR, 1);
        $mediaCalcId = $this->calcIdByName('Média');

        // 1. Cria registro quando ausente.
        $created = $this->repository->findOrCreateForEnrollmentDiscipline($enrollmentId, self::DISCIPLINE_MATEMATICA);
        self::assertInstanceOf(GradeResultData::class, $created);
        self::assertGreaterThan(0, $created->id);
        self::assertSame($enrollmentId, $created->enrollmentId);
        self::assertSame(self::DISCIPLINE_MATEMATICA, $created->disciplineId);
        self::assertNull($created->finalMedia);

        // 2. Insere unidade RF + nota RF e atualiza notas em grade_results.
        $this->db()->createCommand()->update('grade_results', [
            'grade_1' => 4.0,
            'grade_2' => 5.0,
            'rec_partial_1' => 6.0,
        ], 'id = :id', [':id' => $created->id]);

        $this->db()->createCommand()->insert('grade_rules', [
            'name' => 'Regra RF Result Repo',
            'approvation_media' => 6.0,
            'final_recover_media' => 5.0,
            'grade_calculation_fk' => $mediaCalcId,
            'has_final_recovery' => 1,
            'has_partial_recovery' => 0,
            'rule_type' => 'N',
            'school_year' => self::SCHOOL_YEAR,
        ]);
        $ruleId = (int) $this->db()->getLastInsertID();

        $this->db()->createCommand()->insert('grade_unity', [
            'name' => 'RF',
            'type' => GradeUnity::TYPE_FINAL_RECOVERY,
            'grade_calculation_fk' => $mediaCalcId,
            'grade_rules_fk' => $ruleId,
        ]);
        $rfUnityId = (int) $this->db()->getLastInsertID();

        $this->db()->createCommand()->insert('grade_unity_modality', [
            'name' => 'Prova RF',
            'type' => 'C',
            'grade_unity_fk' => $rfUnityId,
        ]);
        $rfModalityId = (int) $this->db()->getLastInsertID();

        $this->db()->createCommand()->insert('grade', [
            'enrollment_fk' => $enrollmentId,
            'discipline_fk' => self::DISCIPLINE_MATEMATICA,
            'grade_unity_modality_fk' => $rfModalityId,
            'grade' => 7.5,
        ]);

        // 3. Releitura devolve o mesmo registro + nota RF.
        $reloaded = $this->repository->findOrCreateForEnrollmentDiscipline($enrollmentId, self::DISCIPLINE_MATEMATICA, $rfUnityId);
        self::assertSame($created->id, $reloaded->id);
        self::assertEquals(4.0, $reloaded->unitGrades[0]);
        self::assertEquals(5.0, $reloaded->unitGrades[1]);
        self::assertEquals(6.0, $reloaded->partialRecoveryGrades[1]);
        self::assertEquals(7.5, $reloaded->finalRecoveryGrade);

        // 4. Persiste final_media, rec_final e situation.
        $this->repository->saveFinalMedia($created->id, 4.5);
        $this->repository->saveFinalRecoveryMedia($created->id, 6.0);
        self::assertTrue($this->repository->saveSituation($created->id, Situation::Approved->value));

        /** @var array{final_media: string, rec_final: string, situation: string} $row */
        $row = $this->db()->createCommand('SELECT final_media, rec_final, situation FROM grade_results WHERE id = :id')
            ->queryRow(true, [':id' => $created->id]);
        self::assertSame(4.5, (float) $row['final_media']);
        self::assertSame(6.0, (float) $row['rec_final']);
        self::assertSame(Situation::Approved->value, $row['situation']);
    }

    public function testSyncEnrollmentStatusUpdatesApprovedAndDisapprovedAndSkipsTransferred(): void
    {
        $classroomId = $this->insertClassroom('Turma Sync Status', self::STAGE_MAJOR);
        $approvedEnrollment = $this->insertEnrollment($classroomId, self::STAGE_MAJOR, 1);
        $disapprovedEnrollment = $this->insertEnrollment($classroomId, self::STAGE_MAJOR, 1);
        $transferredEnrollment = $this->insertEnrollment($classroomId, self::STAGE_MAJOR, 2);

        $r1 = $this->repository->findOrCreateForEnrollmentDiscipline($approvedEnrollment, self::DISCIPLINE_MATEMATICA);
        $this->repository->saveSituation($r1->id, Situation::Approved->value);
        $this->repository->syncEnrollmentStatus($approvedEnrollment);

        $r2a = $this->repository->findOrCreateForEnrollmentDiscipline($disapprovedEnrollment, self::DISCIPLINE_MATEMATICA);
        $r2b = $this->repository->findOrCreateForEnrollmentDiscipline($disapprovedEnrollment, self::DISCIPLINE_PORTUGUES);
        $this->repository->saveSituation($r2a->id, Situation::Approved->value);
        $this->repository->saveSituation($r2b->id, Situation::Disapproved->value);
        $this->repository->syncEnrollmentStatus($disapprovedEnrollment);

        $r3 = $this->repository->findOrCreateForEnrollmentDiscipline($transferredEnrollment, self::DISCIPLINE_MATEMATICA);
        $this->repository->saveSituation($r3->id, Situation::Disapproved->value);
        $this->repository->syncEnrollmentStatus($transferredEnrollment);

        self::assertSame(6, $this->enrollmentStatus($approvedEnrollment));
        self::assertSame(8, $this->enrollmentStatus($disapprovedEnrollment));
        self::assertSame(2, $this->enrollmentStatus($transferredEnrollment));
    }

    public function testRecalculateFinalMediaServiceEndToEndUpdatesDatabase(): void
    {
        $classroomId = $this->insertClassroom('Turma Service E2E', self::STAGE_MAJOR);
        $enrollmentId = $this->insertEnrollment($classroomId, self::STAGE_MAJOR, 1);
        $mediaCalcId = $this->calcIdByName('Média');

        $this->db()->createCommand()->insert('grade_rules', [
            'name' => 'Regra Media Service E2E',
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
            'edcenso_stage_vs_modality_fk' => self::STAGE_MAJOR,
        ]);
        $this->db()->createCommand()->insert('classroom_vs_grade_rules', [
            'classroom_fk' => $classroomId,
            'grade_rules_fk' => $ruleId,
        ]);

        foreach (['U1', 'U2'] as $name) {
            $this->db()->createCommand()->insert('grade_unity', [
                'name' => $name,
                'type' => GradeUnity::TYPE_UNITY,
                'grade_calculation_fk' => $mediaCalcId,
                'grade_rules_fk' => $ruleId,
            ]);
        }

        $this->db()->createCommand()->insert('grade_results', [
            'enrollment_fk' => $enrollmentId,
            'discipline_fk' => self::DISCIPLINE_MATEMATICA,
            'grade_1' => 8.0,
            'grade_2' => 7.0,
        ]);
        $gradeResultId = (int) $this->db()->getLastInsertID();

        $service = new RecalculateFinalMediaService(
            new GradeRulesRepository(),
            $this->repository,
            new YiiTransactionManager($this->db()),
        );
        $result = $service->handle(
            RecalculateFinalMediaInput::fromArray([
                'classroom' => (string) $classroomId,
                'stage' => '',
                'discipline' => (string) self::DISCIPLINE_MATEMATICA,
                'isClassroomStage' => '0',
            ]),
            new UserContext(1, false, self::SCHOOL_INEP, self::SCHOOL_YEAR, ['admin'], []),
        );

        self::assertTrue($result->valid);
        self::assertSame(1, $result->processedEnrollments);
        self::assertSame(self::STAGE_MAJOR, $result->stageId);

        /** @var array{final_media: string, situation: string} $row */
        $row = $this->db()->createCommand('SELECT final_media, situation FROM grade_results WHERE id = :id')
            ->queryRow(true, [':id' => $gradeResultId]);
        self::assertSame(7.5, (float) $row['final_media']);
        self::assertSame(Situation::Approved->value, $row['situation']);
        self::assertSame(6, $this->enrollmentStatus($enrollmentId));
    }

    public function testSaveReleaseGradesValidatesPersistsAndClearsFinalMedia(): void
    {
        $classroomId = $this->insertClassroom('Turma SaveRelease Repo', self::STAGE_MAJOR);
        $enrollmentId = $this->insertEnrollment($classroomId, self::STAGE_MAJOR, 1);
        $canceledEnrollment = $this->insertEnrollment($classroomId, self::STAGE_MAJOR, 3);

        // 1. Numerico valido
        $saved = $this->repository->saveReleaseGrades(
            $enrollmentId,
            self::DISCIPLINE_MATEMATICA,
            'N',
            new ReleaseStudentGrades(
                enrollmentId: $enrollmentId,
                grades: [
                    new ReleaseGradeEntry('8.5', '2', '20'),
                    new ReleaseGradeEntry('7.5', '1', '20'),
                ],
                recFinal: '',
                finalConcept: '',
            ),
        );
        self::assertInstanceOf(GradeResultData::class, $saved);
        self::assertSame(8.5, (float) $saved->unitGrades[0]);
        self::assertSame(7.5, (float) $saved->unitGrades[1]);

        // 2. clearFinalMediaAndSaveSituation grava final_media = NULL e situation
        $this->repository->saveFinalMedia($saved->id, 8.0);
        $this->repository->clearFinalMediaAndSaveSituation($saved->id, RecalculateFinalMediaService::STATUS_ACTIVE);
        /** @var array{final_media: ?string, situation: string} $clearedRow */
        $clearedRow = $this->db()->createCommand('SELECT final_media, situation FROM grade_results WHERE id = :id')
            ->queryRow(true, [':id' => $saved->id]);
        self::assertNull($clearedRow['final_media']);
        self::assertSame(RecalculateFinalMediaService::STATUS_ACTIVE, $clearedRow['situation']);

        // 3. Conceito valido
        $this->repository->saveReleaseGrades(
            $enrollmentId,
            self::DISCIPLINE_PORTUGUES,
            'C',
            new ReleaseStudentGrades(
                enrollmentId: $enrollmentId,
                grades: [new ReleaseGradeEntry('O', '0', '10')],
                recFinal: '',
                finalConcept: '1',
            ),
        );
        $conceptVal = $this->db()->createCommand(
            'SELECT grade_concept_1 FROM grade_results WHERE enrollment_fk = :e AND discipline_fk = :d'
        )->queryScalar([':e' => $enrollmentId, ':d' => self::DISCIPLINE_PORTUGUES]);
        self::assertSame('O', $conceptVal);

        // 4. findEnrollmentStatusInfo devolve DTO puro para ativa, cancelada e ausente
        $activeInfo = $this->repository->findEnrollmentStatusInfo($enrollmentId);
        self::assertInstanceOf(EnrollmentStatusInfo::class, $activeInfo);
        self::assertTrue($activeInfo->isActive);
        self::assertSame('MATRICULADO', $activeInfo->currentStatus);

        $canceledInfo = $this->repository->findEnrollmentStatusInfo($canceledEnrollment);
        self::assertInstanceOf(EnrollmentStatusInfo::class, $canceledInfo);
        self::assertFalse($canceledInfo->isActive);
        self::assertSame('CANCELADO', $canceledInfo->currentStatus);

        self::assertNull($this->repository->findEnrollmentStatusInfo(999999999));

        // 5. Falha de validacao do model GradeResults -> ValidationFailedException
        try {
            $this->repository->saveReleaseGrades(
                $enrollmentId,
                self::DISCIPLINE_MATEMATICA,
                'N',
                new ReleaseStudentGrades($enrollmentId, [new ReleaseGradeEntry('nota_invalida', '0', '10')]),
            );
            self::fail('Era esperado ValidationFailedException para nota nao numerica.');
        } catch (ValidationFailedException $e) {
            self::assertStringContainsString('Não foi possível validar as notas adicionadas:', $e->getMessage());
            self::assertArrayHasKey('grade_1', $e->errors());
        }
    }

    public function testSaveGradesReleaseServiceEndToEndPreservesFrequencyBug(): void
    {
        $stageDirect = 21;
        $classroomId = $this->insertClassroom('Turma SaveRelease E2E', $stageDirect);
        $enrollmentId = $this->insertEnrollment($classroomId, $stageDirect, 1);
        $mediaCalcId = $this->calcIdByName('Média');

        $this->db()->createCommand()->insert('grade_rules', [
            'name' => 'Regra Direta SaveRelease E2E',
            'edcenso_stage_vs_modality_fk' => $stageDirect,
            'approvation_media' => 6.0,
            'final_recover_media' => 5.0,
            'grade_calculation_fk' => $mediaCalcId,
            'has_final_recovery' => 0,
            'has_partial_recovery' => 0,
            'rule_type' => 'N',
            'school_year' => self::SCHOOL_YEAR,
        ]);

        $service = new SaveGradesReleaseService(
            new GradeRulesRepository(),
            $this->repository,
        );

        $result = $service->handle(
            SaveGradesReleaseInput::fromArray([
                'classroom' => (string) $classroomId,
                'discipline' => (string) self::DISCIPLINE_MATEMATICA,
                'rule' => 'N',
                'students' => [
                    [
                        'enrollmentId' => (string) $enrollmentId,
                        'recFinal' => '',
                        'finalConcept' => '',
                        'grades' => [
                            ['value' => '8.0', 'faults' => '18', 'givenClasses' => '20'],
                            ['value' => '7.0', 'faults' => '18', 'givenClasses' => '20'],
                        ],
                    ],
                ],
            ]),
            new UserContext(1, false, self::SCHOOL_INEP, self::SCHOOL_YEAR, ['admin'], []),
        );

        self::assertTrue($result->valid);
        self::assertSame(1, $result->processedStudents);

        /** @var array{final_media: string, situation: string, grade_faults_1: string} $row */
        $row = $this->db()->createCommand(
            'SELECT final_media, situation, grade_faults_1 FROM grade_results WHERE enrollment_fk = :e AND discipline_fk = :d'
        )->queryRow(true, [':e' => $enrollmentId, ':d' => self::DISCIPLINE_MATEMATICA]);

        self::assertSame(7.5, (float) $row['final_media']);
        self::assertSame(18, (int) $row['grade_faults_1']);
        // Bug preservado (R2-GRADES-08): frequencia 10% e ignorada e aluno sai APROVADO.
        self::assertSame(Situation::Approved->value, $row['situation']);
        self::assertSame(6, $this->enrollmentStatus($enrollmentId));
    }

    private function seedSchool(): void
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

        $this->db()->createCommand()->insert('school_identification', [
            'inep_id' => self::SCHOOL_INEP,
            'name' => 'Escola Integracao GradeResultRepo',
            'cep' => '49000000',
            'address' => 'Rua Teste, 51',
            'edcenso_uf_fk' => $ufId,
            'edcenso_city_fk' => (int) $district['edcenso_city_fk'],
            'edcenso_district_fk' => (int) $district['id'],
            'administrative_dependence' => 3,
            'location' => 1,
        ]);
    }

    private function insertClassroom(string $name, int $stageId): int
    {
        $this->db()->createCommand()->insert('classroom', [
            'school_inep_fk' => self::SCHOOL_INEP,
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
            'aee' => 0,
            'is_closed' => 0,
        ]);

        return (int) $this->db()->getLastInsertID();
    }

    private function insertEnrollment(int $classroomId, int $stageId, int $status): int
    {
        $this->studentSeq++;
        $studentData = StudentDataBuilder::aStudent(20260500 + $this->studentSeq)
            ->withName("Aluno Repo {$this->studentSeq}")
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
