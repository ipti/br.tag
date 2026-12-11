<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\ServiceParity;

use CHttpException;
use ReflectionMethod;
use Tag\Classroom\Application\UpdateClassroomInput;
use Tag\Classroom\Application\UpdateClassroomService;
use Tag\Classroom\Infrastructure\Yii\ClassroomEnrollmentReader;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Shared\Infrastructure\Yii\ContainerFactory;
use Tag\Tests\Integration\Classroom\GoldenMaster\ClassroomGoldenMasterTestCase;
use Tag\Tests\Integration\Classroom\GoldenMaster\LegacyUpdateClassroomRunner;
use Tag\Tests\Support\Builders\ClassroomGoldenMasterDatasetBuilder as Builder;
use Tag\Tests\Support\Builders\FakerFactory;
use Throwable;

use function array_keys;
use function array_map;
use function array_replace;
use function array_slice;
use function dirname;
use function file_get_contents;
use function is_array;
use function json_decode;
use function json_encode;
use function ksort;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;

use const E_DEPRECATED;
use const E_USER_DEPRECATED;
use const JSON_THROW_ON_ERROR;

/**
 * Paridade do `UpdateClassroomService` (R4-CLASSROOM-11) com o golden master de atualizar turma (R4-CLASSROOM-06).
 *
 * Monta o MESMO dataset do `ClassroomUpdateGoldenMasterTest` (mesma semente e mesma ordem de inserção; copiado porque o
 * dataset daquele teste é privado e o golden master não pode ser alterado), roda o service, pelo container, com os mesmos
 * POSTs, serializa o que foi gravado com as funções do `LegacyUpdateClassroomRunner` (chamadas por reflexão, sem
 * duplicá-las nem alterá-lo) e compara, cenário a cenário, com `update.snapshot.json` (somente leitura), exceto o que
 * estiver em `update.accepted-divergences.json` (decisão humana registrada lá: pergunta 3 do épico R4-CLASSROOM).
 *
 * Reproduz o que a action faz em volta do service: lê as matrículas (`ClassroomEnrollmentReader`), monta o `Input` e
 * traduz o `ValidationFailedException` em HTTP 400, como o legado.
 *
 * O MySQL de teste roda com `sql_mode=''` (como o CI). Este teste não foi executado pelo refatorador (sem MySQL): o QA o roda.
 */
final class UpdateClassroomParityTest extends ClassroomGoldenMasterTestCase
{
    private const string SNAPSHOT = 'tests/_data/classroom-golden-master/update.snapshot.json';

    private const string DIVERGENCES = 'tests/_data/classroom-golden-master/update.accepted-divergences.json';

    private const int SEED = 20260403;

    /** @var array<string, array<int, string>> */
    private array $labels = [];

    private int $userId = 0;

    private int $calendarId = 0;
    private int $secondCalendarId = 0;

    /** @var array<string, int> */
    private array $instructorIds = [];

    /** @var array<string, int> */
    private array $gradeRuleIds = [];

    private int $studentSequence = 0;

    public function testServiceMatchesTheGoldenMasterExceptAcceptedDivergences(): void
    {
        $scenarios = $this->buildScenarios();

        $serializer = new LegacyUpdateClassroomRunner(Builder::SCHOOL_INEP_ID, $this->labels);
        $user = new UserContext($this->userId, false, Builder::SCHOOL_INEP_ID, Builder::SCHOOL_YEAR, ['admin'], []);
        $service = ContainerFactory::create()->get(UpdateClassroomService::class);
        $reader = new ClassroomEnrollmentReader();

        $actual = [];
        foreach ($scenarios as $index => $scenario) {
            /** @var string $key */
            $key = $scenario['key'];
            $actual[$key] = $this->runScenario($service, $reader, $user, $serializer, $scenario, sprintf('turma-%d', $index + 1));
        }
        ksort($actual);

        $expected = $this->expectedWithAcceptedDivergences();

        self::assertSame(array_keys($expected), array_keys($actual), 'Os cenarios do service precisam ser os do snapshot.');
        foreach ($expected as $key => $expectedScenario) {
            self::assertSame($expectedScenario, $this->normalize($actual[$key]), "Divergencia nao aceita no cenario {$key}.");
        }
    }

    public function testEveryAcceptedDivergenceIsDocumentedAndBelongsToASnapshotScenario(): void
    {
        $snapshot = $this->readJson(self::SNAPSHOT);
        $divergences = $this->readJson(self::DIVERGENCES);
        $accepted = $divergences['divergences'] ?? null;
        self::assertIsArray($accepted);
        self::assertNotSame([], $accepted);

        foreach ($accepted as $key => $divergence) {
            self::assertArrayHasKey($key, $snapshot, "A divergencia {$key} nao existe no snapshot.");
            self::assertIsArray($divergence);
            self::assertNotEmpty($divergence['reason'] ?? null, "A divergencia {$key} precisa de motivo.");
            self::assertNotEmpty($divergence['oldBehavior'] ?? null, "A divergencia {$key} precisa do comportamento antigo.");
            self::assertNotEmpty($divergence['newBehavior'] ?? null, "A divergencia {$key} precisa do comportamento novo.");
            self::assertNotEmpty($divergence['issues'] ?? null, "A divergencia {$key} precisa das issues.");
            self::assertStringContainsString('decisão do usuário em 2026-12-11, pergunta 3 do épico R4-CLASSROOM', (string) ($divergence['decision'] ?? ''), "A divergencia {$key} precisa registrar a decisao.");
            self::assertIsArray($divergence['newResult'] ?? null, "A divergencia {$key} precisa do resultado novo.");
        }
    }

