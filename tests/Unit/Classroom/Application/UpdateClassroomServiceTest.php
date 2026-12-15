<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Application;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\Classroom\Application\ClassroomAuditLog;
use Tag\Classroom\Application\TeachingAssignmentInput;
use Tag\Classroom\Application\UpdateClassroomInput;
use Tag\Classroom\Application\UpdateClassroomResult;
use Tag\Classroom\Application\UpdateClassroomService;
use Tag\Classroom\Infrastructure\Yii\ClassroomGradeRulesRepository;
use Tag\Classroom\Infrastructure\Yii\ClassroomWriteRepository;
use Tag\Classroom\Infrastructure\Yii\TeachingDataWriteRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Tests\Support\Fakes\FakeTransactionManager;

use function array_fill;
use function count;

final class UpdateClassroomServiceTest extends TestCase
{
    private FakeTransactionManager $transactions;

    /** @var list<string> */
    private array $events = [];

    private ClassroomWriteRepository $classrooms;

    private TeachingDataWriteRepository $teaching;

    private ClassroomGradeRulesRepository $gradeRules;

    private ClassroomAuditLog $audit;

    /** @var array{school: string|null, name: string|null, calendarFk: int|string|null, aee: bool, complementaryActivity: bool, schooling: bool, stageFk: int|string|null, hasWeekDay: bool}|null */
    private ?array $state = null;

    /** @var array<string, list<string>> */
    private array $classroomErrors = [];

    /** @var list<array<string, list<string>>>|null */
    private ?array $teachingErrors = null;

    private bool $classroomUpdated = true;

    private bool $teachingReplaced = true;

    private int|string|null $storedRule = 4;

    /** @var array<string, mixed> */
    private array $lastForm = [];

    /** @var array<string, mixed> */
    private array $lastComputed = [];

    /** @var array<int, mixed> */
    private array $lastGradeRules = [];

    /** @var array<int, mixed> */
    private array $lastTeachingReplace = [];

    /** @var array<int, mixed> */
    private array $lastStateRequest = [];

