<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Application;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tag\Classroom\Application\GetShiftTimesInput;
use Tag\Classroom\Application\GetShiftTimesService;
use Tag\Classroom\Application\ListClassroomGradeRulesInput;
use Tag\Classroom\Application\ListClassroomGradeRulesService;
use Tag\Classroom\Application\ListStageAndCalendarOptionsInput;
use Tag\Classroom\Application\ListStageAndCalendarOptionsService;
use Tag\Classroom\Infrastructure\Yii\ClassroomLookupQuery;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;

use function array_column;
use function restore_error_handler;
use function set_error_handler;

/**
 * Os três services ativos de consulta do formulário da turma (R4-CLASSROOM-16 / #1523) com a `ClassroomLookupQuery`
 * trocada por um dublê em memória: nenhum banco e nenhum Yii.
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

    /** @var array<string, array<string, string|null>> */
    public array $times = [];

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

            public function shiftTimesOf(string $school): ?array
            {
                $this->test->calls[] = 'shiftTimesOf';

                return $this->test->times[$school] ?? null;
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

    public function testAYearlessSessionReturnsEmptyAvailableGradeRules(): void
    {
        // Issue #1527: sessão sem year devolve available vazio (alinhado a ListStageAndCalendarOptionsService).
        $result = (new ListClassroomGradeRulesService($this->query))->handle(new ListClassroomGradeRulesInput(10), $this->user(self::SCHOOL, null));

        self::assertSame([1, 5], array_column($result->selected, 'id'));
        self::assertSame([], $result->available);
        self::assertNotContains('gradeRulesOfYear', $this->calls);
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
     * @return iterable<string, array{string, string|null}>
     */
    public static function missingConfigurationProvider(): iterable
    {
        yield 'manhã' => ['M', '99000003'];
        yield 'tarde' => ['T', '99000003'];
        yield 'noite' => ['N', '99000003'];
        yield 'integral' => ['I', '99000003'];
        yield 'sem escola na sessão' => ['M', null];
    }

    #[DataProvider('missingConfigurationProvider')]
    public function testAKnownShiftWithoutConfigurationReturnsNullWithoutWarnings(string $turn, ?string $school): void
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
        self::assertSame([], $warnings, 'sem SchoolConfiguration devolve null sem emitir E_WARNING (#1466).');
    }
}
