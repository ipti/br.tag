<?php

declare(strict_types=1);

namespace Tag\Tests\Support\Builders;

use CDbConnection;
use Faker\Generator;
use RuntimeException;

use function array_map;
use function array_slice;
use function json_encode;
use function sprintf;

use const JSON_THROW_ON_ERROR;

/**
 * Builder deterministico do dataset anonimizado dos golden masters do modulo `classroom` (R4-CLASSROOM-05).
 *
 * Base reutilizavel pelos cards R4-CLASSROOM-06 a 09: `seedBase()` semeia escola, usuario, calendario, professores,
 * regras de avaliacao e matriz curricular sinteticos; `createClassroom()` insere uma turma ja pronta (para atualizar,
 * excluir, lotes e consultas); `buildCreateScenarios()` monta so os cenarios de criacao.
 *
 * Usa Faker pt_BR com semente fixa. Nenhum dado real entra no dataset; todas as insercoes ocorrem na transacao aberta
 * pelo IntegrationTestCase e sao desfeitas no tearDown().
 */
final class ClassroomGoldenMasterDatasetBuilder
{
    public const int SEED = 20260402;
    public const int SCHOOL_YEAR = 2026;
    public const string SCHOOL_INEP_ID = '99000002';

    /** Etapas de referencia em edcenso_stage_vs_modality. */
    public const int STAGE_CRECHE = 1;
    public const int STAGE_PRE_ESCOLA = 2;
    public const int STAGE_UNIFICADA = 3;
    public const int STAGE_EF_1_ANO = 14;
    public const int STAGE_EF_6_ANO = 19;
    public const int STAGE_EF_MULTI = 22;
    public const int STAGE_EJA_PROJOVEM = 65;

    /** Componentes de referencia em edcenso_discipline. */
    public const int DISCIPLINE_MATEMATICA = 3;
    public const int DISCIPLINE_PORTUGUES = 6;
    public const int DISCIPLINE_ARTES = 10;
    /** Sem linha na matriz curricular de teste: serve ao cenario "componente sem matriz". */
    public const int DISCIPLINE_SEM_MATRIZ = 13;

    /** Atividades complementares de referencia (edcenso_complementary_activity_type). */
    public const array COMPLEMENTARY_ACTIVITIES = [10101, 10102, 10103, 10999, 11001, 11002];

