<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Application;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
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
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;

use function array_column;
use function in_array;
use function restore_error_handler;
use function set_error_handler;

/**
 * Os cinco services de consulta do formulário da turma (R4-CLASSROOM-16) com a `ClassroomLookupQuery` trocada por um
 * dublê em memória: nenhum banco e nenhum Yii.
 */
final class ClassroomLookupServicesTest extends TestCase
{
    private const string SCHOOL = '99000002';

    private const int YEAR = 2026;

    /** @var list<string> */
    public array $calls = [];

    /** @var array<int, string> id da turma => escola */
    public array $classrooms = [];

    /** @var array<int, list<array{id: int, name: string}>> id da turma => regras ligadas */
    public array $linkedRules = [];

    /** @var array<int, list<array{id: int, name: string}>> ano => regras */
    public array $rulesByYear = [];

    /** @var array<string, array{complementaryActivities: int|string|null, aee: int|string|null}> */
    public array $structures = [];

    /** @var list<array{id: int, name: string}> */
    public array $stages = [];

    /** @var list<array{id: int, name: string}> */
    public array $activities = [];

    /** @var array<string, array<string, string|null>> */
    public array $times = [];

    /** @var list<int> */
    public array $lastExcluded = [];

    private ClassroomLookupQuery $query;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calls = [];
        $this->classrooms = [10 => self::SCHOOL, 11 => '99000003'];
        $this->linkedRules = [10 => [['id' => 1, 'name' => 'Regra 1'], ['id' => 5, 'name' => 'Regra <b>5</b>']]];
        $this->rulesByYear = [
            self::YEAR => [['id' => 1, 'name' => 'Regra 1'], ['id' => 2, 'name' => 'Regra 2'], ['id' => 5, 'name' => 'Regra <b>5</b>']],
            2025 => [['id' => 3, 'name' => 'Regra 3']],
        ];
        $this->structures = [self::SCHOOL => ['complementaryActivities' => 0, 'aee' => 2]];
        $this->stages = [
            ['id' => 1, 'name' => 'Creche'],
            ['id' => 2, 'name' => 'Pré-escola'],
            ['id' => 14, 'name' => '1º Ano'],
            ['id' => 38, 'name' => 'Etapa 38'],
            ['id' => 41, 'name' => 'Etapa 41'],
            ['id' => 56, 'name' => 'Etapa 56'],
            ['id' => 65, 'name' => 'EJA'],
        ];
        $this->activities = [
            ['id' => 10101, 'name' => 'Acompanhamento'],
            ['id' => 10102, 'name' => 'Robótica'],
            ['id' => 10103, 'name' => 'Iniciação'],
        ];
        $this->times = [self::SCHOOL => [
            'morning_initial' => '07:30:00',
            'morning_final' => '11:30:00',
            'afternoom_initial' => '13:00:00',
            'afternoom_final' => '17:00:00',
            'night_initial' => '19:00:00',
            'night_final' => null,
            'allday_initial' => '07:00:00',
            'allday_final' => '17:00:00',
        ]];

