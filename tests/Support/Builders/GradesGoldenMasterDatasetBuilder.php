<?php

declare(strict_types=1);

namespace Tag\Tests\Support\Builders;

use CDbConnection;
use Faker\Generator;
use GradeUnity;
use GradeUnityModality;
use RuntimeException;

use function array_values;
use function count;
use function sprintf;

/**
 * Builder deterministico do dataset anonimizado do golden master de notas (R2-GRADES-01).
 *
 * Usa Faker pt_BR com semente fixa mais StudentDataBuilder/ClassroomDataBuilder.
 * Nenhum dado real entra no dataset; todas as insercoes ocorrem na transacao aberta
 * pelo IntegrationTestCase e sao desfeitas no tearDown().
 */
final class GradesGoldenMasterDatasetBuilder
{
    public const int SEED = 20260401;
    public const int SCHOOL_YEAR = 2026;
    public const string SCHOOL_INEP_ID = '99000001';

    /** Disciplinas de referencia em edcenso_discipline com requires_exam = 1. */
    public const int DISCIPLINE_MATEMATICA = 3;
    public const int DISCIPLINE_PORTUGUES = 6;

    /** Etapas de referencia em edcenso_stage_vs_modality (EF 9 anos). */
    public const int STAGE_MINOR_1_ANO = 14;
    public const int STAGE_MAJOR_6_ANO = 19;
    public const int STAGE_MAJOR_7_ANO = 20;

    private readonly Generator $faker;

    /** @var array<string, int> */
    private array $calculationIds = [];

    /** @var array<string, int> */
    private array $conceptIds = [];

    /** @var array<int, string> */
    private array $conceptAcronymsById = [];

    private int $studentSequence = 0;

    public function __construct(private readonly CDbConnection $db)
    {
        $this->faker = FakerFactory::create(self::SEED);
    }

    /**
     * Popula todos os cenarios (regras do passo 1, casos-limite do passo 2 e fluxos do passo 3)
     * e devolve os descritores deterministicos para o LegacyGradesRunner.
     *
     * @return array{
     *     schoolInepId: string,
     *     schoolYear: int,
     *     conceptAcronymsById: array<int, string>,
     *     scenarios: list<array<string, mixed>>
     * }
     */
    public function buildAll(): array
    {
        $this->loadReferenceCalculations();
        $this->seedClassroomStatus();
        $this->seedConcepts();
        $this->seedSchool();

        $scenarios = [
            // Passo 1: uma turma por regra
            $this->buildRuleMedia4Unities(),
            $this->buildRuleSoma(),
            $this->buildRuleMaior(),
            $this->buildRuleMenor(),
            $this->buildRulePesoWithNullWeight(),
            $this->buildRuleMediaSemestralPartialRecovery(),
            $this->buildRulePesoSubistituirMenorNota(),
            $this->buildRuleRecFinalMedia(),
            $this->buildRuleRecFinalPeso(),
            $this->buildRuleRecFinalMediasSemestres(),
            $this->buildRuleConceito(),

            // Passo 2: casos-limite (cada caso em aluno proprio)
            $this->buildEdgeNullZeroMaxGrades(),
            $this->buildEdgeZeroWeightsUnity(),
            $this->buildEdgeZeroWeightsFinalMedia(),
            $this->buildEdgeZeroWeightsRfDivisionByZero(),
            $this->buildEdgeRoundingTruncation(),
            $this->buildEdgeFrequencyDatabase(),
            $this->buildEdgeFrequencyNoSchedules(),
            $this->buildEdgeFrequencyExplicitTypes(),
            $this->buildEdgeRecoveryHigherAndLower(),
            $this->buildEdgeEnrollmentStatusesAndIncomplete(),
            $this->buildEdgeFinalRecoveryWithoutRfUnity(),

            // Passo 3: fluxos de orquestracao adicionais do DefaultController
            $this->buildFlowClassClosure(),
            $this->buildFlowSaveGradesRelease(),
        ];

        return [
            'schoolInepId' => self::SCHOOL_INEP_ID,
            'schoolYear' => self::SCHOOL_YEAR,
            'conceptAcronymsById' => $this->conceptAcronymsById,
            'scenarios' => $scenarios,
        ];
    }

    private function loadReferenceCalculations(): void
    {
        /** @var list<array{id: string|int, name: string}> $rows */
        $rows = $this->db->createCommand('SELECT id, name FROM grade_calculation')->queryAll();
        foreach ($rows as $row) {
            $this->calculationIds[$row['name']] = (int) $row['id'];
        }

        if (!isset($this->calculationIds['Média Semestral'])) {
            $this->db->createCommand()->insert('grade_calculation', [
                'name' => 'Média Semestral',
                'formula' => '',
            ]);
            $this->calculationIds['Média Semestral'] = (int) $this->db->getLastInsertID();
        }
    }

    private function seedClassroomStatus(): void
    {
        $exists = (int) $this->db->createCommand('SELECT COUNT(*) FROM classroom_status WHERE id = 2')->queryScalar();
        if ($exists === 0) {
            $this->db->createCommand()->insert('classroom_status', [
                'id' => 2,
                'name' => 'ATIVA',
            ]);
        }
    }

    private function seedConcepts(): void
    {
        $concepts = [
            ['name' => 'Ótimo', 'acronym' => 'O', 'value' => 10.0],
            ['name' => 'Bom', 'acronym' => 'B', 'value' => 7.5],
            ['name' => 'Regular', 'acronym' => 'R', 'value' => 5.0],
        ];

        foreach ($concepts as $concept) {
            $this->db->createCommand()->insert('grade_concept', $concept);
            $id = (int) $this->db->getLastInsertID();
            $this->conceptIds[$concept['acronym']] = $id;
            $this->conceptAcronymsById[$id] = $concept['acronym'];
        }
    }

    private function seedSchool(): void
    {
        /** @var array{id: string|int, edcenso_city_fk: string|int}|false $district */
        $district = $this->db->createCommand('SELECT id, edcenso_city_fk FROM edcenso_district LIMIT 1')->queryRow();
        if ($district === false) {
            throw new RuntimeException('Tabela de referencia edcenso_district esta vazia.');
        }

        $ufId = (int) $this->db->createCommand('SELECT edcenso_uf_fk FROM edcenso_city WHERE id = :id')
            ->queryScalar([':id' => (int) $district['edcenso_city_fk']]);

        $this->db->createCommand()->insert('school_identification', [
            'inep_id' => self::SCHOOL_INEP_ID,
            'name' => 'Escola Sintetica Golden Master',
            'cep' => '49000000',
            'address' => 'Rua Sintetica, 100',
            'edcenso_uf_fk' => $ufId,
            'edcenso_city_fk' => (int) $district['edcenso_city_fk'],
            'edcenso_district_fk' => (int) $district['id'],
            'administrative_dependence' => 3,
            'location' => 1,
        ]);
    }

    private function calcId(string $name): int
    {
        if (!isset($this->calculationIds[$name])) {
            throw new RuntimeException(sprintf('Formula de calculo "%s" nao encontrada em grade_calculation.', $name));
        }

        return $this->calculationIds[$name];
    }

    private function createClassroom(string $name, int $stageId): int
    {
        $classroomData = ClassroomDataBuilder::aClassroom(self::SEED)
            ->withName($name)
            ->withSchoolYear(self::SCHOOL_YEAR)
            ->build();

        $this->db->createCommand()->insert('classroom', [
            'school_inep_fk' => self::SCHOOL_INEP_ID,
            'name' => (string) $classroomData['name'],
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
            'school_year' => (int) $classroomData['school_year'],
            'pedagogical_mediation_type' => 1,
            'modality' => 1,
            'aee' => 0,
            'is_closed' => 0,
        ]);

        return (int) $this->db->getLastInsertID();
    }

