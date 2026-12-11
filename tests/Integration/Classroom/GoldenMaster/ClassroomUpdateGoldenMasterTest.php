<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\GoldenMaster;

use Tag\Tests\Support\Builders\ClassroomGoldenMasterDatasetBuilder as Builder;
use Tag\Tests\Support\Builders\FakerFactory;

use function array_keys;
use function array_map;
use function array_slice;
use function count;
use function json_encode;
use function preg_match;
use function sprintf;
use function substr;

use const JSON_THROW_ON_ERROR;

/**
 * Golden master de `actionUpdate` do modulo `classroom` (R4-CLASSROOM-06).
 *
 * Grava e verifica o comportamento ATUAL da atualizacao de turma (depois do SEC-2: o `school_inep_fk` do POST e
 * descartado e o JSON de `disciplines`/`teachingData` e validado com 400 antes do delete dos vinculos), inclusive o que
 * parece defeito: os vinculos de professor sao apagados ANTES de validar, nada roda em transacao, a comparacao da regra
 * de nota e frouxa (`!=` entre id e texto do POST), o `->id` sobre `null` quando falta matriz curricular e os modelos
 * antigos que sobram no array (`$modelTeachingData`) sao "salvos" de novo depois de apagados.
 *
 * Os dados sao sinteticos (semente fixa 20260403) e isolados na transacao do `IntegrationTestCase`. O snapshot nao tem
 * ids do banco nem timestamps. Regravar exige `GM_UPDATE=1` e aprovacao humana registrada no card.
 *
 * Ambiente: o MySQL de teste roda com `sql_mode=''` (como o CI).
 */
final class ClassroomUpdateGoldenMasterTest extends ClassroomGoldenMasterTestCase
{
    private const string SNAPSHOT_RELATIVE_PATH = 'tests/_data/classroom-golden-master/update.snapshot.json';

    private const int SEED = 20260403;

    /** Os sete cenarios do card, pela letra (prefixo da chave no snapshot). */
    private const array EXPECTED_SCENARIO_LETTERS = ['a', 'b', 'c', 'd', 'e', 'f', 'g'];

    /** @var array<string, array<int, string>> */
    private array $labels = [];

    private int $calendarId = 0;
    private int $secondCalendarId = 0;

    /** @var array<string, int> */
    private array $instructorIds = [];

    /** @var array<string, int> */
    private array $gradeRuleIds = [];

    private int $studentSequence = 0;

    public function testLegacyUpdateClassroomMatchesGoldenMasterSnapshot(): void
    {
        $scenarios = $this->buildScenarios();

        $runner = new LegacyUpdateClassroomRunner(Builder::SCHOOL_INEP_ID, $this->labels);
        $actual = $runner->runAll($scenarios);

        $letters = [];
        foreach (array_keys($actual) as $key) {
            $letters[substr($key, 0, 1)] = true;
            self::assertSame(1, preg_match('/^[a-g]\d?-[a-z0-9-]+$/', $key), 'Chave de cenario fora do padrao: ' . $key);
        }
        self::assertSame(self::EXPECTED_SCENARIO_LETTERS, array_keys($letters), 'Os sete cenarios (a a g) precisam estar no snapshot.');
        self::assertCount(count($scenarios), $actual, 'Cada cenario precisa ter uma chave propria.');

        $this->assertMatchesSnapshot(
            self::SNAPSHOT_RELATIVE_PATH,
            $actual,
            'Divergencia no golden master de atualizar turma! Nao regrave o snapshot sem aprovacao humana no card.'
        );
    }

    // ------------------------------------------------------------------
    // Comportamento ESPERADO dos defeitos achados (o snapshot acima mantem o comportamento atual).
    // Nao corrigimos: so registramos, com a issue sugerida, para o card que corrigir.
    // ------------------------------------------------------------------