    protected function setUp(): void
    {
        parent::setUp();

        $test = $this;
        $this->transactions = new FakeTransactionManager();
        $this->events = [];
        $this->state = [
            'school' => '99000002',
            'name' => 'Turma A',
            'calendarFk' => 7,
            'aee' => false,
            'complementaryActivity' => false,
            'schooling' => true,
            'stageFk' => '14',
            'hasWeekDay' => true,
        ];
        $this->classroomErrors = [];
        $this->teachingErrors = null;
        $this->classroomUpdated = true;
        $this->teachingReplaced = true;
        $this->storedRule = 4;

        $this->classrooms = new class ($test) extends ClassroomWriteRepository {
            public function __construct(private readonly UpdateClassroomServiceTest $test)
            {
            }

            public function stateForUpdate(int $classroomId, array $formAttributes): ?array
            {
                $this->test->record('classroom.state');
                $this->test->rememberStateRequest([$classroomId, $formAttributes]);

                return $this->test->stateForFake();
            }

            public function validateUpdate(int $classroomId, array $formAttributes, array $computedAttributes): array
            {
                $this->test->record('classroom.validate');

                return $this->test->classroomErrorsForFake();
            }

            public function update(int $classroomId, array $formAttributes, array $computedAttributes): bool
            {
                $this->test->record('classroom.update');
                $this->test->rememberClassroom($formAttributes, $computedAttributes);

                return $this->test->classroomUpdatedForFake();
            }

            public function weekDaysRequiredErrors(): array
            {
                return ['week_days_sunday' => ['Week Days cannot be blank']];
            }

            public function assistanceTypeRequiredErrors(): array
            {
                return ['assistance_type' => ['Assistance Type cannot be blank']];
            }
        };

        $this->teaching = new class ($test) extends TeachingDataWriteRepository {
            public function __construct(private readonly UpdateClassroomServiceTest $test)
            {
            }

            public function validateForUpdate(int $classroomId, ?string $school, array $assignments): array
            {
                $this->test->record('teaching.validate');

                return $this->test->teachingErrorsForFake(count($assignments));
            }

            public function validateCurricularMatrices(string|int|null $stageFk, ?int $year, array $assignments): array
            {
                return array_fill(0, count($assignments), []);
            }

            public function replaceAll(int $classroomId, ?string $school, string|int|null $stageFk, ?int $year, array $assignments): bool
            {
                $this->test->record('teaching.replace');
                $this->test->rememberTeachingReplace([$classroomId, $school, $stageFk, $year, count($assignments)]);

                return $this->test->teachingReplacedForFake();
            }
        };

        $this->gradeRules = new class ($test) extends ClassroomGradeRulesRepository {
            public function __construct(private readonly UpdateClassroomServiceTest $test)
            {
            }

            public function firstRuleOf(int $classroomId): int|string|null
            {
                $this->test->record('gradeRules.first');

                return $this->test->storedRuleForFake();
            }

            public function allRulesOf(int $classroomId): array
            {
                $this->test->record('gradeRules.first');
                $rule = $this->test->storedRuleForFake();

                return $rule === null ? [] : [$rule];
            }

            public function plannedRulesFor(int $classroomId, string|int|null $stageFk, ?string $mainRule, array $stageRules): array
            {
                return [$mainRule];
            }

            public function replace(int $classroomId, string|int|null $stageFk, ?string $mainRule, array $stageRules): void
            {
                $this->test->record('gradeRules.replace');
                $this->test->rememberGradeRules([$classroomId, $stageFk, $mainRule, $stageRules]);
            }
        };

        $this->audit = new class ($test) implements ClassroomAuditLog {
            public function __construct(private readonly UpdateClassroomServiceTest $test)
            {
            }

            public function created(int $classroomId, ?string $name): void
            {
                $this->test->record("audit.created:{$classroomId}:{$name}");
            }

            public function updated(int $classroomId, ?string $name): void
            {
                $this->test->record("audit.updated:{$classroomId}:{$name}");
            }

            public function calendarChanged(int $classroomId, ?string $name): void
            {
                $this->test->record("audit.calendar:{$classroomId}:{$name}");
            }

            public function gradeRuleChanged(int $classroomId, ?string $name): void
            {
                $this->test->record("audit.gradeRule:{$classroomId}:{$name}");
            }

            public function aeeRecordsDeleted(int $classroomId, ?string $name, int $deletedCount): void
            {
            }

            public function deleted(int $classroomId, ?string $name): void
            {
            }
        };
    }

    public function record(string $event): void
    {
        $this->events[] = $event;
    }

    /**
     * @return array{school: string|null, name: string|null, calendarFk: int|string|null, aee: bool, complementaryActivity: bool, schooling: bool, stageFk: int|string|null, hasWeekDay: bool}|null
     */
    public function stateForFake(): ?array
    {
        return $this->state;
    }

    /**
     * @return array<string, list<string>>
     */
    public function classroomErrorsForFake(): array
    {
        return $this->classroomErrors;
    }

    /**
     * @return list<array<string, list<string>>>
     */
    public function teachingErrorsForFake(int $count): array
    {
        return $this->teachingErrors ?? array_fill(0, $count, []);
    }

    public function classroomUpdatedForFake(): bool
    {
        return $this->classroomUpdated;
    }

    public function teachingReplacedForFake(): bool
    {
        return $this->teachingReplaced;
    }

    public function storedRuleForFake(): int|string|null
    {
        return $this->storedRule;
    }

    /**
     * @param array<int, mixed> $args
     */
    public function rememberStateRequest(array $args): void
    {
        $this->lastStateRequest = $args;
    }

