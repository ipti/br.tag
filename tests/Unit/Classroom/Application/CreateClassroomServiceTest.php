<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Classroom\Application;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\Classroom\Application\ClassroomAuditLog;
use Tag\Classroom\Application\CreateClassroomInput;
use Tag\Classroom\Application\CreateClassroomResult;
use Tag\Classroom\Application\CreateClassroomService;
use Tag\Classroom\Application\TeachingAssignmentInput;
use Tag\Classroom\Infrastructure\Yii\ClassroomGradeRulesRepository;
use Tag\Classroom\Infrastructure\Yii\ClassroomWriteRepository;
use Tag\Classroom\Infrastructure\Yii\TeachingDataWriteRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Tests\Support\Fakes\FakeTransactionManager;

final class CreateClassroomServiceTest extends TestCase
{
    private FakeTransactionManager $transactions;

    /** @var list<string> */
    private array $events = [];

    private ClassroomWriteRepository $classrooms;

    private TeachingDataWriteRepository $teaching;

    private ClassroomGradeRulesRepository $gradeRules;

    private ClassroomAuditLog $audit;

    /** @var array<string, list<string>> */
    private array $classroomErrors = [];

    /** @var list<array<string, list<string>>>|null */
    private ?array $teachingErrors = null;

    private ?int $createdId = 50;

    private bool $teachingSaved = true;

    /** @var array<string, mixed> */
    private array $lastForm = [];

    /** @var array<string, mixed> */
    private array $lastComputed = [];

    /** @var array<int, mixed> */
    private array $lastGradeRules = [];

    /** @var array<int, mixed> */
    private array $lastTeachingSave = [];

