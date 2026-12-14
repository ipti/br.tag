<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\ServiceParity;

use CHttpException;
use ClassroomOptionsPresenter;
use ReflectionMethod;
use RuntimeException;
use Tag\Classroom\Application\GetShiftTimesInput;
use Tag\Classroom\Application\GetShiftTimesService;
use Tag\Classroom\Application\ListClassroomGradeRulesInput;
use Tag\Classroom\Application\ListClassroomGradeRulesService;
use Tag\Classroom\Application\ListComplementaryActivitiesInput;
use Tag\Classroom\Application\ListComplementaryActivitiesService;
use Tag\Classroom\Application\ListStageAndCalendarOptionsInput;
use Tag\Classroom\Application\ListStageAndCalendarOptionsService;
use Tag\Classroom\Application\ResolveAssistanceTypeInput;
use Tag\Classroom\Application\ResolveAssistanceTypeService;
use Tag\Classroom\Infrastructure\Yii\ClassroomLookupQuery;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Shared\Infrastructure\Yii\ContainerFactory;
use Tag\Tests\Integration\Classroom\GoldenMaster\ClassroomGoldenMasterTestCase;
use Tag\Tests\Integration\Classroom\GoldenMaster\LegacyFormLookupsRunner;
use Tag\Tests\Support\Builders\ClassroomGoldenMasterDatasetBuilder as Builder;
use Tag\Tests\Support\Builders\FakerFactory;
use Throwable;
use Yii;

use function array_keys;
use function array_search;
use function count;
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
 * Paridade dos cinco services de consulta do formulario da turma e do `ClassroomOptionsPresenter` (R4-CLASSROOM-16) com o
 * golden master das seis consultas AJAX (R4-CLASSROOM-09, `form-lookups.snapshot.json`, somente leitura).
 *
 * Monta o MESMO dataset do `ClassroomFormLookupsGoldenMasterTest` (mesma semente e mesma ordem de insercao; copiado porque o
 * dataset daquele teste e privado e o golden master nao pode ser alterado), roda cada cenario pelo caminho novo (`Input`,
 * service, apresentador) e compara o texto devolvido, o status e a mensagem com o snapshot, cenario a cenario. O texto
 * (`raw`) e o arbitro: byte a byte. Os campos `decoded` e `summary` saem das mesmas funcoes do `LegacyFormLookupsRunner`
 * (chamadas por reflexao), entao tambem precisam bater.
 *
 * Reproduz o que cada action faz em volta do service: monta o Input do POST e traduz 404, 403 e 400 em `CHttpException`.
 * A sessao vem do `UserContext` (escola e ano do cenario).
 *
 * DIFERENCAS CONHECIDAS (nenhuma muda o texto devolvido; todas vem do aviso do PHP que o legado emitia):
 *  - `b13`, `c16` e `d06` (POST sem `Classroom`): o legado lia `$_POST['Classroom']` e emitia o aviso "Undefined array key"
 *    (no app real o Yii o transformava em erro 500; o runner do golden master o engole). O Input novo trata a ausencia como
 *    "nenhum campo postado" e nao emite aviso: o texto e o mesmo, o campo `warnings` fica vazio;
 *  - `e10` (turno conhecido numa escola sem `SchoolConfiguration`): o legado lia propriedade de `null` (aviso; no app real,
 *    erro 500; o runner devolve `first` e `last` nulos). O service LANCA `RuntimeException` e a action nao a captura, o que
 *    preserva o erro. O teste exige a excecao.
 *
 * Roda no MySQL 8.0 de teste (`sql_mode=''`), como o golden master. Nao rodado no ambiente do refatorador (sem docker): fica
 * para a validacao do `tag-qa`.
 */
final class FormLookupsParityTest extends ClassroomGoldenMasterTestCase
{
    private const string SNAPSHOT = 'tests/_data/classroom-golden-master/form-lookups.snapshot.json';

    private const int SEED = 20260406;

    /** Escola A: `complementary_activities = 0` e `aee = 2` (a escola do builder). */
    private const string SCHOOL_A = Builder::SCHOOL_INEP_ID;

    /** Escola B: `complementary_activities = 1` e `aee = 0`; sem `SchoolConfiguration`. */
    private const string SCHOOL_B = '99000003';

    /** Escola C: sem `SchoolStructure`. */
    private const string SCHOOL_C = '99000004';

    /** Escola D: `complementary_activities = 2` e `aee = 1`. */
    private const string SCHOOL_D = '99000005';

    /** Escola E: `complementary_activities = 0` e `aee = 0`. */
    private const string SCHOOL_E = '99000006';

    private const int YEAR = Builder::SCHOOL_YEAR;

    private const int PREVIOUS_YEAR = 2025;

    private const string INVALID_REQUEST = 'Requisição inválida.';