    /**
     * @param array<string, mixed> $form
     * @param array<string, mixed> $computed
     */
    public function rememberClassroom(array $form, array $computed): void
    {
        $this->lastForm = $form;
        $this->lastComputed = $computed;
    }

    /**
     * @param array<int, mixed> $args
     */
    public function rememberGradeRules(array $args): void
    {
        $this->lastGradeRules = $args;
    }

    /**
     * @param array<int, mixed> $args
     */
    public function rememberTeachingReplace(array $args): void
    {
        $this->lastTeachingReplace = $args;
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function withState(array $changes): void
    {
        self::assertNotNull($this->state);
        $this->state = $changes + $this->state;
    }

    private function service(): UpdateClassroomService
    {
        return new UpdateClassroomService($this->classrooms, $this->teaching, $this->gradeRules, $this->transactions, $this->audit);
    }

    private function user(?string $school = '99000002', ?int $year = 2026): UserContext
    {
        return new UserContext(userId: 7, isMachine: false, school: $school, year: $year, roles: ['admin'], scopes: []);
    }

    /**
     * @param array<string, mixed>          $classroom
     * @param array<array-key, mixed>       $disciplines
     * @param list<TeachingAssignmentInput> $teachers
     * @param array<int, string>            $stageRules
     */
    private function input(array $classroom = [], array $disciplines = [3 => 2], array $teachers = [], ?string $rule = '4', array $stageRules = [], ?string $calendar = '7'): UpdateClassroomInput
    {
        return new UpdateClassroomInput(
            classroomId: 40,
            classroom: $classroom + ['name' => 'Turma A', 'schooling' => '1', 'week_days_monday' => '1'],
            calendarFk: $calendar,
            disciplines: $disciplines,
            teachingData: $teachers,
            gradeRule: $rule,
            stageGradeRules: $stageRules,
        );
    }

    private function teacher(?int $role = 1): TeachingAssignmentInput
    {
        return new TeachingAssignmentInput(5, $role, 1, 1, [3], '000000000005');
    }

    public function testUpdatesInsideOneTransactionInTheLegacyOrder(): void
    {
        $result = $this->service()->handle($this->input(teachers: [$this->teacher()], stageRules: [22 => '9']), $this->user());

        self::assertTrue($result->wasUpdated());
        self::assertSame('success', $result->flash);
        self::assertSame('Turma atualizada com sucesso!', $result->message);
        self::assertSame([], $result->errors);
        self::assertSame([
            'classroom.state',
            'classroom.validate',
            'teaching.validate',
            'gradeRules.first',
            'classroom.update',
            'gradeRules.replace',
            'teaching.replace',
            'audit.updated:40:Turma A',
        ], $this->events);
        self::assertSame(1, $this->transactions->calls);
        self::assertSame(1, $this->transactions->completed);
        self::assertSame(0, $this->transactions->failed);
        self::assertSame([40, '14', '4', [22 => '9']], $this->lastGradeRules);
        self::assertSame([40, '99000002', '14', 2026, 1], $this->lastTeachingReplace);
    }

    public function testCalendarAndGradeRuleLogsComeBeforeTheTeachersAndTheUpdateLog(): void
    {
        $this->service()->handle($this->input(rule: '5', calendar: '8', teachers: [$this->teacher()]), $this->user());

        self::assertSame([
            'classroom.update',
            'gradeRules.replace',
            'audit.calendar:40:Turma A',
            'audit.gradeRule:40:Turma A',
            'teaching.replace',
            'audit.updated:40:Turma A',
        ], $this->afterValidation());
    }

    public function testTheLogDecisionKeepsTheLooseComparisonOfTheLegacy(): void
    {
        // O id gravado (inteiro) e o texto do POST valem o mesmo: nenhum log de troca.
        $this->service()->handle($this->input(rule: '4', calendar: '7'), $this->user());
        self::assertNotContains('audit.calendar:40:Turma A', $this->events);
        self::assertNotContains('audit.gradeRule:40:Turma A', $this->events);

        // Sem regra gravada e sem regra postada: nada mudou (null == null).
        $this->events = [];
        $this->storedRule = null;
        $this->service()->handle($this->input(rule: null), $this->user());
        self::assertNotContains('audit.gradeRule:40:Turma A', $this->events);

        // Sem regra gravada e com regra postada: mudou.
        $this->events = [];
        $this->service()->handle($this->input(rule: '4'), $this->user());
        self::assertContains('audit.gradeRule:40:Turma A', $this->events);
    }

    public function testClassroomThatDoesNotExistIsNotFoundAndNothingIsWritten(): void
    {
        $this->state = null;

        try {
            $this->service()->handle($this->input(), $this->user());
            self::fail('Era esperada NotFoundException.');
        } catch (NotFoundException) {
            self::assertSame(['classroom.state'], $this->events);
            self::assertSame(0, $this->transactions->calls);
        }
    }

    public function testClassroomOfAnotherSchoolIsNotFoundAndNothingIsWritten(): void
    {
        $this->withState(['school' => '11111111']);

        try {
            $this->service()->handle($this->input(), $this->user('99000002'));
            self::fail('Era esperada NotFoundException.');
        } catch (NotFoundException) {
            self::assertSame(['classroom.state'], $this->events);
            self::assertSame(0, $this->transactions->calls);
        }
    }

    public function testSessionWithoutSchoolNeverMatchesAStoredSchool(): void
    {
        $this->expectException(NotFoundException::class);

        $this->service()->handle($this->input(), $this->user(null));
    }

    public function testTheStoredSchoolIsUsedForTheTeacherLinksAndTheComputedColumnsNeverCarryASchool(): void
    {
        $this->service()->handle($this->input(teachers: [$this->teacher()]), $this->user());

        self::assertSame('99000002', $this->lastTeachingReplace[1]);
        self::assertArrayNotHasKey('school_inep_fk', $this->lastComputed);
        self::assertArrayNotHasKey('school_inep_fk', $this->lastForm);
        self::assertSame('7', $this->lastComputed['calendar_fk']);
    }

    public function testAssistanceTypeFollowsThePrecedenceOverTheEffectiveFlagsAndRejectsWhenMissing(): void
    {
        $cases = [
            'aee' => [['aee' => true, 'complementaryActivity' => true, 'schooling' => true], 5],
            'complementary' => [['aee' => false, 'complementaryActivity' => true, 'schooling' => true], 4],
            'schooling' => [['aee' => false, 'complementaryActivity' => false, 'schooling' => true], 0],
        ];

        foreach ($cases as $label => [$flags, $expected]) {
            $this->withState($flags);
            $result = $this->service()->handle($this->input(), $this->user());

            self::assertTrue($result->wasUpdated(), $label);
            self::assertSame($expected, $this->lastComputed['assistance_type'], $label);
        }

        $this->withState(['aee' => false, 'complementaryActivity' => false, 'schooling' => false]);
        $rejected = $this->service()->handle($this->input(), $this->user());
        self::assertFalse($rejected->wasUpdated());
        self::assertArrayHasKey('assistance_type', $rejected->errors);
        self::assertNull($rejected->computedAttributes['assistance_type']);
    }

    public function testTheFormIsAssignedBeforeTheEffectiveStateIsRead(): void
    {
        $this->service()->handle($this->input(['aee' => '1']), $this->user());

        self::assertSame(40, $this->lastStateRequest[0]);
        $request = $this->lastStateRequest[1];
        self::assertIsArray($request);
        self::assertSame('1', $request['aee']);
        self::assertArrayHasKey('complementary_activity_type_1', $request);
    }

    public function testDisciplinesAreNulledForTheNullingStagesAndForAeeAndComplementary(): void
    {
        foreach (['1', '2', '3', '65', 65, ' 3'] as $stage) {
            $this->withState(['stageFk' => $stage]);
            $this->service()->handle($this->input(disciplines: [3 => 2]), $this->user());

            self::assertNull($this->lastComputed['discipline_mathematics'], 'etapa ' . $stage);
            self::assertNull($this->lastComputed['discipline_arts'], 'etapa ' . $stage);
        }

        foreach (['aee' => ['aee' => true, 'complementaryActivity' => false], 'complementary' => ['aee' => false, 'complementaryActivity' => true]] as $label => $flags) {
            $this->withState(['stageFk' => '14'] + $flags);
            $this->service()->handle($this->input(disciplines: [3 => 2]), $this->user());

            self::assertNull($this->lastComputed['discipline_mathematics'], $label);
        }
    }

    public function testDisciplinesKeepTheScreenValueOrZeroOtherwise(): void
    {
        foreach (['14', null, '', 'abc', '1.5', 14] as $stage) {
            $this->withState(['stageFk' => $stage]);
            $this->service()->handle($this->input(disciplines: [3 => 2, 6 => '1']), $this->user());

            self::assertSame(2, $this->lastComputed['discipline_mathematics'], 'etapa ' . ($stage ?? 'null'));
            self::assertSame(1, $this->lastComputed['discipline_language_portuguese_literature']);
            self::assertSame(0, $this->lastComputed['discipline_arts']);
        }
    }

    public function testComplementaryActivitiesAreDistributedAcrossTheSixColumns(): void
    {
        $this->service()->handle($this->input([
            'complementary_activity_type_1' => ['10101', '10102'],
            'complementary_activity_type_4' => 'ignored',
        ]), $this->user());

        self::assertSame('10101', $this->lastForm['complementary_activity_type_1']);
        self::assertSame('10102', $this->lastForm['complementary_activity_type_2']);
        for ($slot = 3; $slot <= 6; ++$slot) {
            self::assertNull($this->lastForm['complementary_activity_type_' . $slot], "slot {$slot}");
        }
    }

    public function testWithoutComplementaryListAllSixColumnsAreNull(): void
    {
        $this->service()->handle($this->input(), $this->user());

        for ($slot = 1; $slot <= 6; ++$slot) {
            self::assertNull($this->lastForm['complementary_activity_type_' . $slot], "slot {$slot}");
        }
    }

    public function testNoWeekDayRejectsWithoutValidatingOrWritingAnything(): void
    {
        $this->withState(['hasWeekDay' => false]);

        $result = $this->service()->handle($this->input(teachers: [$this->teacher()]), $this->user());

        self::assertFalse($result->wasUpdated());
        self::assertNull($result->flash);
        self::assertSame(['week_days_sunday' => ['Week Days cannot be blank']], $result->errors);
        self::assertSame([], $result->teachingDataErrors);
        self::assertSame(['classroom.state'], $this->events);
        self::assertSame(0, $this->transactions->calls);
    }

    public function testInvalidClassroomIsRejectedWithItsErrorsAndNothingIsWritten(): void
    {
        $this->classroomErrors = ['name' => ['Name cannot be blank.']];

        $result = $this->service()->handle($this->input(teachers: [$this->teacher()]), $this->user());

        self::assertFalse($result->wasUpdated());
        self::assertSame(['name' => ['Name cannot be blank.']], $result->errors);
        self::assertSame([], $result->teachingDataErrors);
        self::assertSame(['classroom.state', 'classroom.validate'], $this->events);
        self::assertSame(0, $this->transactions->calls);
    }

    public function testInvalidTeacherLinkRejectsEverythingBeforeAnyWriteAndKeepsTheOldLinks(): void
    {
        // Decisão do usuário em 2026-12-11 (pergunta 3 do épico R4-CLASSROOM; issues #1426 e #1445): o legado apagava os
        // vínculos antigos e gravava a turma antes de validar os novos.
        $this->teachingErrors = [[], ['role' => ['Role cannot be blank.']]];

        $result = $this->service()->handle($this->input(teachers: [$this->teacher(), $this->teacher(null)], rule: '5', calendar: '8'), $this->user());

        self::assertFalse($result->wasUpdated());
        self::assertSame([], $result->errors);
        self::assertSame([[], ['role' => ['Role cannot be blank.']]], $result->teachingDataErrors);
        self::assertSame(['classroom.state', 'classroom.validate', 'teaching.validate'], $this->events);
        self::assertSame(0, $this->transactions->calls);
    }

    public function testRejectedResultKeepsTheAttemptedAttributesForTheForm(): void
    {
        $this->classroomErrors = ['name' => ['x']];

        $result = $this->service()->handle($this->input(['name' => 'Turma Z']), $this->user());

        self::assertSame('Turma Z', $result->formAttributes['name']);
        self::assertSame('7', $result->computedAttributes['calendar_fk']);
        self::assertSame(0, $result->computedAttributes['assistance_type']);
    }

    public function testFailureToSaveTheClassroomRollsBackAndRejects(): void
    {
        $this->classroomUpdated = false;

        $result = $this->service()->handle($this->input(teachers: [$this->teacher()]), $this->user());

        self::assertFalse($result->wasUpdated());
        self::assertSame(1, $this->transactions->calls);
        self::assertSame(1, $this->transactions->failed);
        self::assertSame(0, $this->transactions->completed);
        self::assertSame(['classroom.update'], $this->afterValidation());
    }

    public function testFailureToSaveTeacherLinksRollsBackAndSkipsTheUpdateLog(): void
    {
        $this->teachingReplaced = false;

        $result = $this->service()->handle($this->input(teachers: [$this->teacher()]), $this->user());

        self::assertFalse($result->wasUpdated());
        self::assertSame(1, $this->transactions->failed);
        self::assertNotContains('audit.updated:40:Turma A', $this->events);
    }

    public function testUnexpectedExceptionsPropagateAfterRollback(): void
    {
        $failing = new class () extends ClassroomGradeRulesRepository {
            public function firstRuleOf(int $classroomId): int|string|null
            {
                return 4;
            }

            public function allRulesOf(int $classroomId): array
            {
                return [4];
            }

            public function plannedRulesFor(int $classroomId, string|int|null $stageFk, ?string $mainRule, array $stageRules): array
            {
                return [$mainRule];
            }

            public function replace(int $classroomId, string|int|null $stageFk, ?string $mainRule, array $stageRules): void
            {
                throw new RuntimeException('db down');
            }
        };
        $service = new UpdateClassroomService($this->classrooms, $this->teaching, $failing, $this->transactions, $this->audit);

        try {
            $service->handle($this->input(), $this->user());
            self::fail('Era esperada RuntimeException.');
        } catch (RuntimeException $e) {
            self::assertSame('db down', $e->getMessage());
        }
        self::assertSame(1, $this->transactions->failed);
    }

    public function testResultNamedConstructors(): void
    {
        $updated = UpdateClassroomResult::updated(['a' => 1], ['b' => 2]);
        $rejected = UpdateClassroomResult::rejected(['x' => ['y']], [[]], ['a' => 1], ['b' => 2]);

        self::assertTrue($updated->wasUpdated());
        self::assertFalse($rejected->wasUpdated());
        self::assertSame([[]], $rejected->teachingDataErrors);
        self::assertSame(['b' => 2], $updated->computedAttributes);
    }

    /**
     * Os eventos depois das validações (a partir da primeira escrita).
     *
     * @return list<string>
     */
    private function afterValidation(): array
    {
        $writes = [];
        $started = false;
        foreach ($this->events as $event) {
            $started = $started || $event === 'classroom.update';
            if ($started) {
                $writes[] = $event;
            }
        }

        return $writes;
    }
}