    public function testUpdateShouldKeepTeacherLinksWhenClassroomIsNotSaved(): void
    {
        // Cenarios (f) e (g): actionUpdate apaga os vinculos de professor (`$td->delete()`) antes de validar a turma e
        // nao usa transacao. Se a turma nao valida (sem dia da semana) ou um vinculo novo e invalido, a pagina reaparece
        // sem redirecionar e os vinculos antigos ja se foram.
        // Esperado: tudo ou nada, numa transacao; so apagar depois de validar tudo.
        $this->markTestIncomplete('Bug: issue sugerida "classroom: atualizar turma apaga os vinculos de professor antes de validar e os perde quando a turma ou um vinculo e invalido (sem transacao)".');
    }

    public function testUpdateShouldCompareGradeRuleByValueNotLoosely(): void
    {
        // Cenarios (c) e (d): `$oldGradeRuleFk != $_POST['grade_rules']` compara o id lido do banco com o texto do POST
        // com `!=` frouxo e so olha a PRIMEIRA linha de classroom_vs_grade_rules (a das etapas da multietapa nao entra).
        // Esperado: comparar o conjunto de regras normalizado (int) e registrar o log so quando de fato mudar.
        $this->markTestIncomplete('Bug: issue sugerida "classroom: log classroom_grade_rules usa != frouxo entre id e texto do POST e ignora a regra por etapa da turma multietapa".');
    }

    public function testUpdateShouldRejectTeacherComponentWithoutCurricularMatrix(): void
    {
        // Cenario (e3): `$curricularMatrix->id` sobre `null` (warning "Attempt to read property id on null") e o
        // TeachingMatrixes recusado em silencio (`save()` sem checar), mas o flash de sucesso e o log saem do mesmo jeito.
        // Esperado: erro de validacao claro para o componente sem matriz e nada gravado.
        $this->markTestIncomplete('Bug: issue sugerida "classroom: atualizar turma com componente sem matriz curricular le ->id de null e responde sucesso".');
    }

    public function testUpdateShouldNotResaveDeletedTeacherLinks(): void
    {
        // Cenarios (e1) e (e2): `$modelTeachingData` carrega os vinculos antigos, que a action apaga; os indices que o
        // POST nao sobrescreve continuam no array e o laco de gravacao os "salva" de novo e le `$td->disciplines`
        // (propriedade nula: warning "foreach() argument must be of type array|object, null given").
        // Esperado: o laco de gravacao percorrer so os vinculos novos.
        $this->markTestIncomplete('Bug: issue sugerida "classroom: atualizar turma com menos professores re-salva os modelos antigos ja apagados e emite warning de foreach sobre null".');
    }

    // ------------------------------------------------------------------
    // Dataset
    // ------------------------------------------------------------------