    protected function setUp(): void
    {
        parent::setUp();

        $test = $this;
        $this->transactions = new FakeTransactionManager();
        $this->events = [];
        $this->classroomErrors = [];
        $this->teachingErrors = null;
        $this->createdId = 50;
        $this->teachingSaved = true;

        $this->classrooms = new class ($test) extends ClassroomWriteRepository {
            public function __construct(private readonly CreateClassroomServiceTest $test)
            {
            }

            public function validate(array $formAttributes, array $computedAttributes): array
            {
                $this->test->record('classroom.validate');

                return $this->test->classroomErrorsForFake();
            }

            public function create(array $formAttributes, array $computedAttributes): ?int
            {
                $this->test->record('classroom.create');
                $this->test->rememberClassroom($formAttributes, $computedAttributes);

                return $this->test->createdIdForFake();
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
            public function __construct(private readonly CreateClassroomServiceTest $test)
            {
            }

            public function validate(?string $school, array $assignments): array
            {
                $this->test->record('teaching.validate');

                return $this->test->teachingErrorsForFake(count($assignments));
            }

            public function validateCurricularMatrices(string|int|null $stageFk, ?int $year, array $assignments): array
            {
                return array_fill(0, count($assignments), []);
            }

            public function saveAll(int $classroomId, ?string $school, string|int|null $stageFk, ?int $year, array $assignments): bool
            {
                $this->test->record('teaching.save');
                $this->test->rememberTeachingSave([$classroomId, $school, $stageFk, $year, count($assignments)]);

                return $this->test->teachingSavedForFake();
            }
        };

        $this->gradeRules = new class ($test) extends ClassroomGradeRulesRepository {
            public function __construct(private readonly CreateClassroomServiceTest $test)
            {
            }

            public function replace(int $classroomId, string|int|null $stageFk, ?string $mainRule, array $stageRules): void
            {
                $this->test->record('gradeRules.replace');
                $this->test->rememberGradeRules([$classroomId, $stageFk, $mainRule, $stageRules]);
            }
        };

        $this->audit = new class ($test) implements ClassroomAuditLog {
            public function __construct(private readonly CreateClassroomServiceTest $test)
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
                $this->test->record("audit.calendarChanged:{$classroomId}:{$name}");
            }

            public function gradeRuleChanged(int $classroomId, ?string $name): void
            {
                $this->test->record("audit.gradeRuleChanged:{$classroomId}:{$name}");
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

    public function createdIdForFake(): ?int
    {
        return $this->createdId;
    }

    public function teachingSavedForFake(): bool
    {
        return $this->teachingSaved;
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
    public function rememberTeachingSave(array $args): void
    {
        $this->lastTeachingSave = $args;
    }

    private function service(): CreateClassroomService
    {
        return new CreateClassroomService($this->classrooms, $this->teaching, $this->gradeRules, $this->transactions, $this->audit);
    }

    private function user(?string $school = '99000002', ?int $year = 2026): UserContext
    {
        return new UserContext(userId: 7, isMachine: false, school: $school, year: $year, roles: ['admin'], scopes: []);
    }

    /**
     * @param array<string, mixed> $classroom
     * @param array<array-key, mixed> $disciplines
     * @param list<TeachingAssignmentInput> $teachers
     * @param array<int, string> $stageRules
     */
    private function input(array $classroom = [], array $disciplines = [3 => 2], array $teachers = [], ?string $rule = '4', array $stageRules = [], ?string $postedSchool = '12345678'): CreateClassroomInput
    {
        return new CreateClassroomInput(
            classroom: $classroom + ['name' => 'Turma A', 'edcenso_stage_vs_modality_fk' => '14', 'schooling' => '1', 'week_days_monday' => '1'],
            postedSchool: $postedSchool,
            calendarFk: '7',
            disciplines: $disciplines,
            teachingData: $teachers,
            gradeRule: $rule,
            stageGradeRules: $stageRules,
        );
    }

    private function teacher(?int $role = 1): TeachingAssignmentInput
    {
        return new TeachingAssignmentInput(5, $role, 1, 1, [3]);
    }

    public function testCreatesTheClassroomInsideOneTransactionInTheLegacyOrder(): void
    {
        $result = $this->service()->handle($this->input(teachers: [$this->teacher()], stageRules: [22 => '9']), $this->user());

        self::assertTrue($result->wasCreated());
        self::assertSame(50, $result->classroomId);
        self::assertSame('success', $result->flash);
        self::assertSame('Turma adicionada com sucesso!', $result->message);
        self::assertSame([], $result->errors);
        self::assertSame([
            'classroom.validate',
            'teaching.validate',
            'classroom.create',
            'gradeRules.replace',
            'teaching.save',
            'audit.created:50:Turma A',
        ], $this->events);
        self::assertSame(1, $this->transactions->calls);
        self::assertSame(1, $this->transactions->completed);
        self::assertSame(0, $this->transactions->failed);
        self::assertSame([50, '14', '4', [22 => '9']], $this->lastGradeRules);
        self::assertSame([50, '99000002', '14', 2026, 1], $this->lastTeachingSave);
    }

    public function testSchoolAlwaysComesFromTheSessionAndPostedSchoolIsIgnored(): void
    {
        $this->service()->handle($this->input(postedSchool: '12345678'), $this->user('99000002'));

        self::assertSame('99000002', $this->lastComputed['school_inep_fk']);
        self::assertSame('7', $this->lastComputed['calendar_fk']);
        self::assertArrayNotHasKey('school_inep_fk', $this->lastForm);
    }

    public function testSessionWithoutSchoolYieldsNullSchool(): void
    {
        $this->service()->handle($this->input(), $this->user(null));

        self::assertNull($this->lastComputed['school_inep_fk']);
    }

    public function testAssistanceTypeFollowsThePrecedenceAndRejectsWhenMissing(): void
    {
        $cases = [
            'aee' => [['aee' => '1', 'complementary_activity' => '1', 'schooling' => '1'], 5],
            'complementary' => [['aee' => '0', 'complementary_activity' => '1', 'schooling' => '1'], 4],
            'schooling' => [['aee' => '', 'complementary_activity' => null, 'schooling' => '1'], 0],
        ];

        foreach ($cases as $label => [$classroom, $expected]) {
            $result = $this->service()->handle($this->input($classroom), $this->user());

            self::assertTrue($result->wasCreated(), $label);
            self::assertSame($expected, $this->lastComputed['assistance_type'], $label);
        }

        $rejected = $this->service()->handle($this->input(['schooling' => '0']), $this->user());
        self::assertFalse($rejected->wasCreated());
        self::assertArrayHasKey('assistance_type', $rejected->errors);
        self::assertNull($rejected->computedAttributes['assistance_type']);
    }

    public function testDisciplinesAreNulledOnCreationForNullingStagesAndSpecialAssistanceTypes(): void
    {
        // Issue #1438: etapa 1 (creche) e atendimento AEE anulam as colunas discipline_* na criação, como na edição.
        $result = $this->service()->handle($this->input(['edcenso_stage_vs_modality_fk' => '1', 'aee' => '1'], [3 => 2, 6 => 1]), $this->user());

        self::assertTrue($result->wasCreated());
        self::assertNull($this->lastComputed['discipline_mathematics']);
        self::assertNull($this->lastComputed['discipline_language_portuguese_literature']);
        self::assertNull($this->lastComputed['discipline_arts']);
        self::assertSame(5, $this->lastComputed['assistance_type']);
    }

    public function testComplementaryActivitiesAreDistributedAcrossTheSixColumns(): void
    {
        $this->service()->handle($this->input([
            'complementary_activity_type_1' => ['10101', '10102'],
            'complementary_activity_type_4' => 'ignored',
        ]), $this->user());

        self::assertSame('10101', $this->lastForm['complementary_activity_type_1']);
        self::assertSame('10102', $this->lastForm['complementary_activity_type_2']);
        self::assertNull($this->lastForm['complementary_activity_type_3']);
        self::assertNull($this->lastForm['complementary_activity_type_4']);
        self::assertNull($this->lastForm['complementary_activity_type_5']);
        self::assertNull($this->lastForm['complementary_activity_type_6']);
    }

    public function testWithoutComplementaryListAllSixColumnsAreNull(): void
    {
        $this->service()->handle($this->input(), $this->user());

        for ($slot = 1; $slot <= 6; ++$slot) {
            self::assertNull($this->lastForm['complementary_activity_type_' . $slot], "slot {$slot}");
        }
    }

    public function testNoWeekDayRejectsWithoutWritingAnything(): void
    {
        $result = $this->service()->handle(
            $this->input(['week_days_monday' => '0', 'week_days_sunday' => '', 'week_days_friday' => null], teachers: [$this->teacher()]),
            $this->user(),
        );

        self::assertFalse($result->wasCreated());
        self::assertNull($result->classroomId);
        self::assertNull($result->flash);
        self::assertSame(['week_days_sunday' => ['Week Days cannot be blank']], $result->errors);
        self::assertSame([], $result->teachingDataErrors);
        self::assertSame([], $this->events);
        self::assertSame(0, $this->transactions->calls);
    }

    public function testAnyWeekDayIsEnough(): void
    {
        foreach (['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'] as $day) {
            $this->events = [];
            $result = $this->service()->handle($this->input(['week_days_monday' => '0', 'week_days_' . $day => '1']), $this->user());

            self::assertTrue($result->wasCreated(), $day);
        }
    }

    public function testInvalidClassroomIsRejectedWithItsErrorsAndNothingIsWritten(): void
    {
        $this->classroomErrors = ['name' => ['Name cannot be blank.']];

        $result = $this->service()->handle($this->input(teachers: [$this->teacher()]), $this->user());

        self::assertFalse($result->wasCreated());
        self::assertSame(['name' => ['Name cannot be blank.']], $result->errors);
        self::assertSame([], $result->teachingDataErrors);
        self::assertSame(['classroom.validate'], $this->events);
        self::assertSame(0, $this->transactions->calls);
    }

    public function testInvalidTeacherLinkRejectsEverythingBeforeAnyWrite(): void
    {
        // Decisão do usuário em 2026-12-11 (pergunta 3 do épico R4-CLASSROOM): tudo ou nada. O legado deixava a turma
        // gravada, sem professores.
        $this->teachingErrors = [[], ['role' => ['Role cannot be blank.']]];

        $result = $this->service()->handle($this->input(teachers: [$this->teacher(), $this->teacher(null)]), $this->user());

        self::assertFalse($result->wasCreated());
        self::assertSame([], $result->errors);
        self::assertSame([[], ['role' => ['Role cannot be blank.']]], $result->teachingDataErrors);
        self::assertSame(['classroom.validate', 'teaching.validate'], $this->events);
        self::assertSame(0, $this->transactions->calls);
    }

    public function testRejectedResultKeepsTheAttemptedAttributesForTheForm(): void
    {
        $this->classroomErrors = ['name' => ['x']];

        $result = $this->service()->handle($this->input(['name' => 'Turma Z']), $this->user());

        self::assertSame('Turma Z', $result->formAttributes['name']);
        self::assertSame('99000002', $result->computedAttributes['school_inep_fk']);
        self::assertSame(0, $result->computedAttributes['assistance_type']);
    }

    public function testFailureToSaveTheClassroomRollsBackAndRejects(): void
    {
        $this->createdId = null;

        $result = $this->service()->handle($this->input(teachers: [$this->teacher()]), $this->user());

        self::assertFalse($result->wasCreated());
        self::assertSame(1, $this->transactions->calls);
        self::assertSame(1, $this->transactions->failed);
        self::assertSame(0, $this->transactions->completed);
        self::assertSame(['classroom.validate', 'teaching.validate', 'classroom.create'], $this->events);
    }

    public function testFailureToSaveTeacherLinksRollsBackAndSkipsTheAuditLog(): void
    {
        $this->teachingSaved = false;

        $result = $this->service()->handle($this->input(teachers: [$this->teacher()]), $this->user());

        self::assertFalse($result->wasCreated());
        self::assertSame(1, $this->transactions->failed);
        self::assertNotContains('audit.created:50:Turma A', $this->events);
    }

    public function testUnexpectedExceptionsPropagateAfterRollback(): void
    {
        $failing = new class () extends ClassroomGradeRulesRepository {
            public function replace(int $classroomId, string|int|null $stageFk, ?string $mainRule, array $stageRules): void
            {
                throw new RuntimeException('db down');
            }
        };
        $service = new CreateClassroomService($this->classrooms, $this->teaching, $failing, $this->transactions, $this->audit);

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
        $created = CreateClassroomResult::created(3, ['a' => 1], ['b' => 2]);
        $rejected = CreateClassroomResult::rejected(['x' => ['y']], [[]], ['a' => 1], ['b' => 2]);

        self::assertTrue($created->wasCreated());
        self::assertFalse($rejected->wasCreated());
        self::assertSame([[]], $rejected->teachingDataErrors);
    }
}