    /**
     * Chaves de `$_POST['disciplines']` na ordem das 26 colunas `discipline_*` (ids de edcenso_discipline lidos por
     * `DefaultController::setDisciplines`).
     */
    public const array DISCIPLINE_KEYS = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 16, 17, 20, 21, 23, 25, 26, 27, 28, 29, 30, 99];

    private readonly Generator $faker;

    private ?int $userId = null;
    private ?int $calendarId = null;

    /** @var array<string, int> professor-A... => id */
    private array $instructorIds = [];

    /** @var array<string, int> regra-1... => id */
    private array $gradeRuleIds = [];

    /** @var array<int, string> id => rotulo (instructor, gradeRule, calendar, user) */
    private array $labels = [
        'instructor' => [],
        'gradeRule' => [],
        'calendar' => [],
        'user' => [],
    ];

    public function __construct(private readonly CDbConnection $db)
    {
        $this->faker = FakerFactory::create(self::SEED);
    }

    /**
     * Semeia a base e devolve o dataset de criacao pronto para o runner.
     *
     * @return array{
     *     schoolInepId: string,
     *     schoolYear: int,
     *     userId: int,
     *     labels: array<string, array<int, string>>,
     *     scenarios: list<array<string, mixed>>
     * }
     */
    public function buildCreateDataset(): array
    {
        $base = $this->seedBase();

        return [
            'schoolInepId' => $base['schoolInepId'],
            'schoolYear' => $base['schoolYear'],
            'userId' => $base['userId'],
            'labels' => $base['labels'],
            'scenarios' => $this->buildCreateScenarios(),
        ];
    }

    /**
     * Escola, usuario (dono do registro de log), calendario, tres professores, duas regras de avaliacao e a matriz
     * curricular da etapa EF 1o ano (matematica, portugues e artes).
     *
     * @return array{
     *     schoolInepId: string,
     *     schoolYear: int,
     *     userId: int,
     *     calendarId: int,
     *     instructorIds: array<string, int>,
     *     gradeRuleIds: array<string, int>,
     *     labels: array<string, array<int, string>>
     * }
     */
    public function seedBase(): array
    {
        $this->seedClassroomStatus();
        $this->seedSchool();
        $this->seedUser();
        $this->seedCalendar();
        $this->seedInstructors();
        $this->seedGradeRules();
        $this->seedCurricularMatrix();

        return [
            'schoolInepId' => self::SCHOOL_INEP_ID,
            'schoolYear' => self::SCHOOL_YEAR,
            'userId' => (int) $this->userId,
            'calendarId' => (int) $this->calendarId,
            'instructorIds' => $this->instructorIds,
            'gradeRuleIds' => $this->gradeRuleIds,
            'labels' => $this->labels,
        ];
    }

    /**
     * Insere uma turma ja gravada (para os cards de atualizar, excluir, lotes e consultas).
     *
     * @param array<string, mixed> $overrides colunas de `classroom` que substituem o padrao
     */
    public function createClassroom(string $name, int $stageId, array $overrides = []): int
    {
        $row = [
            'school_inep_fk' => self::SCHOOL_INEP_ID,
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
            'calendar_fk' => $this->calendarId,
        ];

        $this->db->createCommand()->insert('classroom', $overrides + $row);

        return (int) $this->db->getLastInsertID();
    }

    /**
     * Os cenarios (a) a (i) do card. Cada cenario e uma turma com nome proprio e o `$_POST` que o formulario enviaria.
     * Depende de `seedBase()` ja executado.
     *
     * @return list<array<string, mixed>>
     */
    public function buildCreateScenarios(): array
    {
        $a = $this->instructorIds['professor-A'];
        $b = $this->instructorIds['professor-B'];
        $c = $this->instructorIds['professor-C'];
        $rule1 = $this->gradeRuleIds['regra-1'];
        $rule2 = $this->gradeRuleIds['regra-2'];

        $scenarios = [];

        // (a) etapa regular com disciplinas, regente e nao regente, regra de avaliacao. A escola postada e descartada (SEC-2).
        $scenarios[] = $this->scenario(
            'a-regular',
            'Etapa regular: disciplinas 0/1/2 e null (vira 0), um regente e um nao regente, regra de avaliacao; escola postada descartada (SEC-2)',
            'Turma GM A Regular',
            self::STAGE_EF_1_ANO,
            ['schooling' => 1, 'school_inep_fk' => '12345678'],
            $this->disciplines(['3' => 2, '6' => 1, '10' => 0, '5' => null, '99' => 1]),
            [
                $this->teacher($a, 1, 1, 1, [self::DISCIPLINE_MATEMATICA, self::DISCIPLINE_PORTUGUES]),
                $this->teacher($b, 1, 2, 0, [self::DISCIPLINE_ARTES]),
            ],
            $rule1
        );

        // (b) etapas 1, 2, 3 e 65. A regra de setDisciplines (todas nulas) NAO vale na criacao: a action chama
        // setDisciplines antes de atribuir etapa e atendimento, entao `$putNull` e sempre falso (defeito conhecido).
        foreach ([self::STAGE_CRECHE, self::STAGE_PRE_ESCOLA, self::STAGE_UNIFICADA, self::STAGE_EJA_PROJOVEM] as $stage) {
            $scenarios[] = $this->scenario(
                sprintf('b-etapa-%02d', $stage),
                sprintf('Etapa %d: setDisciplines roda antes de a etapa ser atribuida e grava 0/1/2, nao null (defeito de ordem; o update nulifica)', $stage),
                sprintf('Turma GM B Etapa %02d', $stage),
                $stage,
                ['schooling' => 1],
                $this->disciplines(['3' => 2, '6' => 1, '10' => 1]),
                [],
                $rule1
            );
        }

        // (c) AEE: atendimento 5; as disciplinas nao ficam nulas pelo mesmo defeito de ordem do cenario (b).
        $scenarios[] = $this->scenario(
            'c-aee',
            'AEE marcado: assistance_type 5; discipline_* gravadas 0/1/2 (setDisciplines roda antes do atendimento ser definido)',
            'Turma GM C AEE',
            self::STAGE_EF_1_ANO,
            ['aee' => 1],
            $this->disciplines(['3' => 1]),
            [],
            $rule1
        );

        // (d) atividade complementar com 1, 2 e 6 tipos: atendimento 4 e o array distribuido nas colunas 1 a 6
        // (as discipline_* tambem nao ficam nulas aqui, pelo defeito de ordem do cenario (b)).
        foreach ([1, 2, 6] as $count) {
            $scenarios[] = $this->scenario(
                sprintf('d-complementar-%d-tipos', $count),
                sprintf('Atividade complementar com %d tipo(s): assistance_type 4 e complementary_activity_type_1..%d', $count, $count),
                sprintf('Turma GM D Complementar %d', $count),
                self::STAGE_EF_1_ANO,
                ['complementary_activity' => 1, 'complementary_activity_type_1' => array_map('strval', array_slice(self::COMPLEMENTARY_ACTIVITIES, 0, $count))],
                $this->disciplines([]),
                [],
                $rule1
            );
        }

        // (e) nenhum tipo de atendimento: defineAssistanceType devolve null e a coluna NOT NULL cai no padrao do banco.
        $scenarios[] = $this->scenario(
            'e-sem-atendimento',
            'Nenhum tipo de atendimento marcado: defineAssistanceType devolve null',
            'Turma GM E Sem Atendimento',
            self::STAGE_EF_1_ANO,
            [],
            $this->disciplines(['3' => 1]),
            [],
            $rule1
        );

        // (f) sem dia da semana: nada e salvo e o erro cai em week_days_sunday.
        $scenarios[] = $this->scenario(
            'f-sem-dia-da-semana',
            'Sem dia da semana: nada gravado, erro em week_days_sunday',
            'Turma GM F Sem Dia',
            self::STAGE_EF_1_ANO,
            [
                'schooling' => 1,
                'week_days_monday' => 0,
                'week_days_tuesday' => 0,
                'week_days_wednesday' => 0,
                'week_days_thursday' => 0,
                'week_days_friday' => 0,
            ],
            $this->disciplines([]),
            [$this->teacher($a, 1, 1, 1, [self::DISCIPLINE_MATEMATICA])],
            $rule1
        );

        // (g) componente sem matriz curricular: `$curricularMatrix->id` sobre null.
        $scenarios[] = $this->scenario(
            'g-componente-sem-matriz',
            'Professor com componente sem matriz curricular: ->id sobre null, vinculo gravado e TeachingMatrixes recusado',
            'Turma GM G Sem Matriz',
            self::STAGE_EF_1_ANO,
            ['schooling' => 1],
            $this->disciplines([]),
            [$this->teacher($c, 1, 1, 1, [self::DISCIPLINE_SEM_MATRIZ])],
            $rule1
        );

        // (h) vinculo de professor invalido (funcao nula): a turma ja foi gravada e a pagina reaparece sem redirect.
        $scenarios[] = $this->scenario(
            'h-vinculo-invalido',
            'Vinculo de professor invalido (Role nulo): turma gravada sem transacao, sem redirect',
            'Turma GM H Vinculo Invalido',
            self::STAGE_EF_1_ANO,
            ['schooling' => 1],
            $this->disciplines([]),
            [
                $this->teacher($a, 1, 1, 1, [self::DISCIPLINE_MATEMATICA]),
                $this->teacher($b, null, 1, 0, [self::DISCIPLINE_ARTES]),
            ],
            $rule1
        );

        // (i) multietapa: so a regra principal (as regras por etapa vem das matriculas, que nao existem na criacao).
        $scenarios[] = $this->scenario(
            'i-multietapa',
            'Turma multietapa: regras por etapa postadas sao ignoradas, so a regra principal e gravada',
            'Turma GM I Multietapa',
            self::STAGE_EF_MULTI,
            ['schooling' => 1],
            $this->disciplines(['3' => 1]),
            [],
            $rule1,
            [
                'grade_rules_' . self::STAGE_EF_1_ANO => $rule2,
                'grade_rules_' . self::STAGE_EF_6_ANO => $rule2,
            ]
        );

        return $scenarios;
    }

    /**
     * @param array<string, mixed> $classroomFields campos de `$_POST['Classroom']` alem do padrao
     * @param list<array<string, mixed>> $teachers
     * @param array<string, int> $extraPost
     * @return array<string, mixed>
     */
    private function scenario(
        string $key,
        string $rule,
        string $name,
        int $stageId,
        array $classroomFields,
        string $disciplinesJson,
        array $teachers,
        int $gradeRuleId,
        array $extraPost = []
    ): array {
        $classroom = $classroomFields + [
            'name' => $name,
            'edcenso_stage_vs_modality_fk' => (string) $stageId,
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
            'school_year' => self::SCHOOL_YEAR,
            'pedagogical_mediation_type' => 1,
            'modality' => 1,
        ];

        return [
            'key' => $key,
            'rule' => $rule,
            'className' => $name,
            'post' => [
                'Classroom' => $classroom,
                'calendar_fk' => (string) $this->calendarId,
                'grade_rules' => (string) $gradeRuleId,
                'disciplines' => $disciplinesJson,
                'teachingData' => json_encode($teachers, JSON_THROW_ON_ERROR),
                'events' => '',
            ] + $extraPost,
        ];
    }

    /**
     * Os 26 componentes do formulario: o que nao for informado vai como null (o controller grava 0).
     *
     * @param array<string, int|null> $values chave (id da disciplina) => valor 0, 1 ou 2
     */
    private function disciplines(array $values): string
    {
        $all = [];
        foreach (self::DISCIPLINE_KEYS as $key) {
            $all[(string) $key] = $values[(string) $key] ?? null;
        }

        return json_encode($all, JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<int> $disciplines
     * @return array<string, mixed>
     */
    private function teacher(int $instructorId, ?int $role, int $contractType, int $regent, array $disciplines): array
    {
        return [
            'Instructor' => $instructorId,
            'Role' => $role,
            'ContractType' => $contractType,
            'RegentTeacher' => $regent,
            'Disciplines' => $disciplines,
        ];
    }

    /** `classroom.classroom_status` tem padrao 2 e FK para `classroom_status`: a linha ATIVA precisa existir. */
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
            'name' => 'Escola Sintetica Golden Master Turmas',
            'cep' => '49000000',
            'address' => 'Rua Sintetica, 200',
            'edcenso_uf_fk' => $ufId,
            'edcenso_city_fk' => (int) $district['edcenso_city_fk'],
            'edcenso_district_fk' => (int) $district['id'],
            'administrative_dependence' => 3,
            'location' => 1,
        ]);
    }

    private function seedUser(): void
    {
        $this->db->createCommand()->insert('users', [
            'name' => 'Usuario Sintetico Golden Master',
            'username' => 'gm.classroom',
            'active' => 1,
        ]);
        $this->userId = (int) $this->db->getLastInsertID();
        $this->labels['user'][$this->userId] = 'usuario-A';
    }

    private function seedCalendar(): void
    {
        $this->db->createCommand()->insert('calendar', [
            'title' => 'Calendario GM 2026',
            'start_date' => '2026-02-02',
            'end_date' => '2026-12-18',
            'school_year' => self::SCHOOL_YEAR,
        ]);
        $this->calendarId = (int) $this->db->getLastInsertID();
        $this->labels['calendar'][$this->calendarId] = 'calendario-1';
    }

    private function seedInstructors(): void
    {
        $nationId = (int) ($this->db->createCommand('SELECT id FROM edcenso_nation WHERE id = 76')->queryScalar()
            ?: $this->db->createCommand('SELECT id FROM edcenso_nation LIMIT 1')->queryScalar());

        foreach (['professor-A', 'professor-B', 'professor-C'] as $label) {
            $this->db->createCommand()->insert('instructor_identification', [
                'school_inep_id_fk' => self::SCHOOL_INEP_ID,
                'name' => $this->faker->name(),
                'birthday_date' => '01/01/1980',
                'sex' => 1,
                'color_race' => 0,
                'nationality' => 1,
                'edcenso_nation_fk' => $nationId,
                'deficiency' => 0,
            ]);
            $id = (int) $this->db->getLastInsertID();
            $this->instructorIds[$label] = $id;
            $this->labels['instructor'][$id] = $label;
        }
    }

    private function seedGradeRules(): void
    {
        $calculationId = (int) $this->db->createCommand('SELECT id FROM grade_calculation ORDER BY id LIMIT 1')->queryScalar();
        if ($calculationId === 0) {
            throw new RuntimeException('Tabela de referencia grade_calculation esta vazia.');
        }

        foreach (['regra-1' => self::STAGE_EF_1_ANO, 'regra-2' => self::STAGE_EF_6_ANO] as $label => $stageId) {
            $this->db->createCommand()->insert('grade_rules', [
                'name' => 'Regra sintetica ' . $label,
                'approvation_media' => 6.0,
                'final_recover_media' => 5.0,
                'grade_calculation_fk' => $calculationId,
                'has_final_recovery' => 0,
                'has_partial_recovery' => 0,
                'rule_type' => 'N',
                'school_year' => self::SCHOOL_YEAR,
            ]);
            $id = (int) $this->db->getLastInsertID();
            $this->db->createCommand()->insert('grade_rules_vs_edcenso_stage_vs_modality', [
                'edcenso_stage_vs_modality_fk' => $stageId,
                'grade_rules_fk' => $id,
            ]);
            $this->gradeRuleIds[$label] = $id;
            $this->labels['gradeRule'][$id] = $label;
        }
    }

    private function seedCurricularMatrix(): void
    {
        $existing = (int) $this->db->createCommand(
            'SELECT COUNT(*) FROM curricular_matrix WHERE stage_fk = :stage AND school_year = :year'
        )->queryScalar([':stage' => self::STAGE_EF_1_ANO, ':year' => self::SCHOOL_YEAR]);
        if ($existing !== 0) {
            throw new RuntimeException(sprintf(
                'curricular_matrix ja tem %d linha(s) da etapa %d em %d: o cenario "componente sem matriz" ficaria ambiguo.',
                $existing,
                self::STAGE_EF_1_ANO,
                self::SCHOOL_YEAR
            ));
        }

        foreach ([self::DISCIPLINE_MATEMATICA, self::DISCIPLINE_PORTUGUES, self::DISCIPLINE_ARTES] as $discipline) {
            $this->db->createCommand()->insert('curricular_matrix', [
                'stage_fk' => self::STAGE_EF_1_ANO,
                'discipline_fk' => $discipline,
                'workload' => 200,
                'credits' => 5,
                'school_year' => self::SCHOOL_YEAR,
            ]);
        }
    }
}