    /**
     * @return list<array<string, mixed>>
     */
    private function buildScenarios(): array
    {
        $builder = new Builder($this->db());
        $base = $builder->seedBase();
        $this->openSession($base['schoolInepId'], $base['userId'], $base['schoolYear']);

        $this->labels = $base['labels'];
        $this->calendarId = $base['calendarId'];
        $this->instructorIds = $base['instructorIds'];
        $this->gradeRuleIds = $base['gradeRuleIds'];
        $this->labels['student'] = [];
        $this->labels['enrollment'] = [];

        $this->db()->createCommand()->insert('calendar', [
            'title' => 'Calendario GM 2026 B',
            'start_date' => '2026-02-09',
            'end_date' => '2026-12-11',
            'school_year' => Builder::SCHOOL_YEAR,
        ]);
        $this->secondCalendarId = (int) $this->db()->getLastInsertID();
        $this->labels['calendar'][$this->secondCalendarId] = 'calendario-2';

        $faker = FakerFactory::create(self::SEED);

        $a = $this->instructorIds['professor-A'];
        $b = $this->instructorIds['professor-B'];
        $c = $this->instructorIds['professor-C'];
        $rule1 = $this->gradeRuleIds['regra-1'];
        $rule2 = $this->gradeRuleIds['regra-2'];
        $stage = Builder::STAGE_EF_1_ANO;
        $math = Builder::DISCIPLINE_MATEMATICA;
        $port = Builder::DISCIPLINE_PORTUGUES;
        $arts = Builder::DISCIPLINE_ARTES;

        $scenarios = [];

        // (a) troca de nome e turno (e de horario); escola postada descartada (SEC-2); vinculo mantido e com `Inep`.
        $id = $this->classroom($builder, 'Turma GM A Original', $stage, $rule1, ['turn' => 'M', 'schooling' => 1]);
        $this->link($id, $a, 1, 1, 1, $stage, [$math]);
        $scenarios[] = $this->scenario(
            'a1-nome-e-turno',
            'Troca de nome, turno e horario; escola postada descartada (SEC-2); vinculo recriado com instructor_inep_id; so o log classroom U',
            $id,
            ['name' => 'Turma GM A Renomeada', 'turn' => 'T', 'initial_hour' => '13', 'final_hour' => '17', 'schooling' => 1, 'school_inep_fk' => '12345678'],
            $this->disciplines(['3' => 2, '6' => 1, '5' => null, '99' => 1]),
            [$this->teacher($a, 1, 1, 1, [$math, $port], '000000000001')],
            $rule1,
            $this->calendarId
        );

        // (a2) atividade complementar: atendimento 4, tipos distribuidos nas colunas 1 e 2 e disciplinas nulas.
        $id = $this->classroom($builder, 'Turma GM A Complementar', $stage, $rule1, ['schooling' => 1]);
        $scenarios[] = $this->scenario(
            'a2-atividade-complementar',
            'Atividade complementar com 2 tipos: assistance_type 4, complementary_activity_type_1..2 e discipline_* nulas (a ordem do update esta certa)',
            $id,
            ['complementary_activity' => 1, 'complementary_activity_type_1' => array_map('strval', array_slice(Builder::COMPLEMENTARY_ACTIVITIES, 0, 2))],
            $this->disciplines(['3' => 1]),
            [],
            $rule1,
            $this->calendarId
        );

        // (b) troca de calendario: log classroom_calendar alem do classroom U.
        $id = $this->classroom($builder, 'Turma GM B Calendario', $stage, $rule1, ['schooling' => 1]);
        $scenarios[] = $this->scenario(
            'b-troca-calendario',
            'Troca de calendario 1 para 2: log classroom_calendar e log classroom U',
            $id,
            ['schooling' => 1],
            $this->disciplines(['3' => 1]),
            [],
            $rule1,
            $this->secondCalendarId
        );

        // (c1) troca da regra de nota: log classroom_grade_rules.
        $id = $this->classroom($builder, 'Turma GM C Troca Regra', $stage, $rule1, ['schooling' => 1]);
        $scenarios[] = $this->scenario(
            'c1-troca-regra-de-nota',
            'Troca da regra de nota 1 para 2: log classroom_grade_rules (a comparacao e frouxa, id x texto do POST)',
            $id,
            ['schooling' => 1],
            $this->disciplines(['3' => 1]),
            [],
            $rule2,
            $this->calendarId
        );

        // (c2) mesma regra de nota: o `!=` frouxo entre o id do banco e o texto do POST nao registra log.
        $id = $this->classroom($builder, 'Turma GM C Mantem Regra', $stage, $rule1, ['schooling' => 1]);
        $scenarios[] = $this->scenario(
            'c2-mantem-regra-de-nota',
            'Mesma regra de nota (id x texto do POST): sem log classroom_grade_rules',
            $id,
            ['schooling' => 1],
            $this->disciplines(['3' => 1]),
            [],
            $rule1,
            $this->calendarId
        );

        // (d) multietapa com matriculas em duas etapas: regra por etapa vem de `grade_rules_<etapa>`.
        $id = $this->classroom($builder, 'Turma GM D Multietapa', Builder::STAGE_EF_MULTI, $rule1, ['schooling' => 1]);
        $this->enroll($faker, $id, Builder::STAGE_EF_1_ANO, 1, 1);
        $this->enroll($faker, $id, Builder::STAGE_EF_1_ANO, 2, 2);
        $this->enroll($faker, $id, Builder::STAGE_EF_6_ANO, 3, 1);
        $this->gradeRuleLink($id, $rule1);
        $this->gradeRuleLink($id, $rule1);
        $this->gradeRuleLink($id, $rule2);
        $scenarios[] = $this->scenario(
            'd-multietapa-com-matriculas',
            'Turma multietapa com matriculas nas etapas 14 e 19: uma regra de nota por etapa (grade_rules_14, grade_rules_19) alem da principal; modelEnrollments',
            $id,
            ['schooling' => 1],
            $this->disciplines(['3' => 1]),
            [],
            $rule1,
            $this->calendarId,
            ['grade_rules_' . Builder::STAGE_EF_1_ANO => (string) $rule2, 'grade_rules_' . Builder::STAGE_EF_6_ANO => (string) $rule1]
        );

        // (e1) professores substituidos: A e B saem, C entra; o indice 1 antigo sobra em $modelTeachingData.
        $id = $this->classroom($builder, 'Turma GM E Substituidos', $stage, $rule1, ['schooling' => 1]);
        $this->link($id, $a, 1, 1, 1, $stage, [$math]);
        $this->link($id, $b, 1, 2, 0, $stage, [$arts]);
        $scenarios[] = $this->scenario(
            'e1-professores-substituidos',
            'Professores A e B substituidos por C: vinculos antigos apagados e recriados; o modelo antigo que sobra no indice 1 e re-salvo (warning de foreach sobre null)',
            $id,
            ['schooling' => 1],
            $this->disciplines(['3' => 1]),
            [$this->teacher($c, 1, 1, 1, [$math, $port], '000000000003')],
            $rule1,
            $this->calendarId
        );

        // (e2) professores removidos: o POST vem sem vinculos.
        $id = $this->classroom($builder, 'Turma GM E Removidos', $stage, $rule1, ['schooling' => 1]);
        $this->link($id, $a, 1, 1, 1, $stage, [$math]);
        $this->link($id, $b, 1, 2, 0, $stage, [$arts]);
        $scenarios[] = $this->scenario(
            'e2-professores-removidos',
            'Todos os professores removidos: vinculos e atualizacao gravados; modelos apagados re-salvos (warnings)',
            $id,
            ['schooling' => 1],
            $this->disciplines(['3' => 1]),
            [],
            $rule1,
            $this->calendarId
        );

        // (e3) componente sem matriz curricular: `->id` sobre null.
        $id = $this->classroom($builder, 'Turma GM E Sem Matriz', $stage, $rule1, ['schooling' => 1]);
        $this->link($id, $a, 1, 1, 1, $stage, [$math]);
        $scenarios[] = $this->scenario(
            'e3-componente-sem-matriz',
            'Professor com componente sem matriz curricular: ->id sobre null, vinculo gravado e TeachingMatrixes recusado em silencio',
            $id,
            ['schooling' => 1],
            $this->disciplines(['3' => 1]),
            [$this->teacher($a, 1, 1, 1, [$math, Builder::DISCIPLINE_SEM_MATRIZ], '000000000001')],
            $rule1,
            $this->calendarId
        );

        // (f) sem dia da semana: nada e gravado, mas os vinculos antigos ja foram apagados.
        $id = $this->classroom($builder, 'Turma GM F Sem Dia', $stage, $rule1, ['schooling' => 1]);
        $this->link($id, $a, 1, 1, 1, $stage, [$math, $port]);
        $this->link($id, $b, 1, 2, 0, $stage, [$arts]);
        $scenarios[] = $this->scenario(
            'f-sem-dia-da-semana',
            'Sem dia da semana: turma intacta, erro em week_days_sunday, MAS os vinculos de professor ja foram apagados antes de validar (defeito de integridade)',
            $id,
            [
                'name' => 'Turma GM F Nome Novo',
                'schooling' => 1,
                'week_days_monday' => 0,
                'week_days_tuesday' => 0,
                'week_days_wednesday' => 0,
                'week_days_thursday' => 0,
                'week_days_friday' => 0,
            ],
            $this->disciplines(['3' => 1]),
            [$this->teacher($a, 1, 1, 1, [$math], '000000000001')],
            $rule2,
            $this->secondCalendarId
        );

        // (g) vinculo invalido depois da turma gravada: Role nulo no segundo professor.
        $id = $this->classroom($builder, 'Turma GM G Vinculo Invalido', $stage, $rule1, ['schooling' => 1]);
        $this->link($id, $a, 1, 1, 1, $stage, [$math]);
        $scenarios[] = $this->scenario(
            'g1-vinculo-invalido',
            'Vinculo novo invalido (Role nulo): turma e regra de nota ja gravadas (logs classroom_calendar e classroom_grade_rules), vinculos antigos apagados, sem flash nem log classroom U',
            $id,
            ['name' => 'Turma GM G Nome Novo', 'schooling' => 1],
            $this->disciplines(['3' => 1]),
            [
                $this->teacher($a, 1, 1, 1, [$math], '000000000001'),
                $this->teacher($b, null, 1, 0, [$arts], '000000000002'),
            ],
            $rule2,
            $this->secondCalendarId
        );

        // (g2) JSON de professores invalido: 400 antes de apagar qualquer vinculo (SEC-2).
        $id = $this->classroom($builder, 'Turma GM G Json Invalido', $stage, $rule1, ['schooling' => 1]);
        $this->link($id, $a, 1, 1, 1, $stage, [$math]);
        $invalid = $this->scenario(
            'g2-json-invalido',
            'teachingData com JSON invalido: HTTP 400 antes de apagar os vinculos; nada muda',
            $id,
            ['schooling' => 1],
            $this->disciplines(['3' => 1]),
            [],
            $rule1,
            $this->calendarId
        );
        $invalid['post']['teachingData'] = '{nao e json';
        $scenarios[] = $invalid;

        return $scenarios;
    }