    /**
     * @return array{studentId: int, enrollmentId: int}
     */
    private function createStudentEnrollment(
        int $classroomId,
        string $studentKey,
        int $stageId,
        ?int $status = 1
    ): array {
        $this->studentSequence++;
        $studentData = StudentDataBuilder::aStudent(self::SEED + $this->studentSequence)
            ->withName(sprintf('Aluno %03d %s', $this->studentSequence, $studentKey))
            ->build();

        $nationId = (int) ($this->db->createCommand('SELECT id FROM edcenso_nation WHERE id = 76')->queryScalar()
            ?: $this->db->createCommand('SELECT id FROM edcenso_nation LIMIT 1')->queryScalar());

        $this->db->createCommand()->insert('student_identification', [
            'school_inep_id_fk' => self::SCHOOL_INEP_ID,
            'name' => (string) $studentData['name'],
            'birthday' => (string) $studentData['birthday'],
            'sex' => $this->faker->numberBetween(1, 2),
            'color_race' => 0,
            'filiation' => 1,
            'filiation_1' => (string) $studentData['filiation_1'],
            'nationality' => 1,
            'edcenso_nation_fk' => $nationId,
            'deficiency' => 0,
            'send_year' => self::SCHOOL_YEAR,
        ]);
        $studentId = (int) $this->db->getLastInsertID();

        $this->db->createCommand()->insert('student_enrollment', [
            'school_inep_id_fk' => self::SCHOOL_INEP_ID,
            'student_fk' => $studentId,
            'classroom_fk' => $classroomId,
            'edcenso_stage_vs_modality_fk' => $stageId,
            'status' => $status,
            'daily_order' => $this->studentSequence,
        ]);
        $enrollmentId = (int) $this->db->getLastInsertID();

        return [
            'studentId' => $studentId,
            'enrollmentId' => $enrollmentId,
        ];
    }

    private function createGradeRule(
        int $classroomId,
        int $stageId,
        string $name,
        string $calcName,
        float $approvationMedia,
        float $finalRecoverMedia,
        int $hasFinalRecovery,
        string $ruleType = 'N',
        int $hasPartialRecovery = 0,
        bool $setDirectStageFk = false
    ): int {
        $this->db->createCommand()->insert('grade_rules', [
            'name' => $name,
            'edcenso_stage_vs_modality_fk' => $setDirectStageFk ? $stageId : null,
            'approvation_media' => $approvationMedia,
            'final_recover_media' => $finalRecoverMedia,
            'grade_calculation_fk' => $this->calcId($calcName),
            'has_final_recovery' => $hasFinalRecovery,
            'has_partial_recovery' => $hasPartialRecovery,
            'rule_type' => $ruleType,
            'school_year' => self::SCHOOL_YEAR,
        ]);
        $ruleId = (int) $this->db->getLastInsertID();

        $this->db->createCommand()->insert('grade_rules_vs_edcenso_stage_vs_modality', [
            'edcenso_stage_vs_modality_fk' => $stageId,
            'grade_rules_fk' => $ruleId,
        ]);

        $this->db->createCommand()->insert('classroom_vs_grade_rules', [
            'classroom_fk' => $classroomId,
            'grade_rules_fk' => $ruleId,
        ]);

        return $ruleId;
    }

    private function createPartialRecovery(
        int $ruleId,
        string $name,
        int $order,
        string $calcName,
        ?int $semester = null
    ): int {
        $this->db->createCommand()->insert('grade_partial_recovery', [
            'name' => $name,
            'order_partial_recovery' => $order,
            'grade_rules_fk' => $ruleId,
            'grade_calculation_fk' => $this->calcId($calcName),
            'semester' => $semester,
        ]);

        return (int) $this->db->getLastInsertID();
    }

    private function createUnity(
        int $ruleId,
        int $stageId,
        string $name,
        string $type,
        string $calcName,
        ?float $weight = null,
        ?int $semester = null,
        ?int $partialRecoveryId = null,
        ?string $finalRecoveryFormula = null,
        ?int $weightFinalMedia = null,
        ?int $weightFinalRecovery = null
    ): int {
        $this->db->createCommand()->insert('grade_unity', [
            'edcenso_stage_vs_modality_fk' => $stageId,
            'name' => $name,
            'weight' => $weight,
            'type' => $type,
            'grade_calculation_fk' => $this->calcId($calcName),
            'parcial_recovery_fk' => $partialRecoveryId,
            'semester' => $semester,
            'final_recovery_avarage_formula' => $finalRecoveryFormula,
            'weight_final_media' => $weightFinalMedia,
            'weight_final_recovery' => $weightFinalRecovery,
            'grade_rules_fk' => $ruleId,
        ]);

        return (int) $this->db->getLastInsertID();
    }

    private function createModality(
        int $unityId,
        string $name,
        string $type = GradeUnityModality::TYPE_COMMON,
        ?int $weight = null
    ): int {
        $this->db->createCommand()->insert('grade_unity_modality', [
            'name' => $name,
            'type' => $type,
            'weight' => $weight,
            'grade_unity_fk' => $unityId,
        ]);

        return (int) $this->db->getLastInsertID();
    }

    private function insertGrade(
        int $enrollmentId,
        int $disciplineId,
        ?int $modalityId,
        ?float $grade,
        ?int $conceptId = null,
        ?int $partialRecoveryId = null
    ): void {
        $this->db->createCommand()->insert('grade', [
            'grade' => $grade,
            'grade_concept_fk' => $conceptId,
            'enrollment_fk' => $enrollmentId,
            'discipline_fk' => $disciplineId,
            'grade_unity_modality_fk' => $modalityId,
            'grade_partial_recovery_fk' => $partialRecoveryId,
        ]);
    }

    /**
     * Cria $totalClasses aulas em `schedule` com dias distintos (compativel com
     * frequencyMiddleSchool, frequencyMinorEducation e studentEnrolmentFrequencyPerDiscipline).
     *
     * @return list<int>
     */
    private function createSchedules(int $classroomId, int $disciplineId, int $totalClasses): array
    {
        $ids = [];
        for ($day = 1; $day <= $totalClasses; $day++) {
            $this->db->createCommand()->insert('schedule', [
                'discipline_fk' => $disciplineId,
                'classroom_fk' => $classroomId,
                'day' => $day,
                'month' => 3,
                'year' => self::SCHOOL_YEAR,
                'week' => 1,
                'week_day' => (($day - 1) % 5) + 1,
                'schedule' => 1,
                'unavailable' => 0,
            ]);
            $ids[] = (int) $this->db->getLastInsertID();
        }

        return $ids;
    }

    /**
     * @param list<int> $scheduleIds
     */
    private function insertFaults(int $studentId, array $scheduleIds, int $faultCount): void
    {
        for ($i = 0; $i < $faultCount && $i < count($scheduleIds); $i++) {
            $this->db->createCommand()->insert('class_faults', [
                'student_fk' => $studentId,
                'schedule_fk' => $scheduleIds[$i],
                'justification' => null,
            ]);
        }
    }

    /**
     * Cria $count unidades simples (cada uma com 1 modalidade comum de calculo Media)
     * e retorna a lista de IDs de modalidade na ordem das unidades.
     *
     * @param list<float|null>|null $weights
     * @param list<int|null>|null $semesters
     * @param list<int|null>|null $partialRecoveryIds
     * @return list<int>
     */
    private function createSimpleUnities(
        int $ruleId,
        int $stageId,
        int $count,
        ?array $weights = null,
        ?array $semesters = null,
        ?array $partialRecoveryIds = null
    ): array {
        $modalityIds = [];
        for ($i = 0; $i < $count; $i++) {
            $unityId = $this->createUnity(
                $ruleId,
                $stageId,
                sprintf('Unidade %d', $i + 1),
                GradeUnity::TYPE_UNITY,
                'Média',
                $weights !== null ? $weights[$i] : null,
                $semesters !== null ? $semesters[$i] : null,
                $partialRecoveryIds !== null ? $partialRecoveryIds[$i] : null
            );
            $modalityIds[] = $this->createModality($unityId, 'Avaliacao');
        }

        return $modalityIds;
    }