    /** Cenarios em que o legado so emitia o aviso de POST sem `Classroom` (o texto devolvido e o mesmo). */
    private const array LEGACY_WARNING_ONLY = [
        'b13-sem-classroom-no-post',
        'c16-sem-classroom-no-post',
        'd06-sem-classroom-no-post',
    ];

    /** Cenario em que o legado quebrava (propriedade de `null`) e o service lanca `RuntimeException`. */
    private const string LEGACY_CRASH = 'e10-escola-sem-configuracao-turno-m';

    /** @var array<string, array<int, string>> */
    private array $labels = [];

    /** @var array<string, int> */
    private array $classroomIds = [];

    public function testTheNewPathAnswersTheSameTextAsTheGoldenMaster(): void
    {
        $this->seedDataset();
        $runner = new LegacyFormLookupsRunner($this->labels);

        $expected = $this->expectedScenarios();

        $actual = [];
        foreach ($this->scenarios() as $scenario) {
            /** @var string $key */
            $key = $scenario['key'];
            if ($key === self::LEGACY_CRASH) {
                continue;
            }
            $actual[$key] = $this->runScenario($runner, $scenario);
        }
        ksort($actual);

        self::assertSame(array_keys($expected), array_keys($actual), 'Os cenarios do caminho novo precisam ser os do snapshot (menos o que quebra).');
        self::assertCount(count($this->scenarios()) - 1, $actual);
        foreach ($expected as $key => $expectedScenario) {
            self::assertSame($expectedScenario, $this->normalize($actual[$key]), "Divergencia no cenario {$key}.");
        }
    }

    public function testTheKnownDifferencesAreExactlyTheLegacyWarningsTheSnapshotRecords(): void
    {
        $snapshot = $this->readSnapshot();

        foreach (self::LEGACY_WARNING_ONLY as $key) {
            self::assertArrayHasKey($key, $snapshot);
            self::assertSame(['Undefined array key "Classroom"'], $snapshot[$key]['result']['warnings'], "{$key}: o legado so emitia o aviso de POST sem Classroom.");
        }

        self::assertArrayHasKey(self::LEGACY_CRASH, $snapshot);
        self::assertSame(
            ['Attempt to read property "morning_initial" on null', 'Attempt to read property "morning_final" on null'],
            $snapshot[self::LEGACY_CRASH]['result']['warnings'],
        );

        $withWarnings = [];
        foreach ($snapshot as $key => $scenario) {
            if ($scenario['result']['warnings'] !== []) {
                $withWarnings[] = $key;
            }
        }
        self::assertSame([...self::LEGACY_WARNING_ONLY, self::LEGACY_CRASH], $withWarnings, 'Nenhum outro cenario do snapshot tem aviso do PHP.');
    }

    public function testAKnownShiftInASchoolWithoutConfigurationThrowsLikeTheLegacyCrash(): void
    {
        $this->seedDataset();

        $this->expectException(RuntimeException::class);

        $this->respond('actionUpdateTime', ['Classroom' => ['turn' => 'M']], $this->user(self::SCHOOL_B, self::YEAR));
    }

    public function testTheContainerResolvesTheFiveServices(): void
    {
        $container = ContainerFactory::create();

        foreach ([
            ListClassroomGradeRulesService::class,
            ResolveAssistanceTypeService::class,
            ListStageAndCalendarOptionsService::class,
            ListComplementaryActivitiesService::class,
            GetShiftTimesService::class,
        ] as $service) {
            self::assertInstanceOf($service, $container->get($service));
        }
    }

    /**
     * @param array<string, mixed> $scenario
     *
     * @return array<string, mixed>
     */
    private function runScenario(LegacyFormLookupsRunner $runner, array $scenario): array
    {
        /** @var string $action */
        $action = $scenario['action'];
        /** @var string $school */
        $school = $scenario['school'];
        /** @var int $year */
        $year = $scenario['year'];
        /** @var array<array-key, mixed> $post */
        $post = $scenario['post'];

        $status = 200;
        $error = null;
        $raw = '';
        $warnings = [];

        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            if (($severity & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0) {
                return true;
            }
            $warnings[] = $message;

            return true;
        });

        try {
            $raw = $this->respond($action, $post, $this->user($school, $year));
        } catch (CHttpException $e) {
            $status = $e->statusCode;
            $error = $e->getMessage();
        } catch (Throwable $e) {
            throw new RuntimeException(sprintf('Cenario %s: %s', (string) $scenario['key'], $e->getMessage()), 0, $e);
        } finally {
            restore_error_handler();
        }