    /**
     * Turma ja gravada (via `createClassroom` do builder) com a regra de nota principal ja vinculada.
     *
     * @param array<string, mixed> $overrides
     */
    private function classroom(Builder $builder, string $name, int $stageId, int $gradeRuleId, array $overrides = []): int
    {
        $id = $builder->createClassroom($name, $stageId, $overrides);
        if ($stageId !== Builder::STAGE_EF_MULTI) {
            $this->gradeRuleLink($id, $gradeRuleId);
        }

        return $id;
    }

    private function gradeRuleLink(int $classroomId, int $gradeRuleId): void
    {
        $this->db()->createCommand()->insert('classroom_vs_grade_rules', [
            'classroom_fk' => $classroomId,
            'grade_rules_fk' => $gradeRuleId,
        ]);
    }

    /**
     * Vinculo de professor ja gravado, com as TeachingMatrixes dos componentes (matriz da etapa e do ano de teste).
     *
     * @param list<int> $disciplines
     */
    private function link(int $classroomId, int $instructorId, int $role, int $contractType, int $regent, int $stageId, array $disciplines): void
    {
        $this->db()->createCommand()->insert('instructor_teaching_data', [
            'school_inep_id_fk' => Builder::SCHOOL_INEP_ID,
            'instructor_fk' => $instructorId,
            'classroom_id_fk' => $classroomId,
            'role' => $role,
            'contract_type' => $contractType,
            'regent' => $regent,
        ]);
        $teachingId = (int) $this->db()->getLastInsertID();

        foreach ($disciplines as $discipline) {
            $matrixId = (int) $this->db()->createCommand(
                'SELECT id FROM curricular_matrix WHERE stage_fk = :s AND discipline_fk = :d AND school_year = :y'
            )->queryScalar([':s' => $stageId, ':d' => $discipline, ':y' => Builder::SCHOOL_YEAR]);
            $this->db()->createCommand()->insert('teaching_matrixes', [
                'teaching_data_fk' => $teachingId,
                'curricular_matrix_fk' => $matrixId,
            ]);
        }
    }