    /**
     * Passo 1.1: Media (OP_MEDIA, 4 unidades), 3 alunos (aprovado, reprovado nota, reprovado frequencia).
     *
     * @return array<string, mixed>
     */
    private function buildRuleMedia4Unities(): array
    {
        $classroomId = $this->createClassroom('GM-01 Media 4U', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule(
            $classroomId,
            self::STAGE_MAJOR_6_ANO,
            'Regra Media 4 Unidades',
            'Média',
            6.0,
            5.0,
            0
        );
        $modalities = $this->createSimpleUnities($ruleId, self::STAGE_MAJOR_6_ANO, 4);
        $schedules = $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        $students = [];
        $specs = [
            ['key' => 'aluno_aprovado', 'grades' => [8.0, 7.0, 9.0, 8.0], 'faults' => 0],
            ['key' => 'aluno_reprovado_nota', 'grades' => [4.0, 5.0, 4.5, 5.5], 'faults' => 0],
            ['key' => 'aluno_reprovado_frequencia', 'grades' => [8.0, 8.0, 8.0, 8.0], 'faults' => 2],
        ];
        foreach ($specs as $spec) {
            $se = $this->createStudentEnrollment($classroomId, $spec['key'], self::STAGE_MAJOR_6_ANO);
            foreach ($spec['grades'] as $idx => $grade) {
                $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[$idx], $grade);
            }
            $this->insertFaults($se['studentId'], $schedules, $spec['faults']);
            $students[$spec['key']] = $se['enrollmentId'];
        }

        return [
            'key' => '01_rule_media_4_unities',
            'flow' => 'calculate_final_media',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => $students,
        ];
    }

    /**
     * Passo 1.2: Soma (OP_SUM, 2 unidades), 2 alunos.
     *
     * @return array<string, mixed>
     */
    private function buildRuleSoma(): array
    {
        $classroomId = $this->createClassroom('GM-02 Soma', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule(
            $classroomId,
            self::STAGE_MAJOR_6_ANO,
            'Regra Soma',
            'Soma',
            12.0,
            10.0,
            0
        );
        $modalities = $this->createSimpleUnities($ruleId, self::STAGE_MAJOR_6_ANO, 2);
        $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        $students = [];
        foreach ([
            'aluno_aprovado' => [7.5, 7.5],
            'aluno_reprovado' => [4.0, 5.0],
        ] as $key => $grades) {
            $se = $this->createStudentEnrollment($classroomId, $key, self::STAGE_MAJOR_6_ANO);
            foreach ($grades as $idx => $grade) {
                $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[$idx], $grade);
            }
            $students[$key] = $se['enrollmentId'];
        }

        return [
            'key' => '02_rule_soma',
            'flow' => 'calculate_final_media',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => $students,
        ];
    }

    /**
     * Passo 1.3: Maior (OP_MAX, 2 unidades), 2 alunos.
     *
     * @return array<string, mixed>
     */
    private function buildRuleMaior(): array
    {
        $classroomId = $this->createClassroom('GM-03 Maior', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule(
            $classroomId,
            self::STAGE_MAJOR_6_ANO,
            'Regra Maior',
            'Maior',
            6.0,
            5.0,
            0
        );
        $modalities = $this->createSimpleUnities($ruleId, self::STAGE_MAJOR_6_ANO, 2);
        $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        $students = [];
        foreach ([
            'aluno_aprovado' => [4.0, 8.5],
            'aluno_reprovado' => [3.0, 5.0],
        ] as $key => $grades) {
            $se = $this->createStudentEnrollment($classroomId, $key, self::STAGE_MAJOR_6_ANO);
            foreach ($grades as $idx => $grade) {
                $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[$idx], $grade);
            }
            $students[$key] = $se['enrollmentId'];
        }

        return [
            'key' => '03_rule_maior',
            'flow' => 'calculate_final_media',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => $students,
        ];
    }

    /**
     * Passo 1.4: Menor (OP_MIN, 2 unidades), 2 alunos.
     *
     * @return array<string, mixed>
     */
    private function buildRuleMenor(): array
    {
        $classroomId = $this->createClassroom('GM-04 Menor', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule(
            $classroomId,
            self::STAGE_MAJOR_6_ANO,
            'Regra Menor',
            'Menor',
            6.0,
            5.0,
            0
        );
        $modalities = $this->createSimpleUnities($ruleId, self::STAGE_MAJOR_6_ANO, 2);
        $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        $students = [];
        foreach ([
            'aluno_aprovado' => [7.0, 8.5],
            'aluno_reprovado' => [4.0, 9.5],
        ] as $key => $grades) {
            $se = $this->createStudentEnrollment($classroomId, $key, self::STAGE_MAJOR_6_ANO);
            foreach ($grades as $idx => $grade) {
                $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[$idx], $grade);
            }
            $students[$key] = $se['enrollmentId'];
        }

        return [
            'key' => '04_rule_menor',
            'flow' => 'calculate_final_media',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => $students,
        ];
    }

    /**
     * Passo 1.5: Peso (OP_MEDIA_BY_WEIGTH, 3 unidades) com unidade de peso nulo (tratado como 1 em L55).
     *
     * @return array<string, mixed>
     */
    private function buildRulePesoWithNullWeight(): array
    {
        $classroomId = $this->createClassroom('GM-05 Peso Null', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule(
            $classroomId,
            self::STAGE_MAJOR_6_ANO,
            'Regra Peso com Peso Nulo',
            'Peso',
            6.0,
            5.0,
            0
        );
        $modalities = $this->createSimpleUnities($ruleId, self::STAGE_MAJOR_6_ANO, 3, [2.0, null, 3.0]);
        $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        $students = [];
        foreach ([
            'aluno_aprovado' => [6.0, 9.0, 7.0],
            'aluno_reprovado' => [4.0, 8.0, 5.0],
        ] as $key => $grades) {
            $se = $this->createStudentEnrollment($classroomId, $key, self::STAGE_MAJOR_6_ANO);
            foreach ($grades as $idx => $grade) {
                $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[$idx], $grade);
            }
            $students[$key] = $se['enrollmentId'];
        }

        return [
            'key' => '05_rule_peso_null_weight',
            'flow' => 'calculate_final_media',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => $students,
        ];
    }