    /**
     * @param array<string, mixed> $scenario
     *
     * @return array<string, mixed>
     */
    private function runScenario(
        UpdateClassroomService $service,
        ClassroomEnrollmentReader $reader,
        UserContext $user,
        LegacyUpdateClassroomRunner $serializer,
        array $scenario,
        string $classroomLabel,
    ): array {
        /** @var array<string, mixed> $post */
        $post = $scenario['post'];
        /** @var int $classroomId */
        $classroomId = $scenario['classroomId'];

        $before = [
            'teaching_data' => $this->callSerializer($serializer, 'teachingDataRows', $classroomId, $classroomLabel),
            'classroom_vs_grade_rules' => $this->callSerializer($serializer, 'gradeRuleRows', $classroomId, $classroomLabel),
        ];

        $enrollments = [];
        $result = null;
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
            $enrollments = $reader->read($classroomId);
            try {
                $input = UpdateClassroomInput::fromArray($classroomId, $post);
            } catch (ValidationFailedException) {
                // O que a action faz: o JSON invalido vira HTTP 400 antes de qualquer escrita.
                throw new CHttpException(400, 'Dados da turma inválidos.');
            }
            $result = $service->handle($input, $user);
        } catch (Throwable $e) {
            $exception = ['class' => $e::class, 'message' => $e->getMessage()];
            if ($e instanceof CHttpException) {
                $exception['status'] = $e->statusCode;
            }
        } finally {
            restore_error_handler();
        }

        $updated = $result !== null && $result->wasUpdated();
        $classroomErrors = $result === null ? [] : $result->errors;
        ksort($classroomErrors);

        $classroomRow = $this->callSerializer($serializer, 'classroomRow', $classroomId);

        return [
            'rule' => $scenario['rule'],
            'result' => [
                'exception' => $exception,
                'flash' => $updated && $result !== null ? [(string) $result->flash => (string) $result->message] : [],
                'redirect' => $updated ? 'index' : null,
                'rendered_without_redirect' => !$updated,
                'warnings' => $warnings,
            ],
            'model_enrollments' => $this->callSerializer($serializer, 'serializeEnrollments', $enrollments),
            'before' => $before,
            'classroom' => is_array($classroomRow) ? $this->callSerializer($serializer, 'maskClassroom', $classroomRow, $classroomLabel) : null,
            'classroom_errors' => $classroomErrors,
            'instructor_teaching_data' => $this->callSerializer($serializer, 'teachingDataRows', $classroomId, $classroomLabel),
            'teaching_matrixes' => $this->callSerializer($serializer, 'teachingMatrixRows', $classroomId),
            'classroom_vs_grade_rules' => $this->callSerializer($serializer, 'gradeRuleRows', $classroomId, $classroomLabel),
            'log' => $this->callSerializer($serializer, 'logRows', $classroomId, $classroomLabel),
        ];
    }

    private function callSerializer(LegacyUpdateClassroomRunner $serializer, string $method, mixed ...$arguments): mixed
    {
        return (new ReflectionMethod($serializer, $method))->invoke($serializer, ...$arguments);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function expectedWithAcceptedDivergences(): array
    {
        $snapshot = $this->readJson(self::SNAPSHOT);
        $divergences = $this->readJson(self::DIVERGENCES)['divergences'] ?? [];
        self::assertIsArray($divergences);

        foreach ($divergences as $key => $divergence) {
            self::assertIsArray($divergence);
            self::assertArrayHasKey($key, $snapshot);
            self::assertIsArray($snapshot[$key]);
            self::assertIsArray($divergence['newResult']);
            $snapshot[$key] = array_replace($snapshot[$key], $divergence['newResult']);
        }

        ksort($snapshot);

        /** @var array<string, array<string, mixed>> $snapshot */
        return $snapshot;
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $relativePath): array
    {
        $contents = file_get_contents(dirname(__DIR__, 4) . '/' . $relativePath);
        self::assertIsString($contents, "Arquivo ausente: {$relativePath}");
        $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * Passa pelo JSON para ficar no mesmo formato do snapshot lido do arquivo.
     *
     * @param array<string, mixed> $scenario
     *
     * @return array<string, mixed>
     */
    private function normalize(array $scenario): array
    {
        /** @var array<string, mixed> $normalized */
        $normalized = json_decode(json_encode($scenario, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

        return $normalized;
    }

    // ------------------------------------------------------------------
    // Dataset (copia do ClassroomUpdateGoldenMasterTest, que e somente leitura)
    // ------------------------------------------------------------------

    /**
     * @return list<array<string, mixed>>
     */
    private function buildScenarios(): array
    {
        $builder = new Builder($this->db());
        $base = $builder->seedBase();
        $this->openSession($base['schoolInepId'], $base['userId'], $base['schoolYear']);

        $this->userId = $base['userId'];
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