    private function enroll(\Faker\Generator $faker, int $classroomId, int $stageId, int $dailyOrder, int $status): void
    {
        $this->studentSequence++;
        $nationId = (int) ($this->db()->createCommand('SELECT id FROM edcenso_nation WHERE id = 76')->queryScalar()
            ?: $this->db()->createCommand('SELECT id FROM edcenso_nation LIMIT 1')->queryScalar());

        $this->db()->createCommand()->insert('student_identification', [
            'school_inep_id_fk' => Builder::SCHOOL_INEP_ID,
            'name' => $faker->name(),
            'birthday' => '01/01/2016',
            'sex' => 1,
            'color_race' => 0,
            'filiation' => 0,
            'nationality' => 1,
            'edcenso_nation_fk' => $nationId,
            'deficiency' => 0,
            'send_year' => Builder::SCHOOL_YEAR,
        ]);
        $studentId = (int) $this->db()->getLastInsertID();
        $this->labels['student'][$studentId] = sprintf('aluno-%d', $this->studentSequence);

        $this->db()->createCommand()->insert('student_enrollment', [
            'school_inep_id_fk' => Builder::SCHOOL_INEP_ID,
            'student_fk' => $studentId,
            'classroom_fk' => $classroomId,
            'edcenso_stage_vs_modality_fk' => $stageId,
            'status' => $status,
            'daily_order' => $dailyOrder,
        ]);
        $enrollmentId = (int) $this->db()->getLastInsertID();
        $this->labels['enrollment'][$enrollmentId] = sprintf('matricula-%d', $this->studentSequence);
    }

