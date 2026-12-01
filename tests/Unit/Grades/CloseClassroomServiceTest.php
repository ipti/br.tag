<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Grades;

use PHPUnit\Framework\TestCase;
use Tag\Grades\Application\CloseClassroomInput;
use Tag\Grades\Application\CloseClassroomService;
use Tag\Grades\Application\RecalculateFinalMediaService;
use Tag\Grades\Domain\CalculationKind;
use Tag\Grades\Domain\ClassroomStageContext;
use Tag\Grades\Domain\EnrollmentGradeContext;
use Tag\Grades\Domain\GradeFormula;
use Tag\Grades\Domain\GradeResultData;
use Tag\Grades\Domain\GradeRulesData;
use Tag\Grades\Domain\Situation;
use Tag\Grades\Infrastructure\Yii\ClassroomClosureRepository;
use Tag\Grades\Infrastructure\Yii\GradeResultRepository;
use Tag\Grades\Infrastructure\Yii\GradeRulesRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\BusinessRuleException;
use Tag\Tests\Support\Fakes\FakeTransactionManager;

final class CloseClassroomServiceTest extends TestCase
{
    private UserContext $user;
    private FakeTransactionManager $transactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->transactions = new FakeTransactionManager();
        $this->user = new UserContext(
            userId: 1,
            isMachine: false,
            school: '99070001',
            year: 2026,
            roles: ['admin'],
            scopes: [],
        );
    }

    public function testClosesRegularClassroomExecutesOrderAndDoesNotOpenTransaction(): void
    {
        $events = [];

        $closureRepo = $this->makeClosureRepo(
            classrooms: [new ClassroomStageContext(10, 19, isMultiStage: false, isMinorEducation: false)],
            disciplinesByStage: [19 => [3, 6]],
            events: $events,
        );
        $rulesRepo = $this->makeRulesRepo(
            rulesByKey: [
                '10:19' => $this->makeAverageRule(50, 'N'),
            ],
            events: $events,
        );
        $resultRepo = $this->makeResultRepo(
            enrollments: [new EnrollmentGradeContext(101, 'MATRICULADO', 90.0)],
            resultsByKey: [
                '101:3' => new GradeResultData(1001, 101, 3, [8.0, 7.0], []),
                '101:6' => new GradeResultData(1002, 101, 6, [6.0, 6.0], []),
            ],
            events: $events,
        );

        $recalcService = new RecalculateFinalMediaService($rulesRepo, $resultRepo, $this->transactions);
        $service = new CloseClassroomService($closureRepo, $rulesRepo, $recalcService);

        $result = $service->handle(new CloseClassroomInput(10), $this->user);

        self::assertTrue($result->success);
        self::assertSame([10], $result->closedClassroomIds);
        self::assertSame([], $result->skippedMultistageIds);
        self::assertSame(['99070001', 2026, 10], $closureRepo->lastQueryArgs);
        self::assertSame(0, $this->transactions->calls, 'Fechamento de turma preserva ausencia de transacao.');

        self::assertSame(7.5, $resultRepo->savedFinalMedia[1001]);
        self::assertSame(Situation::Approved->value, $resultRepo->savedSituations[1001]);
        self::assertSame(6.0, $resultRepo->savedFinalMedia[1002]);
        self::assertSame(Situation::Approved->value, $resultRepo->savedSituations[1002]);
        self::assertSame([10], $closureRepo->closedClassrooms);

        // Confirma ordem: saveGradeResults -> regra -> finalMedia -> situacao -> markClosed
        self::assertSame([
            'calcResults:10:3:19',
            'rule:10:19',
            'saveFinalMedia:1001',
            'saveSituation:1001',
            'calcResults:10:6:19',
            'rule:10:19',
            'saveFinalMedia:1002',
            'saveSituation:1002',
            'markClosed:10',
        ], $events);
    }

    public function testBatchModeSkipsMultistageAndClosesOnlyRegularClassrooms(): void
    {
        $events = [];

        $closureRepo = $this->makeClosureRepo(
            classrooms: [
                new ClassroomStageContext(20, 22, isMultiStage: true, isMinorEducation: false),
                new ClassroomStageContext(21, 14, isMultiStage: false, isMinorEducation: true),
            ],
            disciplinesByStage: [
                14 => [3],
                22 => [3],
            ],
            events: $events,
        );
        $rulesRepo = $this->makeRulesRepo(
            rulesByKey: [
                '21:14' => $this->makeAverageRule(51, 'C'),
            ],
            events: $events,
        );
        $resultRepo = $this->makeResultRepo(
            enrollments: [new EnrollmentGradeContext(201, 'MATRICULADO', 80.0)],
            resultsByKey: [
                '201:3' => new GradeResultData(2001, 201, 3, [null, null], []),
            ],
            events: $events,
        );

        $recalcService = new RecalculateFinalMediaService($rulesRepo, $resultRepo, $this->transactions);
        $service = new CloseClassroomService($closureRepo, $rulesRepo, $recalcService);

        $result = $service->handle(new CloseClassroomInput(null), $this->user);

        self::assertTrue($result->success);
        self::assertSame([21], $result->closedClassroomIds);
        self::assertSame([20], $result->skippedMultistageIds);
        self::assertSame(['99070001', 2026, null], $closureRepo->lastQueryArgs);
        self::assertSame([21], $closureRepo->closedClassrooms);
        // Regra C nao altera situacao nem sincroniza matricula.
        self::assertSame([], $resultRepo->savedSituations);
        self::assertSame([], $resultRepo->syncedEnrollments);
    }

    public function testClosesClassroomWhenRuleIsMissingForDiscipline(): void
    {
        $events = [];
        $closureRepo = $this->makeClosureRepo(
            classrooms: [new ClassroomStageContext(30, 19, isMultiStage: false, isMinorEducation: false)],
            disciplinesByStage: [19 => [3]],
            events: $events,
        );
        $rulesRepo = $this->makeRulesRepo(rulesByKey: [], events: $events);
        $resultRepo = $this->makeResultRepo([], [], $events);

        $recalcService = new RecalculateFinalMediaService($rulesRepo, $resultRepo, $this->transactions);
        $service = new CloseClassroomService($closureRepo, $rulesRepo, $recalcService);

        $result = $service->handle(new CloseClassroomInput(30), $this->user);

        self::assertSame([30], $result->closedClassroomIds);
        self::assertSame(['calcResults:30:3:19', 'rule:30:19', 'markClosed:30'], $events);
    }

    public function testThrowsBusinessRuleExceptionWhenSchoolOrYearMissingInUserContext(): void
    {
        $events = [];
        $closureRepo = $this->makeClosureRepo([], [], $events);
        $rulesRepo = $this->makeRulesRepo([], $events);
        $resultRepo = $this->makeResultRepo([], [], $events);
        $service = new CloseClassroomService(
            $closureRepo,
            $rulesRepo,
            new RecalculateFinalMediaService($rulesRepo, $resultRepo, $this->transactions),
        );

        try {
            $service->handle(new CloseClassroomInput(null), new UserContext(1, false, null, 2026, [], []));
            self::fail('Era esperado BusinessRuleException sem escola.');
        } catch (BusinessRuleException) {
            // esperado
        }

        $this->expectException(BusinessRuleException::class);
        $service->handle(new CloseClassroomInput(null), new UserContext(1, false, '99070001', null, [], []));
    }

    private function makeAverageRule(int $id, string $ruleType): GradeRulesData
    {
        return new GradeRulesData(
            id: $id,
            ruleType: $ruleType,
            calculationKind: CalculationKind::Other,
            formula: GradeFormula::Average,
            approvationMedia: 6.0,
            finalRecoverMedia: 5.0,
            hasFinalRecovery: false,
            ruleUnitWeights: [],
            unitSpecs: [
                ['semester' => 1, 'weight' => null, 'partialRecoveryOrder' => null],
                ['semester' => 2, 'weight' => null, 'partialRecoveryOrder' => null],
            ],
            countUnities: 2,
        );
    }

    /**
     * @param list<ClassroomStageContext> $classrooms
     * @param array<int, list<int>>       $disciplinesByStage
     * @param list<string>                $events
     */
    private function makeClosureRepo(
        array $classrooms,
        array $disciplinesByStage,
        array &$events,
    ): ClassroomClosureRepository {
        return new class ($classrooms, $disciplinesByStage, $events) extends ClassroomClosureRepository {
            /** @var array{0: string, 1: int, 2: ?int}|null */
            public ?array $lastQueryArgs = null;
            /** @var list<int> */
            public array $closedClassrooms = [];
            /** @var list<string> */
            private array $eventsRef;

            /**
             * @param list<ClassroomStageContext> $classrooms
             * @param array<int, list<int>>       $disciplinesByStage
             * @param list<string>                $events
             */
            public function __construct(
                private readonly array $classrooms,
                private readonly array $disciplinesByStage,
                array &$events,
            ) {
                $this->eventsRef = &$events;
            }

            public function findClassroomsToClose(string $schoolInep, int $schoolYear, ?int $classroomId): array
            {
                $this->lastQueryArgs = [$schoolInep, $schoolYear, $classroomId];

                return $this->classrooms;
            }

            public function findCurricularDisciplineIds(int $stageId, int $schoolYear): array
            {
                return $this->disciplinesByStage[$stageId] ?? [];
            }

            public function calculateGradeResults(int $classroomId, int $disciplineId, int $stageId): void
            {
                $this->eventsRef[] = "calcResults:{$classroomId}:{$disciplineId}:{$stageId}";
            }

            public function markClosed(int $classroomId): void
            {
                $this->closedClassrooms[] = $classroomId;
                $this->eventsRef[] = "markClosed:{$classroomId}";
            }
        };
    }

    /**
     * @param array<string, GradeRulesData> $rulesByKey
     * @param list<string>                  $events
     */
    private function makeRulesRepo(array $rulesByKey, array &$events): GradeRulesRepository
    {
        return new class ($rulesByKey, $events) extends GradeRulesRepository {
            /** @var list<string> */
            private array $eventsRef;

            /**
             * @param array<string, GradeRulesData> $rulesByKey
             * @param list<string>                  $events
             */
            public function __construct(
                private readonly array $rulesByKey,
                array &$events,
            ) {
                $this->eventsRef = &$events;
            }

            public function forClassroomStage(int $classroomId, int $stageId): ?GradeRulesData
            {
                $this->eventsRef[] = "rule:{$classroomId}:{$stageId}";

                return $this->rulesByKey["{$classroomId}:{$stageId}"] ?? null;
            }
        };
    }

    /**
     * @param list<EnrollmentGradeContext>   $enrollments
     * @param array<string, GradeResultData> $resultsByKey
     * @param list<string>                   $events
     */
    private function makeResultRepo(
        array $enrollments,
        array $resultsByKey,
        array &$events,
    ): GradeResultRepository {
        return new class ($enrollments, $resultsByKey, $events) extends GradeResultRepository {
            /** @var array<int, float> */
            public array $savedFinalMedia = [];
            /** @var array<int, string> */
            public array $savedSituations = [];
            /** @var list<int> */
            public array $syncedEnrollments = [];
            /** @var list<string> */
            private array $eventsRef;

            /**
             * @param list<EnrollmentGradeContext>   $enrollments
             * @param array<string, GradeResultData> $resultsByKey
             * @param list<string>                   $events
             */
            public function __construct(
                private readonly array $enrollments,
                private readonly array $resultsByKey,
                array &$events,
            ) {
                $this->eventsRef = &$events;
            }

            public function findActiveEnrollmentsForCalculation(
                int $classroomId,
                ?int $filterByStageId,
                int $disciplineId,
                bool $isMinorEducation,
            ): array {
                return $this->enrollments;
            }

            public function findOrCreateForEnrollmentDiscipline(
                int $enrollmentId,
                int $disciplineId,
                ?int $finalRecoveryUnityId = null,
            ): GradeResultData {
                return $this->resultsByKey["{$enrollmentId}:{$disciplineId}"];
            }

            public function saveFinalMedia(int $gradeResultId, float $finalMedia): void
            {
                $this->savedFinalMedia[$gradeResultId] = $finalMedia;
                $this->eventsRef[] = "saveFinalMedia:{$gradeResultId}";
            }

            public function saveSituation(int $gradeResultId, string $situation): bool
            {
                $this->savedSituations[$gradeResultId] = $situation;
                $this->eventsRef[] = "saveSituation:{$gradeResultId}";

                return true;
            }

            public function syncEnrollmentStatus(int $enrollmentId): void
            {
                $this->syncedEnrollments[] = $enrollmentId;
            }
        };
    }
}