    /**
     * Passo 1.6: Media Semestral com recuperacao parcial por semestre.
     *
     * @return array<string, mixed>
     */
    private function buildRuleMediaSemestralPartialRecovery(): array
    {
        $classroomId = $this->createClassroom('GM-06 Media Semestral', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule(
            $classroomId,
            self::STAGE_MAJOR_6_ANO,
            'Regra Media Semestral',
            'Média Semestral',
            6.0,
            5.0,
            0,
            'N',
            1
        );
        $recSem1 = $this->createPartialRecovery($ruleId, 'Rec Sem 1', 1, 'Média Semestral', 1);
        $recSem2 = $this->createPartialRecovery($ruleId, 'Rec Sem 2', 2, 'Média Semestral', 2);

        $modalities = $this->createSimpleUnities(
            $ruleId,
            self::STAGE_MAJOR_6_ANO,
            4,
            null,
            [1, 1, 2, 2],
            [$recSem1, $recSem1, $recSem2, $recSem2]
        );
        $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        $students = [];
        $specs = [
            ['key' => 'aluno_sem_rec_aprovado', 'grades' => [7.0, 8.0, 6.0, 8.0], 'rec1' => null, 'rec2' => null],
            ['key' => 'aluno_rec_parcial_maior', 'grades' => [4.0, 4.0, 5.0, 5.0], 'rec1' => 8.0, 'rec2' => 7.0],
            ['key' => 'aluno_rec_parcial_menor', 'grades' => [7.0, 7.0, 5.0, 5.0], 'rec1' => 3.0, 'rec2' => 4.0],
        ];
        foreach ($specs as $spec) {
            $se = $this->createStudentEnrollment($classroomId, $spec['key'], self::STAGE_MAJOR_6_ANO);
            foreach ($spec['grades'] as $idx => $grade) {
                $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[$idx], $grade);
            }
            if ($spec['rec1'] !== null) {
                $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, null, $spec['rec1'], null, $recSem1);
            }
            if ($spec['rec2'] !== null) {
                $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, null, $spec['rec2'], null, $recSem2);
            }
            $students[$spec['key']] = $se['enrollmentId'];
        }

        return [
            'key' => '06_rule_media_semestral_partial_recovery',
            'flow' => 'calculate_final_media',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => $students,
        ];
    }

    /**
     * Passo 1.7: Peso com recuperacao parcial "Subistituir Menor Nota" (CalculateFinalMediaUsecase L211-243).
     *
     * @return array<string, mixed>
     */
    private function buildRulePesoSubistituirMenorNota(): array
    {
        $classroomId = $this->createClassroom('GM-07 Peso Subistituir', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule(
            $classroomId,
            self::STAGE_MAJOR_6_ANO,
            'Regra Peso Subistituir Menor Nota',
            'Peso',
            6.0,
            5.0,
            0,
            'N',
            1
        );
        $recSem1 = $this->createPartialRecovery($ruleId, 'Rec Sub Sem 1', 1, 'Subistituir Menor Nota', 1);
        $recSem2 = $this->createPartialRecovery($ruleId, 'Rec Sub Sem 2', 2, 'Subistituir Menor Nota', 2);

        $modalities = $this->createSimpleUnities(
            $ruleId,
            self::STAGE_MAJOR_6_ANO,
            4,
            [2.0, 3.0, 1.0, 4.0],
            [1, 1, 2, 2],
            [$recSem1, $recSem1, $recSem2, $recSem2]
        );
        $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        $students = [];
        $specs = [
            // Substitui a menor nota de cada semestre (U1 no sem 1, U3 no sem 2)
            ['key' => 'aluno_substitui_menor', 'grades' => [3.0, 7.0, 4.0, 8.0], 'rec1' => 8.0, 'rec2' => 7.0],
            // Notas empatadas no sem 1 (U1=5 peso 2 vs U2=5 peso 3 -> L233-239 escolhe U2 por peso maior)
            ['key' => 'aluno_empate_peso_maior', 'grades' => [5.0, 5.0, 6.0, 6.0], 'rec1' => 9.0, 'rec2' => null],
            // Rec parcial menor que todas as notas: max() mantem a nota original
            ['key' => 'aluno_rec_menor_que_notas', 'grades' => [6.0, 7.0, 6.5, 7.5], 'rec1' => 2.0, 'rec2' => 3.0],
        ];
        foreach ($specs as $spec) {
            $se = $this->createStudentEnrollment($classroomId, $spec['key'], self::STAGE_MAJOR_6_ANO);
            foreach ($spec['grades'] as $idx => $grade) {
                $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[$idx], $grade);
            }
            if ($spec['rec1'] !== null) {
                $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, null, $spec['rec1'], null, $recSem1);
            }
            if ($spec['rec2'] !== null) {
                $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, null, $spec['rec2'], null, $recSem2);
            }
            $students[$spec['key']] = $se['enrollmentId'];
        }

        return [
            'key' => '07_rule_peso_subistituir_menor_nota',
            'flow' => 'calculate_final_media',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => $students,
        ];
    }

    /**
     * Passo 1.8a: Recuperacao final variante Media.
     *
     * @return array<string, mixed>
     */
    private function buildRuleRecFinalMedia(): array
    {
        $classroomId = $this->createClassroom('GM-08 RF Media', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule(
            $classroomId,
            self::STAGE_MAJOR_6_ANO,
            'Regra RF Media',
            'Média',
            6.0,
            5.0,
            1
        );
        $modalities = $this->createSimpleUnities($ruleId, self::STAGE_MAJOR_6_ANO, 2);
        $rfUnityId = $this->createUnity($ruleId, self::STAGE_MAJOR_6_ANO, 'Recuperacao Final', GradeUnity::TYPE_FINAL_RECOVERY, 'Média');
        $rfModalityId = $this->createModality($rfUnityId, 'Prova RF', GradeUnityModality::TYPE_RECOVERY);
        $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        $students = [];
        $specs = [
            ['key' => 'aluno_aprovado_direto', 'grades' => [7.0, 8.0], 'rf' => null],
            ['key' => 'aluno_aprovado_rf', 'grades' => [4.0, 5.0], 'rf' => 7.0],
            ['key' => 'aluno_reprovado_rf', 'grades' => [4.0, 5.0], 'rf' => 3.0],
        ];
        foreach ($specs as $spec) {
            $se = $this->createStudentEnrollment($classroomId, $spec['key'], self::STAGE_MAJOR_6_ANO);
            foreach ($spec['grades'] as $idx => $grade) {
                $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[$idx], $grade);
            }
            if ($spec['rf'] !== null) {
                $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $rfModalityId, $spec['rf']);
            }
            $students[$spec['key']] = $se['enrollmentId'];
        }

        return [
            'key' => '08_rule_rec_final_media',
            'flow' => 'calculate_final_media',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => $students,
        ];
    }

    /**
     * Passo 1.8b: Recuperacao final variante Peso (weight_final_recovery e weight_final_media).
     *
     * @return array<string, mixed>
     */
    private function buildRuleRecFinalPeso(): array
    {
        $classroomId = $this->createClassroom('GM-09 RF Peso', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule(
            $classroomId,
            self::STAGE_MAJOR_6_ANO,
            'Regra RF Peso',
            'Média',
            6.0,
            5.0,
            1
        );
        $modalities = $this->createSimpleUnities($ruleId, self::STAGE_MAJOR_6_ANO, 2);
        $rfUnityId = $this->createUnity(
            $ruleId,
            self::STAGE_MAJOR_6_ANO,
            'Recuperacao Final Peso',
            GradeUnity::TYPE_FINAL_RECOVERY,
            'Peso',
            null,
            null,
            null,
            null,
            3,
            2
        );
        $rfModalityId = $this->createModality($rfUnityId, 'Prova RF', GradeUnityModality::TYPE_RECOVERY);
        $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        $students = [];
        $specs = [
            ['key' => 'aluno_aprovado_rf_peso', 'grades' => [4.0, 5.0], 'rf' => 6.0],
            ['key' => 'aluno_reprovado_rf_peso', 'grades' => [4.0, 5.0], 'rf' => 4.0],
        ];
        foreach ($specs as $spec) {
            $se = $this->createStudentEnrollment($classroomId, $spec['key'], self::STAGE_MAJOR_6_ANO);
            foreach ($spec['grades'] as $idx => $grade) {
                $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[$idx], $grade);
            }
            $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $rfModalityId, $spec['rf']);
            $students[$spec['key']] = $se['enrollmentId'];
        }

        return [
            'key' => '09_rule_rec_final_peso',
            'flow' => 'calculate_final_media',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => $students,
        ];
    }

    /**
     * Passo 1.8c: Recuperacao final variante "Médias dos Semestres" (CalculateFinalMediaUsecase L75).
     *
     * @return array<string, mixed>
     */
    private function buildRuleRecFinalMediasSemestres(): array
    {
        $classroomId = $this->createClassroom('GM-10 RF Medias Semestres', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule(
            $classroomId,
            self::STAGE_MAJOR_6_ANO,
            'Regra RF Medias dos Semestres',
            'Média Semestral',
            6.0,
            5.0,
            1
        );
        $modalities = $this->createSimpleUnities($ruleId, self::STAGE_MAJOR_6_ANO, 4, null, [1, 1, 2, 2]);
        $rfUnityId = $this->createUnity(
            $ruleId,
            self::STAGE_MAJOR_6_ANO,
            'Recuperacao Final Semestral',
            GradeUnity::TYPE_FINAL_RECOVERY,
            'Média Semestral',
            null,
            null,
            null,
            'Médias dos Semestres'
        );
        $rfModalityId = $this->createModality($rfUnityId, 'Prova RF Semestral', GradeUnityModality::TYPE_RECOVERY);
        $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        $students = [];
        $specs = [
            ['key' => 'aluno_aprovado_rf_semestres', 'grades' => [4.0, 5.0, 5.0, 6.0], 'rf' => 7.0],
            ['key' => 'aluno_reprovado_rf_semestres', 'grades' => [3.0, 4.0, 4.0, 5.0], 'rf' => 4.0],
        ];
        foreach ($specs as $spec) {
            $se = $this->createStudentEnrollment($classroomId, $spec['key'], self::STAGE_MAJOR_6_ANO);
            foreach ($spec['grades'] as $idx => $grade) {
                $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[$idx], $grade);
            }
            $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $rfModalityId, $spec['rf']);
            $students[$spec['key']] = $se['enrollmentId'];
        }

        return [
            'key' => '10_rule_rec_final_medias_semestres',
            'flow' => 'calculate_final_media',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => $students,
        ];
    }

    /**
     * Passo 1.9: Conceito (rule_type = 'C'), 3 alunos (completos, incompletos, modalidade R em UC).
     *
     * @return array<string, mixed>
     */
    private function buildRuleConceito(): array
    {
        $classroomId = $this->createClassroom('GM-11 Conceito', self::STAGE_MINOR_1_ANO);
        $ruleId = $this->createGradeRule(
            $classroomId,
            self::STAGE_MINOR_1_ANO,
            'Regra Conceito',
            'Média',
            6.0,
            5.0,
            0,
            'C'
        );

        $ucModalities = [];
        for ($i = 1; $i <= 4; $i++) {
            $unityId = $this->createUnity($ruleId, self::STAGE_MINOR_1_ANO, sprintf('Bimestre %d', $i), GradeUnity::TYPE_UNITY_BY_CONCEPT, 'Média');
            // Unidade 2 usa modalidade R para cobrir CalculateConceptGradeUsecase L196
            $modType = ($i === 2) ? GradeUnityModality::TYPE_RECOVERY : GradeUnityModality::TYPE_COMMON;
            $ucModalities[] = $this->createModality($unityId, sprintf('Conceito %d', $i), $modType);
        }

        $fcUnityId = $this->createUnity($ruleId, self::STAGE_MINOR_1_ANO, 'Conceito Final', GradeUnity::TYPE_FINAL_CONCEPT, 'Média');
        $fcModalityId = $this->createModality($fcUnityId, 'Conceito Final', GradeUnityModality::TYPE_FINAL_CONCEPT);

        $students = [];
        $specs = [
            ['key' => 'aluno_conceitos_completos', 'concepts' => ['O', 'B', 'O', 'O'], 'final' => 'O'],
            ['key' => 'aluno_conceitos_incompletos', 'concepts' => ['B', 'R', null, 'B'], 'final' => null],
            ['key' => 'aluno_sem_conceito_final', 'concepts' => ['R', 'B', 'B', 'R'], 'final' => null],
        ];
        foreach ($specs as $spec) {
            $se = $this->createStudentEnrollment($classroomId, $spec['key'], self::STAGE_MINOR_1_ANO);
            foreach ($spec['concepts'] as $idx => $acronym) {
                if ($acronym !== null) {
                    $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_PORTUGUES, $ucModalities[$idx], null, $this->conceptIds[$acronym]);
                }
            }
            if ($spec['final'] !== null) {
                $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_PORTUGUES, $fcModalityId, null, $this->conceptIds[$spec['final']]);
            }
            $students[$spec['key']] = $se['enrollmentId'];
        }

        return [
            'key' => '11_rule_conceito',
            'flow' => 'calculate_concept_only',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MINOR_1_ANO,
            'disciplines' => ['portugues' => self::DISCIPLINE_PORTUGUES],
            'students' => $students,
        ];
    }

    /**
     * Passo 2.1: Nota nula (sem lancamento), nota zero e nota maxima.
     *
     * @return array<string, mixed>
     */
    private function buildEdgeNullZeroMaxGrades(): array
    {
        $classroomId = $this->createClassroom('GM-12 Edge Null Zero Max', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule($classroomId, self::STAGE_MAJOR_6_ANO, 'Edge Null Zero Max', 'Média', 6.0, 5.0, 0);
        $modalities = $this->createSimpleUnities($ruleId, self::STAGE_MAJOR_6_ANO, 2);
        $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        $students = [];

        $seNull = $this->createStudentEnrollment($classroomId, 'aluno_nota_nula', self::STAGE_MAJOR_6_ANO);
        $students['aluno_nota_nula'] = $seNull['enrollmentId'];

        $seZero = $this->createStudentEnrollment($classroomId, 'aluno_nota_zero', self::STAGE_MAJOR_6_ANO);
        $this->insertGrade($seZero['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[0], 0.0);
        $this->insertGrade($seZero['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[1], 0.0);
        $students['aluno_nota_zero'] = $seZero['enrollmentId'];

        $seMax = $this->createStudentEnrollment($classroomId, 'aluno_nota_maxima', self::STAGE_MAJOR_6_ANO);
        $this->insertGrade($seMax['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[0], 10.0);
        $this->insertGrade($seMax['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[1], 10.0);
        $students['aluno_nota_maxima'] = $seMax['enrollmentId'];

        return [
            'key' => '12_edge_null_zero_max_grades',
            'flow' => 'calculate_final_media',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => $students,
        ];
    }

    /**
     * Passo 2.2a: Pesos somando zero na unidade (CalculateNumericGradeUsecase L349 retorna 0 sem excecao).
     *
     * @return array<string, mixed>
     */
    private function buildEdgeZeroWeightsUnity(): array
    {
        $classroomId = $this->createClassroom('GM-13 Edge Zero Weights Unity', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule($classroomId, self::STAGE_MAJOR_6_ANO, 'Edge Zero Weights Unity', 'Média', 6.0, 5.0, 0);

        $unity1 = $this->createUnity($ruleId, self::STAGE_MAJOR_6_ANO, 'U1 Peso Zero', GradeUnity::TYPE_UNITY, 'Peso');
        $m1a = $this->createModality($unity1, 'Prova 1', GradeUnityModality::TYPE_COMMON, 0);
        $m1b = $this->createModality($unity1, 'Prova 2', GradeUnityModality::TYPE_COMMON, 0);

        $unity2 = $this->createUnity($ruleId, self::STAGE_MAJOR_6_ANO, 'U2 Media', GradeUnity::TYPE_UNITY, 'Média');
        $m2 = $this->createModality($unity2, 'Prova Unica');

        $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        $se = $this->createStudentEnrollment($classroomId, 'aluno_pesos_zero_unidade', self::STAGE_MAJOR_6_ANO);
        $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $m1a, 8.0);
        $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $m1b, 9.0);
        $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $m2, 8.0);

        return [
            'key' => '13_edge_zero_weights_unity',
            'flow' => 'calculate_final_media',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => ['aluno_pesos_zero_unidade' => $se['enrollmentId']],
        ];
    }

    /**
     * Passo 2.2b: Pesos 0 nas unidades da regra Peso (CalculateFinalMediaUsecase L55 usa `!= null`,
     * convertendo 0.0 em 1 sem lancar excecao). O DivisionByZeroError ocorre em 14b (RF por Peso 0/0).
     *
     * @return array<string, mixed>
     */
    private function buildEdgeZeroWeightsFinalMedia(): array
    {
        $classroomId = $this->createClassroom('GM-14 Edge Zero Weights Final', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule($classroomId, self::STAGE_MAJOR_6_ANO, 'Edge Zero Weights Final', 'Peso', 6.0, 5.0, 0);
        $modalities = $this->createSimpleUnities($ruleId, self::STAGE_MAJOR_6_ANO, 2, [0.0, 0.0]);
        $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        $se = $this->createStudentEnrollment($classroomId, 'aluno_pesos_zero_media_final', self::STAGE_MAJOR_6_ANO);
        $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[0], 8.0);
        $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[1], 8.0);

        return [
            'key' => '14a_edge_zero_weights_unities_coerced',
            'flow' => 'calculate_final_media',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => ['aluno_pesos_zero_media_final' => $se['enrollmentId']],
        ];
    }

    /**
     * Passo 2.2c: Pesos somando zero na recuperacao final por Peso
     * (CalculateFinalMediaUsecase L131-136 passa [0, 0] para ApplyFormulaOnGradesUsecase L69 -> DivisionByZeroError).
     *
     * @return array<string, mixed>
     */
    private function buildEdgeZeroWeightsRfDivisionByZero(): array
    {
        $classroomId = $this->createClassroom('GM-14b Edge Zero Weights RF Div0', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule(
            $classroomId,
            self::STAGE_MAJOR_6_ANO,
            'Edge Zero Weights RF Div0',
            'Média',
            6.0,
            5.0,
            1
        );
        $modalities = $this->createSimpleUnities($ruleId, self::STAGE_MAJOR_6_ANO, 2);
        $rfUnityId = $this->createUnity(
            $ruleId,
            self::STAGE_MAJOR_6_ANO,
            'RF Peso Zero',
            GradeUnity::TYPE_FINAL_RECOVERY,
            'Peso',
            null,
            null,
            null,
            null,
            0,
            0
        );
        $rfModalityId = $this->createModality($rfUnityId, 'Prova RF', GradeUnityModality::TYPE_RECOVERY);
        $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        $se = $this->createStudentEnrollment($classroomId, 'aluno_pesos_zero_rf_div0', self::STAGE_MAJOR_6_ANO);
        $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[0], 4.0);
        $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[1], 5.0);
        $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $rfModalityId, 7.0);

        return [
            'key' => '14b_edge_zero_weights_rf_division_by_zero',
            'flow' => 'calculate_final_media',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => ['aluno_pesos_zero_rf_div0' => $se['enrollmentId']],
        ];
    }

    /**
     * Passo 2.3: Arredondamento round(x, 1) na unidade vs truncamento floor(x*10)/10 na media final (ex.: 6.95).
     *
     * @return array<string, mixed>
     */
    private function buildEdgeRoundingTruncation(): array
    {
        $classroomId = $this->createClassroom('GM-15 Edge Rounding', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule($classroomId, self::STAGE_MAJOR_6_ANO, 'Edge Rounding', 'Média', 7.0, 5.0, 0);

        $u1 = $this->createUnity($ruleId, self::STAGE_MAJOR_6_ANO, 'U1', GradeUnity::TYPE_UNITY, 'Média');
        $m1a = $this->createModality($u1, 'N1');
        $m1b = $this->createModality($u1, 'N2');

        $u2 = $this->createUnity($ruleId, self::STAGE_MAJOR_6_ANO, 'U2', GradeUnity::TYPE_UNITY, 'Média');
        $m2 = $this->createModality($u2, 'N1');

        $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        // U1: (6.9 + 7.0)/2 = 6.95 -> round(6.95, 1) = 7.0; U2: 6.9 -> final = (7.0 + 6.9)/2 = 6.95 -> floor = 6.9
        $se695 = $this->createStudentEnrollment($classroomId, 'aluno_695_truncado', self::STAGE_MAJOR_6_ANO);
        $this->insertGrade($se695['enrollmentId'], self::DISCIPLINE_MATEMATICA, $m1a, 6.9);
        $this->insertGrade($se695['enrollmentId'], self::DISCIPLINE_MATEMATICA, $m1b, 7.0);
        $this->insertGrade($se695['enrollmentId'], self::DISCIPLINE_MATEMATICA, $m2, 6.9);

        // U1: (5.98 + 6.0)/2 = 5.99 -> round(5.99, 1) = 6.0; U2: 5.9 -> final = 5.95 -> floor = 5.9
        $se595 = $this->createStudentEnrollment($classroomId, 'aluno_595_truncado', self::STAGE_MAJOR_6_ANO);
        $this->insertGrade($se595['enrollmentId'], self::DISCIPLINE_MATEMATICA, $m1a, 5.98);
        $this->insertGrade($se595['enrollmentId'], self::DISCIPLINE_MATEMATICA, $m1b, 6.0);
        $this->insertGrade($se595['enrollmentId'], self::DISCIPLINE_MATEMATICA, $m2, 5.9);

        return [
            'key' => '15_edge_rounding_truncation',
            'flow' => 'calculate_final_media',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => [
                'aluno_595_truncado' => $se595['enrollmentId'],
                'aluno_695_truncado' => $se695['enrollmentId'],
            ],
        ];
    }

    /**
     * Passo 2.4a: Frequencia via banco (0% float, 50% float, 100% float).
     *
     * @return array<string, mixed>
     */
    private function buildEdgeFrequencyDatabase(): array
    {
        $classroomId = $this->createClassroom('GM-16 Edge Freq DB', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule($classroomId, self::STAGE_MAJOR_6_ANO, 'Edge Freq DB', 'Média', 6.0, 5.0, 0);
        $modalities = $this->createSimpleUnities($ruleId, self::STAGE_MAJOR_6_ANO, 2);
        $schedules = $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        $students = [];
        foreach ([
            'aluno_freq_db_0pct' => 4,
            'aluno_freq_db_50pct' => 2,
            'aluno_freq_db_100pct' => 0,
        ] as $key => $faults) {
            $se = $this->createStudentEnrollment($classroomId, $key, self::STAGE_MAJOR_6_ANO);
            $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[0], 8.0);
            $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[1], 8.0);
            $this->insertFaults($se['studentId'], $schedules, $faults);
            $students[$key] = $se['enrollmentId'];
        }

        return [
            'key' => '16_edge_frequency_database',
            'flow' => 'calculate_final_media',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => $students,
        ];
    }

    /**
     * Passo 2.4b: Turma sem aulas no schedule (studentEnrolmentFrequencyPerDiscipline retorna 0.0 float).
     *
     * @return array<string, mixed>
     */
    private function buildEdgeFrequencyNoSchedules(): array
    {
        $classroomId = $this->createClassroom('GM-17 Edge Freq No Schedules', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule($classroomId, self::STAGE_MAJOR_6_ANO, 'Edge Freq No Schedules', 'Média', 6.0, 5.0, 0);
        $modalities = $this->createSimpleUnities($ruleId, self::STAGE_MAJOR_6_ANO, 2);

        $se = $this->createStudentEnrollment($classroomId, 'aluno_freq_sem_aulas', self::STAGE_MAJOR_6_ANO);
        $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[0], 8.0);
        $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[1], 8.0);

        return [
            'key' => '17_edge_frequency_no_schedules',
            'flow' => 'calculate_final_media',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => ['aluno_freq_sem_aulas' => $se['enrollmentId']],
        ];
    }

    /**
     * Passo 2.4c: Tipos explicitos de $frequency em ChageStudentStatusByGradeUsecase:
     * null, int 0, float 0.0, string '0', int 100.
     *
     * @return array<string, mixed>
     */
    private function buildEdgeFrequencyExplicitTypes(): array
    {
        $classroomId = $this->createClassroom('GM-18 Edge Freq Types', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule($classroomId, self::STAGE_MAJOR_6_ANO, 'Edge Freq Types', 'Média', 6.0, 5.0, 0);
        $modalities = $this->createSimpleUnities($ruleId, self::STAGE_MAJOR_6_ANO, 2);

        $variants = [
            'aluno_freq_float_0' => 0.0,
            'aluno_freq_int_0' => 0,
            'aluno_freq_int_100' => 100,
            'aluno_freq_null' => null,
            'aluno_freq_string_0' => '0',
        ];

        $students = [];
        $frequencies = [];
        foreach ($variants as $key => $frequency) {
            $se = $this->createStudentEnrollment($classroomId, $key, self::STAGE_MAJOR_6_ANO);
            $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[0], 8.0);
            $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[1], 8.0);
            $students[$key] = $se['enrollmentId'];
            $frequencies[$key] = $frequency;
        }

        return [
            'key' => '18_edge_frequency_explicit_types',
            'flow' => 'explicit_frequencies',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'ruleId' => $ruleId,
            'numUnities' => 2,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => $students,
            'frequencies' => $frequencies,
        ];
    }

    /**
     * Passo 2.5: Recuperacao maior e menor que a media (em unidade UR e em RF).
     *
     * @return array<string, mixed>
     */
    private function buildEdgeRecoveryHigherAndLower(): array
    {
        $classroomId = $this->createClassroom('GM-19 Edge Rec Higher Lower', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule($classroomId, self::STAGE_MAJOR_6_ANO, 'Edge Rec Higher Lower', 'Média', 6.0, 5.0, 1);

        $u1 = $this->createUnity($ruleId, self::STAGE_MAJOR_6_ANO, 'U1 Com Rec', GradeUnity::TYPE_UNITY_WITH_RECOVERY, 'Média');
        $m1Common = $this->createModality($u1, 'Prova U1', GradeUnityModality::TYPE_COMMON);
        $m1Rec = $this->createModality($u1, 'Rec U1', GradeUnityModality::TYPE_RECOVERY);

        $u2 = $this->createUnity($ruleId, self::STAGE_MAJOR_6_ANO, 'U2 Comum', GradeUnity::TYPE_UNITY, 'Média');
        $m2Common = $this->createModality($u2, 'Prova U2', GradeUnityModality::TYPE_COMMON);

        $rfUnity = $this->createUnity($ruleId, self::STAGE_MAJOR_6_ANO, 'RF', GradeUnity::TYPE_FINAL_RECOVERY, 'Média');
        $rfModality = $this->createModality($rfUnity, 'Prova RF', GradeUnityModality::TYPE_RECOVERY);

        $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        $students = [];

        // Rec unidade maior que media (4.0 -> 8.0), media final 6.0 >= 6.0 (aprovado direto sem RF)
        $seHigher = $this->createStudentEnrollment($classroomId, 'aluno_rec_maior_que_media', self::STAGE_MAJOR_6_ANO);
        $this->insertGrade($seHigher['enrollmentId'], self::DISCIPLINE_MATEMATICA, $m1Common, 4.0);
        $this->insertGrade($seHigher['enrollmentId'], self::DISCIPLINE_MATEMATICA, $m1Rec, 8.0);
        $this->insertGrade($seHigher['enrollmentId'], self::DISCIPLINE_MATEMATICA, $m2Common, 4.0);
        $students['aluno_rec_maior_que_media'] = $seHigher['enrollmentId'];

        // Rec unidade menor que media (5.0 vs rec 2.0 -> fica 5.0); media final 4.5 < 6.0; RF 2.0 < media -> rec_final 3.2 -> REPROVADO
        $seLower = $this->createStudentEnrollment($classroomId, 'aluno_rec_menor_que_media', self::STAGE_MAJOR_6_ANO);
        $this->insertGrade($seLower['enrollmentId'], self::DISCIPLINE_MATEMATICA, $m1Common, 5.0);
        $this->insertGrade($seLower['enrollmentId'], self::DISCIPLINE_MATEMATICA, $m1Rec, 2.0);
        $this->insertGrade($seLower['enrollmentId'], self::DISCIPLINE_MATEMATICA, $m2Common, 4.0);
        $this->insertGrade($seLower['enrollmentId'], self::DISCIPLINE_MATEMATICA, $rfModality, 2.0);
        $students['aluno_rec_menor_que_media'] = $seLower['enrollmentId'];

        return [
            'key' => '19_edge_recovery_higher_and_lower',
            'flow' => 'calculate_final_media',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => $students,
        ];
    }

    /**
     * Passo 2.6: Aluno transferido (status=2), inativo/cancelado (status=3) e com unidades incompletas.
     *
     * @return array<string, mixed>
     */
    private function buildEdgeEnrollmentStatusesAndIncomplete(): array
    {
        $classroomId = $this->createClassroom('GM-20 Edge Statuses', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule($classroomId, self::STAGE_MAJOR_6_ANO, 'Edge Statuses', 'Média', 6.0, 5.0, 0);
        $modalities = $this->createSimpleUnities($ruleId, self::STAGE_MAJOR_6_ANO, 2);
        $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        // Transferido (status = 2): entra em activeStudentEnrollments, mas !isEnrollmentStatusAllowed
        $seTransf = $this->createStudentEnrollment($classroomId, 'aluno_transferido', self::STAGE_MAJOR_6_ANO, 2);
        $this->insertGrade($seTransf['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[0], 8.0);
        $this->insertGrade($seTransf['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[1], 8.0);

        // Cancelado/inativo (status = 3): fora de activeStudentEnrollments; exercitado via ChageStudentStatusByGradeUsecase
        $seInactive = $this->createStudentEnrollment($classroomId, 'aluno_inativo_cancelado', self::STAGE_MAJOR_6_ANO, 3);
        $this->db->createCommand()->insert('grade_results', [
            'enrollment_fk' => $seInactive['enrollmentId'],
            'discipline_fk' => self::DISCIPLINE_MATEMATICA,
            'grade_1' => 8.0,
            'grade_2' => 8.0,
            'final_media' => 8.0,
        ]);

        // Unidades incompletas (grade_2 = null) em turma separada para nao ser sobrescrito por CalculateNumericGradeUsecase
        $incompleteClassroomId = $this->createClassroom('GM-20b Edge Incomplete', self::STAGE_MAJOR_6_ANO);
        $seIncomplete = $this->createStudentEnrollment($incompleteClassroomId, 'aluno_unidades_incompletas', self::STAGE_MAJOR_6_ANO, 1);
        $this->db->createCommand()->insert('grade_results', [
            'enrollment_fk' => $seIncomplete['enrollmentId'],
            'discipline_fk' => self::DISCIPLINE_MATEMATICA,
            'grade_1' => 8.0,
            'grade_2' => null,
            'final_media' => 8.0,
        ]);

        return [
            'key' => '20_edge_enrollment_statuses_and_incomplete',
            'flow' => 'statuses_and_incomplete',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'ruleId' => $ruleId,
            'numUnities' => 2,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'transferredStudent' => ['key' => 'aluno_transferido', 'enrollmentId' => $seTransf['enrollmentId']],
            'directStatusStudents' => [
                'aluno_inativo_cancelado' => $seInactive['enrollmentId'],
                'aluno_unidades_incompletas' => $seIncomplete['enrollmentId'],
            ],
        ];
    }

    /**
     * Passo 2.7: Regra com has_final_recovery = 1 e SEM unidade RF.
     *
     * @return array<string, mixed>
     */
    private function buildEdgeFinalRecoveryWithoutRfUnity(): array
    {
        $classroomId = $this->createClassroom('GM-21 Edge RF Sem Unidade', self::STAGE_MAJOR_6_ANO);
        $ruleId = $this->createGradeRule(
            $classroomId,
            self::STAGE_MAJOR_6_ANO,
            'Edge RF Sem Unidade',
            'Média',
            6.0,
            5.0,
            1
        );
        $modalities = $this->createSimpleUnities($ruleId, self::STAGE_MAJOR_6_ANO, 2);
        $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        $se = $this->createStudentEnrollment($classroomId, 'aluno_sem_unidade_rf', self::STAGE_MAJOR_6_ANO);
        $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[0], 4.0);
        $this->insertGrade($se['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[1], 5.0);

        return [
            'key' => '21_edge_final_recovery_without_rf_unity',
            'flow' => 'calculate_final_media',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_6_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'students' => ['aluno_sem_unidade_rf' => $se['enrollmentId']],
        ];
    }

    /**
     * Passo 3a: Fluxo DefaultController::actionClassClosure (Fundamental Menor + curricular_matrix + is_closed).
     *
     * @return array<string, mixed>
     */
    private function buildFlowClassClosure(): array
    {
        $classroomId = $this->createClassroom('GM-22 Flow ClassClosure', self::STAGE_MINOR_1_ANO);
        $ruleId = $this->createGradeRule(
            $classroomId,
            self::STAGE_MINOR_1_ANO,
            'Flow ClassClosure',
            'Média',
            6.0,
            5.0,
            0
        );
        $modalities = $this->createSimpleUnities($ruleId, self::STAGE_MINOR_1_ANO, 2);

        $this->db->createCommand()->insert('curricular_matrix', [
            'stage_fk' => self::STAGE_MINOR_1_ANO,
            'discipline_fk' => self::DISCIPLINE_MATEMATICA,
            'workload' => 80.0,
            'credits' => 4,
            'school_year' => self::SCHOOL_YEAR,
        ]);
        $this->db->createCommand()->insert('curricular_matrix', [
            'stage_fk' => self::STAGE_MINOR_1_ANO,
            'discipline_fk' => self::DISCIPLINE_PORTUGUES,
            'workload' => 80.0,
            'credits' => 4,
            'school_year' => self::SCHOOL_YEAR,
        ]);

        // Fundamental Menor usa totalStudentEnrolmentFrequency() (dias distintos)
        $this->createSchedules($classroomId, self::DISCIPLINE_MATEMATICA, 4);

        $seAprovado = $this->createStudentEnrollment($classroomId, 'aluno_aprovado_todas', self::STAGE_MINOR_1_ANO);
        $this->insertGrade($seAprovado['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[0], 8.0);
        $this->insertGrade($seAprovado['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[1], 7.0);
        $this->insertGrade($seAprovado['enrollmentId'], self::DISCIPLINE_PORTUGUES, $modalities[0], 9.0);
        $this->insertGrade($seAprovado['enrollmentId'], self::DISCIPLINE_PORTUGUES, $modalities[1], 8.0);

        // Aprovado em Portugues, reprovado em Matematica -> matricula vira status 8 (REPROVADO)
        $seReprovadoUma = $this->createStudentEnrollment($classroomId, 'aluno_reprovado_uma_disciplina', self::STAGE_MINOR_1_ANO);
        $this->insertGrade($seReprovadoUma['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[0], 3.0);
        $this->insertGrade($seReprovadoUma['enrollmentId'], self::DISCIPLINE_MATEMATICA, $modalities[1], 4.0);
        $this->insertGrade($seReprovadoUma['enrollmentId'], self::DISCIPLINE_PORTUGUES, $modalities[0], 9.0);
        $this->insertGrade($seReprovadoUma['enrollmentId'], self::DISCIPLINE_PORTUGUES, $modalities[1], 8.0);

        return [
            'key' => '22_flow_class_closure',
            'flow' => 'class_closure',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MINOR_1_ANO,
            'disciplines' => [
                'matematica' => self::DISCIPLINE_MATEMATICA,
                'portugues' => self::DISCIPLINE_PORTUGUES,
            ],
            'students' => [
                'aluno_aprovado_todas' => $seAprovado['enrollmentId'],
                'aluno_reprovado_uma_disciplina' => $seReprovadoUma['enrollmentId'],
            ],
        ];
    }

    /**
     * Passo 3b: Fluxo DefaultController::actionSaveGradesRelease (L307-415).
     * Usa etapa 20 (7o Ano) com grade_rules.edcenso_stage_vs_modality_fk preenchido (L322-324)
     * e grava o bug de $frequency passado na posicao de $stage (L386-391).
     *
     * @return array<string, mixed>
     */
    private function buildFlowSaveGradesRelease(): array
    {
        $classroomId = $this->createClassroom('GM-23 Flow SaveGradesRelease', self::STAGE_MAJOR_7_ANO);
        $ruleId = $this->createGradeRule(
            $classroomId,
            self::STAGE_MAJOR_7_ANO,
            'Flow SaveGradesRelease',
            'Média',
            6.0,
            5.0,
            0,
            'N',
            0,
            true
        );
        $this->createSimpleUnities($ruleId, self::STAGE_MAJOR_7_ANO, 2);

        // 20% de frequencia (8 faltas em 10 aulas): bug de L386-391 ignora frequencia -> APROVADO
        $seLowFreq = $this->createStudentEnrollment($classroomId, 'aluno_freq_baixa_ignorada', self::STAGE_MAJOR_7_ANO);
        // Unidade 2 vazia: hasAllValues = false -> situation = MATRICULADO, final_media = null
        $seIncomplete = $this->createStudentEnrollment($classroomId, 'aluno_notas_incompletas', self::STAGE_MAJOR_7_ANO);
        // Reprovado por nota (media 4.5 < 6.0) -> REPROVADO
        $seLowGrade = $this->createStudentEnrollment($classroomId, 'aluno_reprovado_nota', self::STAGE_MAJOR_7_ANO);

        $payload = [
            'classroom' => $classroomId,
            'discipline' => self::DISCIPLINE_MATEMATICA,
            'rule' => 'N',
            'students' => array_values([
                [
                    'enrollmentId' => $seLowFreq['enrollmentId'],
                    'recFinal' => null,
                    'finalConcept' => null,
                    'grades' => [
                        ['value' => 8.0, 'faults' => 4, 'givenClasses' => 5],
                        ['value' => 8.0, 'faults' => 4, 'givenClasses' => 5],
                    ],
                ],
                [
                    'enrollmentId' => $seIncomplete['enrollmentId'],
                    'recFinal' => null,
                    'finalConcept' => null,
                    'grades' => [
                        ['value' => 8.0, 'faults' => 0, 'givenClasses' => 5],
                        ['value' => '', 'faults' => 0, 'givenClasses' => 5],
                    ],
                ],
                [
                    'enrollmentId' => $seLowGrade['enrollmentId'],
                    'recFinal' => null,
                    'finalConcept' => null,
                    'grades' => [
                        ['value' => 4.0, 'faults' => 0, 'givenClasses' => 5],
                        ['value' => 5.0, 'faults' => 0, 'givenClasses' => 5],
                    ],
                ],
            ]),
        ];

        return [
            'key' => '23_flow_save_grades_release',
            'flow' => 'save_grades_release',
            'classroomId' => $classroomId,
            'stageId' => self::STAGE_MAJOR_7_ANO,
            'disciplines' => ['matematica' => self::DISCIPLINE_MATEMATICA],
            'payload' => $payload,
            'students' => [
                'aluno_freq_baixa_ignorada' => $seLowFreq['enrollmentId'],
                'aluno_notas_incompletas' => $seIncomplete['enrollmentId'],
                'aluno_reprovado_nota' => $seLowGrade['enrollmentId'],
            ],
        ];
    }
}