    /**
     * @param array<string, mixed> $classroomFields campos de `$_POST['Classroom']` alem do padrao
     * @param list<array<string, mixed>> $teachers
     * @param array<string, string> $extraPost
     * @return array<string, mixed>
     */
    private function scenario(
        string $key,
        string $rule,
        int $classroomId,
        array $classroomFields,
        string $disciplinesJson,
        array $teachers,
        int $gradeRuleId,
        int $calendarId,
        array $extraPost = []
    ): array {
        $classroom = $classroomFields + [
            'edcenso_stage_vs_modality_fk' => (string) Builder::STAGE_EF_1_ANO,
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
            'school_year' => Builder::SCHOOL_YEAR,
            'pedagogical_mediation_type' => 1,
            'modality' => 1,
        ];
        if (!isset($classroom['name'])) {
            $classroom['name'] = (string) $this->db()->createCommand('SELECT name FROM classroom WHERE id = :id')->queryScalar([':id' => $classroomId]);
        }
        if ((int) $this->db()->createCommand('SELECT edcenso_stage_vs_modality_fk FROM classroom WHERE id = :id')->queryScalar([':id' => $classroomId]) === Builder::STAGE_EF_MULTI) {
            $classroom['edcenso_stage_vs_modality_fk'] = (string) Builder::STAGE_EF_MULTI;
        }

        return [
            'key' => $key,
            'rule' => $rule,
            'classroomId' => $classroomId,
            'post' => [
                'Classroom' => $classroom,
                'calendar_fk' => (string) $calendarId,
                'grade_rules' => (string) $gradeRuleId,
                'disciplines' => $disciplinesJson,
                'teachingData' => json_encode($teachers, JSON_THROW_ON_ERROR),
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
        foreach (Builder::DISCIPLINE_KEYS as $key) {
            $all[(string) $key] = $values[(string) $key] ?? null;
        }

        return json_encode($all, JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<int> $disciplines
     * @return array<string, mixed>
     */
    private function teacher(int $instructorId, ?int $role, int $contractType, int $regent, array $disciplines, string $inep): array
    {
        return [
            'Instructor' => $instructorId,
            'Inep' => $inep,
            'Role' => $role,
            'ContractType' => $contractType,
            'RegentTeacher' => $regent,
            'Disciplines' => $disciplines,
        ];
    }
}