        return [
            'action' => $action,
            'rule' => $scenario['rule'],
            'request' => $scenario['request'],
            'session' => ['school' => $school, 'year' => $year],
            'result' => [
                'status' => $status,
                'error' => $error,
                'exception' => null,
                'warnings' => $warnings,
                'raw' => $this->callRunner($runner, 'labelRaw', $action, $raw),
                'decoded' => $this->callRunner($runner, 'decoded', $action, $raw),
                'summary' => $this->callRunner($runner, 'summary', $action, $raw),
            ],
        ];
    }

    /**
     * O que cada action faz: monta o Input do POST, chama o service e entrega o `Result` ao apresentador; 404, 403 e 400
     * viram `CHttpException`, com as mesmas mensagens do controller. Devolve o corpo que a action imprimiria.
     *
     * @param array<array-key, mixed> $post
     */
    private function respond(string $action, array $post, UserContext $user): string
    {
        Yii::import('application.modules.classroom.components.ClassroomOptionsPresenter', true);
        $query = new ClassroomLookupQuery();

        try {
            return match ($action) {
                'actionGetGradesRulesClassroom' => ClassroomOptionsPresenter::gradeRules(
                    (new ListClassroomGradeRulesService($query))->handle(ListClassroomGradeRulesInput::fromArray($post), $user),
                ),
                'actionGetAssistanceType' => ClassroomOptionsPresenter::assistanceTypes(
                    (new ResolveAssistanceTypeService($query))->handle(ResolveAssistanceTypeInput::fromArray(ResolveAssistanceTypeInput::TYPE_OPTIONS, $post), $user),
                ),
                'actionUpdateAssistanceTypeDependencies' => ClassroomOptionsPresenter::assistanceTypeDependencies(
                    (new ResolveAssistanceTypeService($query))->handle(ResolveAssistanceTypeInput::fromArray(ResolveAssistanceTypeInput::DEPENDENCIES, $post), $user),
                ),
                'actionUpdateComplementaryActivity' => ClassroomOptionsPresenter::complementaryActivities(
                    (new ListComplementaryActivitiesService($query))->handle(ListComplementaryActivitiesInput::fromArray($post), $user),
                ),
                'actionUpdateTime' => ClassroomOptionsPresenter::shiftTimes(
                    (new GetShiftTimesService($query))->handle(GetShiftTimesInput::fromArray($post), $user),
                ),
                'actionUpdateDisciplinesAndCalendars' => ClassroomOptionsPresenter::stageOptions(
                    (new ListStageAndCalendarOptionsService($query))->handle(ListStageAndCalendarOptionsInput::fromArray($post), $user),
                ),
                default => throw new RuntimeException('Action desconhecida: ' . $action),
            };
        } catch (NotFoundException) {
            throw new CHttpException(404, 'The requested page does not exist.');
        } catch (AccessDeniedException) {
            throw new CHttpException(403, 'Acesso negado.');
        } catch (ValidationFailedException) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }
    }

    private function user(string $school, int $year): UserContext
    {
        return new UserContext(0, false, $school, $year, ['admin'], []);
    }

    private function callRunner(LegacyFormLookupsRunner $runner, string $method, mixed ...$arguments): mixed
    {
        return (new ReflectionMethod($runner, $method))->invoke($runner, ...$arguments);
    }

    /**
     * Os cenarios do snapshot, sem o que quebra (`e10`) e com o campo `warnings` vazio nos tres que so emitiam o aviso de
     * POST sem `Classroom`.
     *
     * @return array<string, array<string, mixed>>
     */
    private function expectedScenarios(): array
    {
        $expected = $this->readSnapshot();
        unset($expected[self::LEGACY_CRASH]);
        foreach (self::LEGACY_WARNING_ONLY as $key) {
            $expected[$key]['result']['warnings'] = [];
        }
        ksort($expected);

        return $expected;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function readSnapshot(): array
    {
        $contents = file_get_contents(dirname(__DIR__, 4) . '/' . self::SNAPSHOT);
        self::assertIsString($contents, 'Snapshot ausente: ' . self::SNAPSHOT);
        $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue(is_array($decoded));

        /** @var array<string, array<string, mixed>> $decoded */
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
    // Dataset e cenarios (copia do ClassroomFormLookupsGoldenMasterTest, que e somente leitura)
    // ------------------------------------------------------------------

    private function seedDataset(): void
    {
        $builder = new Builder($this->db());
        $base = $builder->seedBase();
        $this->openSession($base['schoolInepId'], $base['userId'], $base['schoolYear']);
        $this->labels = $base['labels'];

        $faker = FakerFactory::create(self::SEED);

        // Escolas e estrutura: A (0, 2) e a do builder; B (1, 0); C sem estrutura; D (2, 1); E (0, 0).
        $this->school(self::SCHOOL_B, 'Escola Sintetica B ' . $faker->lastName());
        $this->school(self::SCHOOL_C, 'Escola Sintetica C ' . $faker->lastName());
        $this->school(self::SCHOOL_D, 'Escola Sintetica D ' . $faker->lastName());
        $this->school(self::SCHOOL_E, 'Escola Sintetica E ' . $faker->lastName());
        $this->structure(self::SCHOOL_A, 0, 2);
        $this->structure(self::SCHOOL_B, 1, 0);
        $this->structure(self::SCHOOL_D, 2, 1);
        $this->structure(self::SCHOOL_E, 0, 0);

        // Horarios: so a escola A tem SchoolConfiguration (a B e a escola "ausente" do bug).
        $this->db()->createCommand()->insert('school_configuration', [
            'school_inep_id_fk' => self::SCHOOL_A,
            'morning_initial' => '07:30:00',
            'morning_final' => '11:30:00',
            'afternoom_initial' => '13:00:00',
            'afternoom_final' => '17:00:00',
            'night_initial' => '19:00:00',
            'night_final' => '22:00:00',
            'allday_initial' => '07:00:00',
            'allday_final' => '17:00:00',
        ]);

        // Regras de nota: o builder criou regra-1 e regra-2 (2026). Aqui, regra-5 (2026, com caracteres HTML no nome)
        // e regra-3 e regra-4 (2025).
        $this->gradeRule('regra-5', 'Regra <b>"especial"</b> & cia', self::YEAR);
        $this->gradeRule('regra-3', 'Regra sintetica regra-3', self::PREVIOUS_YEAR);
        $this->gradeRule('regra-4', 'Regra sintetica regra-4', self::PREVIOUS_YEAR);

        // Turmas da escola A (com duas regras ligadas e sem regras) e uma da escola B.
        $withRules = $builder->createClassroom('Turma GM Consulta Com Regras', Builder::STAGE_EF_1_ANO);
        $this->classroomIds['com-regras'] = $withRules;
        $this->linkGradeRule($withRules, $base['gradeRuleIds']['regra-1']);
        $this->linkGradeRule($withRules, $this->gradeRuleIdByLabel('regra-5'));
        $this->classroomIds['sem-regras'] = $builder->createClassroom('Turma GM Consulta Sem Regras', Builder::STAGE_EF_1_ANO);
        $this->classroomIds['outra-escola'] = $builder->createClassroom('Turma GM Consulta Outra Escola', Builder::STAGE_EF_1_ANO, ['school_inep_fk' => self::SCHOOL_B]);

        // Calendarios: calendario-1 (2026, do builder) nas etapas 14 e 19; calendario-2 (2026) na 19; calendario-3 (2025) na 14.
        $calendar1 = $base['calendarId'];
        $calendar2 = $this->calendar('calendario-2', 'Calendario GM 2026 Extra', '2026-02-09', '2026-12-11', self::YEAR);
        $calendar3 = $this->calendar('calendario-3', 'Calendario GM 2025', '2025-02-03', '2025-12-12', self::PREVIOUS_YEAR);
        $this->calendarStage($calendar1, Builder::STAGE_EF_1_ANO);
        $this->calendarStage($calendar1, Builder::STAGE_EF_6_ANO);
        $this->calendarStage($calendar2, Builder::STAGE_EF_6_ANO);
        $this->calendarStage($calendar3, Builder::STAGE_EF_1_ANO);

        // Matriz curricular: o builder criou a etapa 14 em 2026 (3 componentes). Aqui, a etapa 19 em 2026 e a 14 em 2025.
        $this->matrix(Builder::STAGE_EF_6_ANO, Builder::DISCIPLINE_MATEMATICA, self::YEAR);
        $this->matrix(Builder::STAGE_EF_6_ANO, Builder::DISCIPLINE_ARTES, self::YEAR);
        $this->matrix(Builder::STAGE_EF_1_ANO, Builder::DISCIPLINE_PORTUGUES, self::PREVIOUS_YEAR);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function scenarios(): array
    {
        $scenarios = [];

        // (a) getGradesRulesClassroom
        $withRules = (string) $this->classroomIds['com-regras'];
        $withoutRules = (string) $this->classroomIds['sem-regras'];
        $otherSchool = (string) $this->classroomIds['outra-escola'];

        $scenarios[] = $this->gradeRules('a01-turma-com-duas-regras', 'Turma com duas regras ligadas: selected tem as duas, available tem so as do ano da sessao que nao estao ligadas', 'turma-com-regras', $withRules);
        $scenarios[] = $this->gradeRules('a02-turma-com-regras-ano-anterior', 'Mesma turma com a sessao em 2025: selected nao filtra por ano, available traz as regras de 2025', 'turma-com-regras', $withRules, self::PREVIOUS_YEAR);
        $scenarios[] = $this->gradeRules('a03-turma-sem-regras', 'Turma sem regras: selected vazio e available com todas as regras do ano', 'turma-sem-regras', $withoutRules);
        $scenarios[] = $this->gradeRules('a04-turma-sem-regras-ano-sem-regras', 'Turma sem regras e ano da sessao sem regras (2024): selected e available vazios', 'turma-sem-regras', $withoutRules, 2024);
        $scenarios[] = $this->gradeRules('a05-classroom-id-vazio', 'classroom_id vazio: nao valida turma, selected vazio e available com as regras do ano', '', '');
        $scenarios[] = $this->gradeRules('a06-classroom-id-ausente', 'classroom_id ausente do POST: igual ao vazio', null, null);
        $scenarios[] = $this->gradeRules('a07-turma-de-outra-escola', 'SEC-1: turma de outra escola responde 404 (nao revela que existe)', 'turma-de-outra-escola', $otherSchool);
        $scenarios[] = $this->gradeRules('a08-id-invalido', 'SEC-1: id nao numerico responde 400', '12abc', '12abc');
        $scenarios[] = $this->gradeRules('a09-id-inexistente', 'SEC-1: id numerico sem turma responde 404', '999999999', '999999999');
        $scenarios[] = $this->gradeRules('a10-id-em-array', 'SEC-1: id enviado como array responde 400', ['1'], ['1']);

        // (b) getAssistanceType
        foreach ([0, 1, 2, 3, 4, 5] as $type) {
            $scenarios[] = $this->assistanceType(
                sprintf('b%02d-escola-a-tipo-%d', $type + 1, $type),
                sprintf('Escola A (complementar 0, AEE 2), tipo %d postado: AEE sai, complementar nao; marca selected no tipo %d', $type, $type),
                self::SCHOOL_A,
                ['assistance_type' => (string) $type]
            );
        }
        $scenarios[] = $this->assistanceType('b07-escola-a-sem-tipo', 'Escola A, Classroom postado sem assistance_type: val nulo e null == 0 marca "Nao se Aplica"', self::SCHOOL_A, []);
        $scenarios[] = $this->assistanceType('b08-escola-a-tipo-nao-numerico', 'Escola A, tipo "abc": nenhuma opcao selecionada e val "abc"', self::SCHOOL_A, ['assistance_type' => 'abc']);
        $scenarios[] = $this->assistanceType('b09-escola-b-complementar-sem-aee', 'Escola B (complementar 1, AEE 0), tipo 4: complementar sai, AEE nao', self::SCHOOL_B, ['assistance_type' => '4']);
        $scenarios[] = $this->assistanceType('b10-escola-d-complementar-e-aee', 'Escola D (complementar 2, AEE 1), tipo 5: as duas saem', self::SCHOOL_D, ['assistance_type' => '5']);
        $scenarios[] = $this->assistanceType('b11-escola-e-sem-complementar-e-sem-aee', 'Escola E (complementar 0, AEE 0), tipo 0: so as quatro opcoes fixas', self::SCHOOL_E, ['assistance_type' => '0']);
        $scenarios[] = $this->assistanceType('b12-escola-sem-estrutura', 'Escola C sem SchoolStructure, tipo 3: so "Selecione o Tipo de Atendimento"; val 3', self::SCHOOL_C, ['assistance_type' => '3']);
        $scenarios[] = $this->scenario(
            'b13-sem-classroom-no-post',
            'actionGetAssistanceType',
            'Sem Classroom no POST: aviso de indice indefinido e resposta como sem tipo',
            self::SCHOOL_A,
            self::YEAR,
            [],
            []
        );

        // (c) updateAssistanceTypeDependencies: etapa 14 e modalidade 1 postadas, tipos 0 a 5.
        foreach ([0, 1, 2, 3, 4, 5] as $type) {
            $scenarios[] = $this->dependencies(
                sprintf('c%02d-tipo-%d', $type + 1, $type),
                sprintf('Tipo %d, etapa 14 e modalidade 1 postadas: Modality sempre com as tres opcoes; etapas e flags conforme o tipo', $type),
                ['assistance_type' => (string) $type, 'edcenso_stage_vs_modality_fk' => '14', 'modality' => '1']
            );
        }
        $scenarios[] = $this->dependencies('c07-tipo-0-sem-etapa-modalidade-2', 'Tipo 0, sem etapa e modalidade 2: nenhuma etapa selecionada, modalidade 2 selecionada', ['assistance_type' => '0', 'modality' => '2']);
        $scenarios[] = $this->dependencies('c08-tipo-2-etapa-41-modalidade-3', 'Tipo 2, etapa 41 (fora so de MaisEdu) e modalidade 3: a etapa 41 sai e fica selecionada', ['assistance_type' => '2', 'edcenso_stage_vs_modality_fk' => '41', 'modality' => '3']);
        $scenarios[] = $this->dependencies('c09-tipo-1-etapa-38', 'Tipo 1 (MaisEdu), etapa 38: a etapa 38 e excluida pela condicao e nao fica selecionada', ['assistance_type' => '1', 'edcenso_stage_vs_modality_fk' => '38', 'modality' => '3']);
        $scenarios[] = $this->dependencies('c10-sem-tipo', 'Sem assistance_type postado (null == 0): lista todas as etapas, MaisEdu falso, AeeActivity verdadeiro', ['edcenso_stage_vs_modality_fk' => '14']);
        $scenarios[] = $this->dependencies('c11-tipo-1-etapa-65', 'Tipo 1 (MaisEdu), etapa 65 (EJA): fica na lista e selecionada', ['assistance_type' => '1', 'edcenso_stage_vs_modality_fk' => '65', 'modality' => '1']);
        $scenarios[] = $this->dependencies('c12-tipo-2-etapa-65', 'Tipo 2, etapa 65 (EJA): fica na lista e selecionada', ['assistance_type' => '2', 'edcenso_stage_vs_modality_fk' => '65', 'modality' => '1']);
        $scenarios[] = $this->dependencies('c13-tipo-3-etapa-2', 'Tipo 3, etapa 2 (pre-escola): excluida pela condicao e nao fica selecionada', ['assistance_type' => '3', 'edcenso_stage_vs_modality_fk' => '2', 'modality' => '1']);
        $scenarios[] = $this->dependencies('c14-tipo-1-etapa-1', 'Tipo 1 (MaisEdu), etapa 1 (creche, id < 4): fica na lista e selecionada', ['assistance_type' => '1', 'edcenso_stage_vs_modality_fk' => '1', 'modality' => '1']);
        $scenarios[] = $this->dependencies('c15-tipo-2-etapa-56', 'Tipo 2, etapa 56: excluida pela condicao e nao fica selecionada', ['assistance_type' => '2', 'edcenso_stage_vs_modality_fk' => '56', 'modality' => '1']);
        $scenarios[] = $this->scenario(
            'c16-sem-classroom-no-post',
            'actionUpdateAssistanceTypeDependencies',
            'Sem Classroom no POST: aviso de indice indefinido e resposta como sem tipo',
            self::SCHOOL_A,
            self::YEAR,
            [],
            []
        );

        // (d) updateComplementaryActivity
        $scenarios[] = $this->complementary('d01-nenhuma-selecionada', 'Nenhuma atividade selecionada: o catalogo inteiro', []);
        $scenarios[] = $this->complementary('d02-uma-selecionada', 'Uma atividade selecionada (10101): sai da lista', ['complementary_activity_type_1' => '10101']);
        $scenarios[] = $this->complementary('d03-seis-selecionadas', 'Seis atividades selecionadas: as seis saem da lista', [
            'complementary_activity_type_1' => '10101',
            'complementary_activity_type_2' => '10102',
            'complementary_activity_type_3' => '10103',
            'complementary_activity_type_4' => '10999',
            'complementary_activity_type_5' => '11001',
            'complementary_activity_type_6' => '11002',
        ]);
        $scenarios[] = $this->complementary('d04-valor-nao-numerico', 'So valor nao numerico: ignorado, o catalogo inteiro', ['complementary_activity_type_1' => 'abc']);
        $scenarios[] = $this->complementary('d05-numerico-e-nao-numerico', 'Valores numerico (10102), nao numericos ("1 OR 1=1", "-1") e vazio: so o numerico sai da lista', [
            'complementary_activity_type_1' => '1 OR 1=1',
            'complementary_activity_type_2' => '10102',
            'complementary_activity_type_3' => '-1',
            'complementary_activity_type_4' => '',
        ]);
        $scenarios[] = $this->scenario(
            'd06-sem-classroom-no-post',
            'actionUpdateComplementaryActivity',
            'Sem Classroom no POST: aviso de indice indefinido e o catalogo inteiro',
            self::SCHOOL_A,
            self::YEAR,
            [],
            []
        );

        // (e) updateTime
        foreach (['M' => 'manha', 'T' => 'tarde', 'N' => 'noite', 'I' => 'integral'] as $turn => $label) {
            $scenarios[] = $this->time(
                sprintf('e%02d-turno-%s', array_search($turn, ['M', 'T', 'N', 'I'], true) + 1, $label),
                sprintf('Turno %s (%s): horario da SchoolConfiguration da escola A', $turn, $label),
                self::SCHOOL_A,
                ['turn' => $turn]
            );
        }
        $scenarios[] = $this->time('e05-sem-turno', 'Classroom postado sem turn: ":" e ":"', self::SCHOOL_A, []);
        $scenarios[] = $this->time('e06-turno-desconhecido', 'Turno "X": nenhum ramo casa e fica ":" e ":"', self::SCHOOL_A, ['turn' => 'X']);
        $scenarios[] = $this->time('e07-turno-vazio', 'Turno vazio: ":" e ":"', self::SCHOOL_A, ['turn' => '']);
        $scenarios[] = $this->time('e08-turno-minusculo', 'Turno "m" minusculo nao casa com "M": ":" e ":"', self::SCHOOL_A, ['turn' => 'm']);
        $scenarios[] = $this->scenario(
            'e09-sem-classroom-no-post',
            'actionUpdateTime',
            'Sem Classroom no POST: ":" e ":"',
            self::SCHOOL_A,
            self::YEAR,
            [],
            []
        );
        $scenarios[] = $this->time('e10-escola-sem-configuracao-turno-m', 'Escola B sem SchoolConfiguration e turno M: le propriedade de null (aviso) e devolve first/last nulos (BUG registrado, nao corrigido)', self::SCHOOL_B, ['turn' => 'M']);
        $scenarios[] = $this->time('e11-escola-sem-configuracao-turno-desconhecido', 'Escola B sem SchoolConfiguration e turno "X": nenhum ramo le a configuracao e fica ":" e ":"', self::SCHOOL_B, ['turn' => 'X']);

        // (f) updateDisciplinesAndCalendars
        $scenarios[] = $this->disciplinesAndCalendars('f01-etapa-14-ano-2026', 'Etapa 14 em 2026: tres componentes e um calendario', '14', self::YEAR);
        $scenarios[] = $this->disciplinesAndCalendars('f02-etapa-19-ano-2026', 'Etapa 19 em 2026: dois componentes e dois calendarios', '19', self::YEAR);
        $scenarios[] = $this->disciplinesAndCalendars('f03-etapa-14-ano-2025', 'Etapa 14 em 2025: um componente e um calendario', '14', self::PREVIOUS_YEAR);
        $scenarios[] = $this->disciplinesAndCalendars('f04-etapa-19-ano-2025', 'Etapa 19 em 2025: sem matriz e sem calendario', '19', self::PREVIOUS_YEAR);
        $scenarios[] = $this->disciplinesAndCalendars('f05-etapa-14-ano-sem-dados', 'Etapa 14 em 2024: ano sem dados', '14', 2024);
        $scenarios[] = $this->disciplinesAndCalendars('f06-etapa-3-sem-matriz', 'Etapa 3 (sem matriz nem calendario) em 2026', '3', self::YEAR);
        $scenarios[] = $this->disciplinesAndCalendars('f07-etapa-inexistente', 'Etapa 99999 inexistente: listas vazias', '99999', self::YEAR);
        $scenarios[] = $this->disciplinesAndCalendars('f08-id-com-zero-a-esquerda', 'Id "014" passa em ctype_digit e vira 14: mesma resposta da etapa 14', '014', self::YEAR);
        $scenarios[] = $this->disciplinesAndCalendars('f09-id-ausente', 'SEC-1: id ausente responde 400', null, self::YEAR);
        $scenarios[] = $this->disciplinesAndCalendars('f10-id-nao-numerico', 'SEC-1: id nao numerico responde 400', 'abc', self::YEAR);
        $scenarios[] = $this->disciplinesAndCalendars('f11-id-vazio', 'SEC-1: id vazio responde 400', '', self::YEAR);
        $scenarios[] = $this->disciplinesAndCalendars('f12-id-negativo', 'SEC-1: id negativo responde 400', '-1', self::YEAR);
        $scenarios[] = $this->disciplinesAndCalendars('f13-id-em-array', 'SEC-1: id enviado como array responde 400', ['14'], self::YEAR);

        return $scenarios;
    }

    /**
     * @param array<int|string, mixed> $post
     * @param array<int|string, mixed> $request
     * @return array<string, mixed>
     */
    private function scenario(string $key, string $action, string $rule, string $school, int $year, array $post, array $request): array
    {
        return [
            'key' => $key,
            'rule' => $rule,
            'action' => $action,
            'school' => $school,
            'year' => $year,
            'post' => $post,
            'request' => $request,
        ];
    }

    /**
     * @param string|list<string>|null $classroomId id real postado (null = ausente do POST)
     * @param string|list<string>|null $label o mesmo valor com rotulo no lugar do id gerado
     * @return array<string, mixed>
     */
    private function gradeRules(string $key, string $rule, string|array|null $label, string|array|null $classroomId, int $year = self::YEAR): array
    {
        return $this->scenario(
            $key,
            'actionGetGradesRulesClassroom',
            $rule,
            self::SCHOOL_A,
            $year,
            $classroomId === null ? [] : ['classroom_id' => $classroomId],
            $label === null ? [] : ['classroom_id' => $label]
        );
    }

    /**
     * @param array<string, string> $classroom
     * @return array<string, mixed>
     */
    private function assistanceType(string $key, string $rule, string $school, array $classroom): array
    {
        return $this->scenario($key, 'actionGetAssistanceType', $rule, $school, self::YEAR, ['Classroom' => $classroom], ['Classroom' => $classroom]);
    }

    /**
     * @param array<string, string> $classroom
     * @return array<string, mixed>
     */
    private function dependencies(string $key, string $rule, array $classroom): array
    {
        return $this->scenario($key, 'actionUpdateAssistanceTypeDependencies', $rule, self::SCHOOL_A, self::YEAR, ['Classroom' => $classroom], ['Classroom' => $classroom]);
    }

    /**
     * @param array<string, string> $classroom
     * @return array<string, mixed>
     */
    private function complementary(string $key, string $rule, array $classroom): array
    {
        return $this->scenario($key, 'actionUpdateComplementaryActivity', $rule, self::SCHOOL_A, self::YEAR, ['Classroom' => $classroom], ['Classroom' => $classroom]);
    }

    /**
     * @param array<string, string> $classroom
     * @return array<string, mixed>
     */
    private function time(string $key, string $rule, string $school, array $classroom): array
    {
        return $this->scenario($key, 'actionUpdateTime', $rule, $school, self::YEAR, ['Classroom' => $classroom], ['Classroom' => $classroom]);
    }

    /**
     * @param string|list<string>|null $stageId
     * @return array<string, mixed>
     */
    private function disciplinesAndCalendars(string $key, string $rule, string|array|null $stageId, int $year): array
    {
        $post = $stageId === null ? [] : ['id' => $stageId];

        return $this->scenario($key, 'actionUpdateDisciplinesAndCalendars', $rule, self::SCHOOL_A, $year, $post, $post);
    }

    private function school(string $inepId, string $name): void
    {
        /** @var array{id: string|int, edcenso_city_fk: string|int} $district */
        $district = $this->db()->createCommand('SELECT id, edcenso_city_fk FROM edcenso_district LIMIT 1')->queryRow();
        $ufId = (int) $this->db()->createCommand('SELECT edcenso_uf_fk FROM edcenso_city WHERE id = :id')
            ->queryScalar([':id' => (int) $district['edcenso_city_fk']]);

        $this->db()->createCommand()->insert('school_identification', [
            'inep_id' => $inepId,
            'name' => $name,
            'cep' => '49000000',
            'address' => 'Rua Sintetica, 300',
            'edcenso_uf_fk' => $ufId,
            'edcenso_city_fk' => (int) $district['edcenso_city_fk'],
            'edcenso_district_fk' => (int) $district['id'],
            'administrative_dependence' => 3,
            'location' => 1,
        ]);
    }

    private function structure(string $inepId, int $complementaryActivities, int $aee): void
    {
        $this->db()->createCommand()->insert('school_structure', [
            'school_inep_id_fk' => $inepId,
            'complementary_activities' => $complementaryActivities,
            'aee' => $aee,
        ]);
    }

    private function gradeRule(string $label, string $name, int $year): void
    {
        $calculationId = (int) $this->db()->createCommand('SELECT id FROM grade_calculation ORDER BY id LIMIT 1')->queryScalar();

        $this->db()->createCommand()->insert('grade_rules', [
            'name' => $name,
            'approvation_media' => 6.0,
            'final_recover_media' => 5.0,
            'grade_calculation_fk' => $calculationId,
            'has_final_recovery' => 0,
            'has_partial_recovery' => 0,
            'rule_type' => 'N',
            'school_year' => $year,
        ]);
        $this->labels['gradeRule'][(int) $this->db()->getLastInsertID()] = $label;
    }

    private function gradeRuleIdByLabel(string $label): int
    {
        foreach ($this->labels['gradeRule'] as $id => $known) {
            if ($known === $label) {
                return $id;
            }
        }

        throw new RuntimeException('Regra de nota sem rotulo: ' . $label);
    }

    private function linkGradeRule(int $classroomId, int $gradeRuleId): void
    {
        $this->db()->createCommand()->insert('classroom_vs_grade_rules', [
            'classroom_fk' => $classroomId,
            'grade_rules_fk' => $gradeRuleId,
        ]);
    }

    private function calendar(string $label, string $title, string $start, string $end, int $year): int
    {
        $this->db()->createCommand()->insert('calendar', [
            'title' => $title,
            'start_date' => $start,
            'end_date' => $end,
            'school_year' => $year,
        ]);
        $id = (int) $this->db()->getLastInsertID();
        $this->labels['calendar'][$id] = $label;

        return $id;
    }

    private function calendarStage(int $calendarId, int $stageId): void
    {
        $this->db()->createCommand()->insert('calendar_stages', [
            'calendar_fk' => $calendarId,
            'stage_fk' => $stageId,
        ]);
    }

    private function matrix(int $stageId, int $disciplineId, int $year): void
    {
        $this->db()->createCommand()->insert('curricular_matrix', [
            'stage_fk' => $stageId,
            'discipline_fk' => $disciplineId,
            'workload' => 200,
            'credits' => 5,
            'school_year' => $year,
        ]);
    }
}