        $this->query = new class ($this) extends ClassroomLookupQuery {
            public function __construct(private readonly ClassroomLookupServicesTest $test)
            {
            }

            public function schoolOfClassroom(int $classroomId): ?string
            {
                $this->test->calls[] = 'schoolOfClassroom';

                return $this->test->classrooms[$classroomId] ?? null;
            }

            public function gradeRulesOfClassroom(int $classroomId): array
            {
                $this->test->calls[] = 'gradeRulesOfClassroom';

                return $this->test->linkedRules[$classroomId] ?? [];
            }

            public function gradeRulesOfYear(int $year): array
            {
                $this->test->calls[] = 'gradeRulesOfYear';

                return $this->test->rulesByYear[$year] ?? [];
            }

            public function schoolStructureOf(string $school): ?array
            {
                $this->test->calls[] = 'schoolStructureOf';

                return $this->test->structures[$school] ?? null;
            }

            public function stages(): array
            {
                $this->test->calls[] = 'stages';

                return $this->test->stages;
            }

            public function complementaryActivitiesExcept(array $selectedIds): array
            {
                $this->test->calls[] = 'complementaryActivitiesExcept';
                $this->test->lastExcluded = $selectedIds;

                $kept = [];
                foreach ($this->test->activities as $activity) {
                    if (!in_array($activity['id'], $selectedIds, true)) {
                        $kept[] = $activity;
                    }
                }

                return $kept;
            }

            public function shiftTimesOf(string $school): ?stdClass
            {
                $this->test->calls[] = 'shiftTimesOf';

                return isset($this->test->times[$school]) ? (object) $this->test->times[$school] : null;
            }

            public function disciplinesOfStage(int $stageId, int $year): array
            {
                $this->test->calls[] = 'disciplinesOfStage:' . $stageId . ':' . $year;

                return [['id' => 3, 'name' => 'Matemática']];
            }

            public function calendarsOfStage(int $stageId, int $year): array
            {
                $this->test->calls[] = 'calendarsOfStage:' . $stageId . ':' . $year;

                return [['id' => 7, 'title' => 'Calendário']];
            }
        };
    }

    private function user(?string $school = self::SCHOOL, ?int $year = self::YEAR): UserContext
    {
        return new UserContext(1, false, $school, $year, ['admin'], []);
    }

    // ---- ListClassroomGradeRules ----

    /**
     * @return iterable<string, array{array<array-key, mixed>, int|null}>
     */
    public static function validGradeRulesPostProvider(): iterable
    {
        yield 'ausente' => [[], null];
        yield 'vazio' => [['classroom_id' => ''], null];
        yield 'nulo' => [['classroom_id' => null], null];
        yield 'inteiro em texto' => [['classroom_id' => '10'], 10];
        yield 'zeros à esquerda' => [['classroom_id' => '010'], 10];
        yield 'inteiro' => [['classroom_id' => 10], 10];
    }

    /**
     * @param array<array-key, mixed> $post
     */
    #[DataProvider('validGradeRulesPostProvider')]
    public function testTheGradeRulesInputAcceptsAnAbsentOrIntegerClassroomId(array $post, ?int $expected): void
    {
        self::assertSame($expected, ListClassroomGradeRulesInput::fromArray($post)->classroomId);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidIdProvider(): iterable
    {
        yield 'texto' => ['abc'];
        yield 'número e letras' => ['12abc'];
        yield 'negativo' => ['-1'];
        yield 'decimal' => ['1.5'];
        yield 'espaço' => [' 1'];
        yield 'lista' => [['1']];
    }

    #[DataProvider('invalidIdProvider')]
    public function testTheGradeRulesInputRefusesAMalformedClassroomId(mixed $id): void
    {
        $this->expectException(ValidationFailedException::class);

        ListClassroomGradeRulesInput::fromArray(['classroom_id' => $id]);
    }

    public function testGradeRulesOfAClassroomSplitTheYearRulesIntoSelectedAndAvailable(): void
    {
        $result = (new ListClassroomGradeRulesService($this->query))->handle(new ListClassroomGradeRulesInput(10), $this->user());

        self::assertSame([1, 5], array_column($result->selected, 'id'));
        self::assertSame([2], array_column($result->available, 'id'));
        self::assertSame('Regra <b>5</b>', $result->selected[1]['name'], 'o nome vai cru: quem escapa é o apresentador.');
    }

    public function testWithoutAClassroomEveryRuleOfTheYearIsAvailableAndNothingIsSelected(): void
    {
        $result = (new ListClassroomGradeRulesService($this->query))->handle(new ListClassroomGradeRulesInput(null), $this->user());

        self::assertSame([], $result->selected);
        self::assertSame([1, 2, 5], array_column($result->available, 'id'));
        self::assertNotContains('schoolOfClassroom', $this->calls, 'sem turma não há o que conferir.');
        self::assertNotContains('gradeRulesOfClassroom', $this->calls);
    }

    public function testTheSelectedRulesIgnoreTheYearButTheAvailableOnesFollowTheSession(): void
    {
        $result = (new ListClassroomGradeRulesService($this->query))->handle(new ListClassroomGradeRulesInput(10), $this->user(self::SCHOOL, 2025));

        self::assertSame([1, 5], array_column($result->selected, 'id'));
        self::assertSame([3], array_column($result->available, 'id'));
    }

    public function testAYearWithoutRulesLeavesNothingAvailable(): void
    {
        $result = (new ListClassroomGradeRulesService($this->query))->handle(new ListClassroomGradeRulesInput(null), $this->user(self::SCHOOL, 2024));

        self::assertSame([], $result->available);
    }

    public function testAClassroomOfAnotherSchoolIsNotFoundAndNothingElseIsRead(): void
    {
        try {
            (new ListClassroomGradeRulesService($this->query))->handle(new ListClassroomGradeRulesInput(11), $this->user());
            self::fail('A turma de outra escola precisa responder 404.');
        } catch (NotFoundException) {
            self::assertSame(['schoolOfClassroom'], $this->calls);
        }
    }

    public function testAnUnknownClassroomIsNotFound(): void
    {
        $this->expectException(NotFoundException::class);

        (new ListClassroomGradeRulesService($this->query))->handle(new ListClassroomGradeRulesInput(999999999), $this->user());
    }

    public function testAClassroomIsNotFoundWhenTheSessionHasNoSchool(): void
    {
        $this->expectException(NotFoundException::class);

        (new ListClassroomGradeRulesService($this->query))->handle(new ListClassroomGradeRulesInput(10), $this->user(null));
    }

    // ---- ResolveAssistanceType ----

    /**
     * @return iterable<string, array{array<array-key, mixed>, mixed, mixed, mixed}>
     */
    public static function assistancePostProvider(): iterable
    {
        yield 'sem Classroom' => [[], null, null, null];
        yield 'Classroom que não é lista' => [['Classroom' => 'texto'], null, null, null];
        yield 'Classroom vazio' => [['Classroom' => []], null, null, null];
        yield 'tudo postado' => [
            ['Classroom' => ['assistance_type' => '1', 'modality' => '2', 'edcenso_stage_vs_modality_fk' => '14', 'name' => 'ignorado']],
            '1',
            '2',
            '14',
        ];
        yield 'tipo em lista' => [['Classroom' => ['assistance_type' => ['1']]], ['1'], null, null];
    }

    /**
     * @param array<array-key, mixed> $post
     */
    #[DataProvider('assistancePostProvider')]
    public function testTheAssistanceInputKeepsTheRawPostedValues(array $post, mixed $type, mixed $modality, mixed $stage): void
    {
        $input = ResolveAssistanceTypeInput::fromArray(ResolveAssistanceTypeInput::DEPENDENCIES, $post);

        self::assertSame($type, $input->assistanceType);
        self::assertSame($modality, $input->modality);
        self::assertSame($stage, $input->stage);
    }

    public function testTheAssistanceInputRefusesAnUnknownKind(): void
    {
        $this->expectException(ValidationFailedException::class);

        ResolveAssistanceTypeInput::fromArray('outro', []);
    }

    public function testTheTypeOptionsFollowTheSchoolStructureAndMarkThePostedType(): void
    {
        $input = ResolveAssistanceTypeInput::fromArray(ResolveAssistanceTypeInput::TYPE_OPTIONS, ['Classroom' => ['assistance_type' => '5']]);

        $result = (new ResolveAssistanceTypeService($this->query))->handle($input, $this->user());

        self::assertSame([0, 1, 2, 3, 5], array_column($result->typeOptions, 'value'), 'a escola A só oferece o AEE.');
        self::assertSame('5', $result->postedType);
        $selected = [];
        foreach ($result->typeOptions as $option) {
            if ($option['selected']) {
                $selected[] = $option['value'];
            }
        }
        self::assertSame([5], $selected);
        self::assertSame(['schoolStructureOf'], $this->calls, 'só a estrutura da escola é lida.');
    }

    public function testASchoolWithoutStructureOffersNoTypeButKeepsThePostedValue(): void
    {
        $input = ResolveAssistanceTypeInput::fromArray(ResolveAssistanceTypeInput::TYPE_OPTIONS, ['Classroom' => ['assistance_type' => '3']]);

        $result = (new ResolveAssistanceTypeService($this->query))->handle($input, $this->user('99000004'));

        self::assertSame([], $result->typeOptions);
        self::assertSame('3', $result->postedType);
    }

    public function testASessionWithoutSchoolOffersNoType(): void
    {
        $input = ResolveAssistanceTypeInput::fromArray(ResolveAssistanceTypeInput::TYPE_OPTIONS, []);

        $result = (new ResolveAssistanceTypeService($this->query))->handle($input, $this->user(null));

        self::assertSame([], $result->typeOptions);
        self::assertNull($result->postedType);
        self::assertSame([], $this->calls);
    }

    /**
     * @return iterable<string, array{int, bool, bool, list<int>, bool}>
     */
    public static function dependenciesProvider(): iterable
    {
        // tipo, MaisEdu, AeeActivity, ids de etapa devolvidos (do catálogo 1, 2, 14, 38, 41, 56, 65), StageEmpty
        yield 'tipo 0' => [0, false, true, [1, 2, 14, 38, 41, 56, 65], false];
        yield 'tipo 1' => [1, true, true, [1, 2, 65], false];
        yield 'tipo 2' => [2, false, true, [14, 38, 41, 65], false];
        yield 'tipo 3' => [3, false, true, [14, 38, 41, 65], false];
        yield 'tipo 4' => [4, false, true, [], true];
        yield 'tipo 5' => [5, true, false, [], true];
    }

    /**
     * @param list<int> $stageIds
     */
    #[DataProvider('dependenciesProvider')]
    public function testTheDependenciesFollowTheAssistanceType(int $type, bool $maisEdu, bool $aeeActivity, array $stageIds, bool $stageEmpty): void
    {
        $input = ResolveAssistanceTypeInput::fromArray(ResolveAssistanceTypeInput::DEPENDENCIES, ['Classroom' => ['assistance_type' => (string) $type]]);

        $result = (new ResolveAssistanceTypeService($this->query))->handle($input, $this->user());

        self::assertSame($maisEdu, $result->maisEdu);
        self::assertSame($aeeActivity, $result->aeeActivity);
        self::assertSame($stageIds, array_column($result->stages, 'id'));
        self::assertSame($stageEmpty, $result->stageEmpty);
        self::assertSame([1, 2, 3], array_column($result->modalities, 'value'), 'as três modalidades saem para qualquer tipo (defeito preservado).');
        self::assertSame($stageEmpty ? [] : ['stages'], $this->calls, 'tipo sem etapa nem consulta o catálogo.');
    }

    public function testThePostedStageAndModalityAreMarkedAsSelected(): void
    {
        $input = ResolveAssistanceTypeInput::fromArray(
            ResolveAssistanceTypeInput::DEPENDENCIES,
            ['Classroom' => ['assistance_type' => '0', 'edcenso_stage_vs_modality_fk' => '014', 'modality' => '3']],
        );

        $result = (new ResolveAssistanceTypeService($this->query))->handle($input, $this->user());

        $stages = [];
        foreach ($result->stages as $stage) {
            if ($stage['selected']) {
                $stages[] = $stage['id'];
            }
        }
        $modalities = [];
        foreach ($result->modalities as $modality) {
            if ($modality['selected']) {
                $modalities[] = $modality['value'];
            }
        }
        self::assertSame([14], $stages, '"014" == 14 no legado.');
        self::assertSame([3], $modalities);
    }

    public function testAnAbsentTypeListsEveryStageLikeTypeZero(): void
    {
        $input = ResolveAssistanceTypeInput::fromArray(ResolveAssistanceTypeInput::DEPENDENCIES, []);

        $result = (new ResolveAssistanceTypeService($this->query))->handle($input, $this->user());

        self::assertSame([1, 2, 14, 38, 41, 56, 65], array_column($result->stages, 'id'));
        self::assertFalse($result->maisEdu);
        self::assertTrue($result->aeeActivity);
        self::assertFalse($result->stageEmpty);
    }

    // ---- ListStageAndCalendarOptions ----

    /**
     * @return iterable<string, array{array<array-key, mixed>, int}>
     */
    public static function validStagePostProvider(): iterable
    {
        yield 'inteiro em texto' => [['id' => '14'], 14];
        yield 'zero à esquerda' => [['id' => '014'], 14];
        yield 'inteiro' => [['id' => 19], 19];
        yield 'zero' => [['id' => '0'], 0];
    }

    /**
     * @param array<array-key, mixed> $post
     */
    #[DataProvider('validStagePostProvider')]
    public function testTheStageInputAcceptsAnInteger(array $post, int $expected): void
    {
        self::assertSame($expected, ListStageAndCalendarOptionsInput::fromArray($post)->stageId);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>}>
     */
    public static function invalidStagePostProvider(): iterable
    {
        yield 'ausente' => [[]];
        yield 'nulo' => [['id' => null]];
        yield 'vazio' => [['id' => '']];
        yield 'texto' => [['id' => 'abc']];
        yield 'negativo' => [['id' => '-1']];
        yield 'decimal' => [['id' => '1.5']];
        yield 'lista' => [['id' => ['14']]];
        yield 'booleano falso' => [['id' => false]];
    }

    /**
     * @param array<array-key, mixed> $post
     */
    #[DataProvider('invalidStagePostProvider')]
    public function testTheStageInputRefusesAnythingThatIsNotAnInteger(array $post): void
    {
        $this->expectException(ValidationFailedException::class);

        ListStageAndCalendarOptionsInput::fromArray($post);
    }

    public function testTheStageOptionsAreReadForTheStageAndTheYearOfTheSession(): void
    {
        $result = (new ListStageAndCalendarOptionsService($this->query))->handle(new ListStageAndCalendarOptionsInput(14), $this->user());

        self::assertSame([['id' => 3, 'name' => 'Matemática']], $result->disciplines);
        self::assertSame([['id' => 7, 'title' => 'Calendário']], $result->calendars);
        self::assertSame(['disciplinesOfStage:14:2026', 'calendarsOfStage:14:2026'], $this->calls);
    }

    public function testAYearlessSessionListsNothing(): void
    {
        $result = (new ListStageAndCalendarOptionsService($this->query))->handle(new ListStageAndCalendarOptionsInput(14), $this->user(self::SCHOOL, null));

        self::assertSame([], $result->disciplines);
        self::assertSame([], $result->calendars);
        self::assertSame([], $this->calls);
    }

    // ---- ListComplementaryActivities ----

    /**
     * @return iterable<string, array{array<array-key, mixed>, list<int>}>
     */
    public static function complementaryPostProvider(): iterable
    {
        yield 'sem Classroom' => [[], []];
        yield 'Classroom que não é lista' => [['Classroom' => 'x'], []];
        yield 'nenhuma' => [['Classroom' => []], []];
        yield 'uma' => [['Classroom' => ['complementary_activity_type_1' => '10101']], [10101]];
        yield 'seis' => [
            ['Classroom' => [
                'complementary_activity_type_1' => '10101',
                'complementary_activity_type_2' => '10102',
                'complementary_activity_type_3' => '10103',
                'complementary_activity_type_4' => '10999',
                'complementary_activity_type_5' => '11001',
                'complementary_activity_type_6' => '11002',
            ]],
            [10101, 10102, 10103, 10999, 11001, 11002],
        ];
        yield 'só texto não numérico' => [['Classroom' => ['complementary_activity_type_1' => 'abc']], []];
        yield 'misturadas' => [
            ['Classroom' => [
                'complementary_activity_type_1' => '1 OR 1=1',
                'complementary_activity_type_2' => '10102',
                'complementary_activity_type_3' => '-1',
                'complementary_activity_type_4' => '',
                'complementary_activity_type_5' => ['10103'],
                'complementary_activity_type_6' => 10103,
            ]],
            [10102, 10103],
        ];
        yield 'coluna sete é ignorada' => [['Classroom' => ['complementary_activity_type_7' => '10101']], []];
    }

    /**
     * @param array<array-key, mixed> $post
     * @param list<int>               $expected
     */
    #[DataProvider('complementaryPostProvider')]
    public function testTheComplementaryInputKeepsOnlyIntegerChoices(array $post, array $expected): void
    {
        self::assertSame($expected, ListComplementaryActivitiesInput::fromArray($post)->selectedIds);
    }

    public function testTheComplementaryActivitiesLeaveOutTheChosenOnes(): void
    {
        $input = ListComplementaryActivitiesInput::fromArray(['Classroom' => ['complementary_activity_type_1' => '10102']]);

        $result = (new ListComplementaryActivitiesService($this->query))->handle($input, $this->user());

        self::assertSame([10101, 10103], array_column($result->options, 'id'));
        self::assertSame([10102], $this->lastExcluded);
    }

    public function testWithoutChoicesTheWholeCatalogComesBack(): void
    {
        $result = (new ListComplementaryActivitiesService($this->query))->handle(ListComplementaryActivitiesInput::fromArray([]), $this->user());

        self::assertSame([10101, 10102, 10103], array_column($result->options, 'id'));
        self::assertSame([], $this->lastExcluded);
    }

    // ---- GetShiftTimes ----

    /**
     * @return iterable<string, array{string, string|null, string|null}>
     */
    public static function shiftProvider(): iterable
    {
        yield 'manhã' => ['M', '07:30:00', '11:30:00'];
        yield 'tarde' => ['T', '13:00:00', '17:00:00'];
        yield 'noite (final sem horário)' => ['N', '19:00:00', null];
        yield 'integral' => ['I', '07:00:00', '17:00:00'];
    }

    #[DataProvider('shiftProvider')]
    public function testEachShiftReadsItsOwnPairOfColumns(string $turn, ?string $first, ?string $last): void
    {
        $input = GetShiftTimesInput::fromArray(['Classroom' => ['turn' => $turn]]);

        $result = (new GetShiftTimesService($this->query))->handle($input, $this->user());

        self::assertSame($first, $result->first);
        self::assertSame($last, $result->last);
        self::assertSame(['shiftTimesOf'], $this->calls);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>}>
     */
    public static function noShiftPostProvider(): iterable
    {
        yield 'sem Classroom' => [[]];
        yield 'Classroom que não é lista' => [['Classroom' => 'M']];
        yield 'sem turn' => [['Classroom' => []]];
        yield 'turn nulo' => [['Classroom' => ['turn' => null]]];
        yield 'turn vazio' => [['Classroom' => ['turn' => '']]];
        yield 'turn desconhecido' => [['Classroom' => ['turn' => 'X']]];
        yield 'turn minúsculo' => [['Classroom' => ['turn' => 'm']]];
        yield 'turn em lista' => [['Classroom' => ['turn' => ['M']]]];
    }

    /**
     * @param array<array-key, mixed> $post
     */
    #[DataProvider('noShiftPostProvider')]
    public function testWithoutAKnownShiftTheAnswerIsTheColonAndNothingIsRead(array $post): void
    {
        $result = (new GetShiftTimesService($this->query))->handle(GetShiftTimesInput::fromArray($post), $this->user('99000004'));

        self::assertSame(':', $result->first);
        self::assertSame(':', $result->last);
        self::assertSame([], $this->calls, 'turno desconhecido não consulta o banco, mesmo numa escola sem configuração.');
    }

    /**
     * @return iterable<string, array{string, string|null, string, string}>
     */
    public static function missingConfigurationProvider(): iterable
    {
        yield 'manhã' => ['M', '99000003', 'morning_initial', 'morning_final'];
        yield 'tarde' => ['T', '99000003', 'afternoom_initial', 'afternoom_final'];
        yield 'noite' => ['N', '99000003', 'night_initial', 'night_final'];
        yield 'integral' => ['I', '99000003', 'allday_initial', 'allday_final'];
        yield 'sem escola na sessão' => ['M', null, 'morning_initial', 'morning_final'];
    }

    #[DataProvider('missingConfigurationProvider')]
    public function testAKnownShiftWithoutConfigurationKeepsTheLegacyWarningsAndAnswersNull(string $turn, ?string $school, string $initial, string $final): void
    {
        $input = GetShiftTimesInput::fromArray(['Classroom' => ['turn' => $turn]]);

        $warnings = [];
        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            $warnings[] = [$severity, $message];

            return true;
        });

        try {
            $result = (new GetShiftTimesService($this->query))->handle($input, $this->user($school));
        } finally {
            restore_error_handler();
        }

        self::assertNull($result->first);
        self::assertNull($result->last);
        self::assertSame(
            [
                [E_WARNING, 'Attempt to read property "' . $initial . '" on null'],
                [E_WARNING, 'Attempt to read property "' . $final . '" on null'],
            ],
            $warnings,
            'o aviso é o E_WARNING nativo do PHP 8, um por campo, como o legado.',
        );
    }
}
