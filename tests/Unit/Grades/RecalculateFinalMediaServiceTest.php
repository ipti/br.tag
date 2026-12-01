<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Grades;

use DivisionByZeroError;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tag\Grades\Application\RecalculateFinalMediaInput;
use Tag\Grades\Application\RecalculateFinalMediaService;
use Tag\Grades\Domain\CalculationKind;
use Tag\Grades\Domain\ClassroomStageContext;
use Tag\Grades\Domain\EnrollmentGradeContext;
use Tag\Grades\Domain\GradeFormula;
use Tag\Grades\Domain\GradeResultData;
use Tag\Grades\Domain\GradeRulesData;
use Tag\Grades\Domain\Situation;
use Tag\Grades\Infrastructure\Yii\GradeResultRepository;
use Tag\Grades\Infrastructure\Yii\GradeRulesRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\BusinessRuleException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Shared\Http\ExceptionMapper;
use Tag\Tests\Support\Fakes\FakeTransactionManager;
use Tag\Tests\Support\Fakes\SpyExceptionReporter;

final class RecalculateFinalMediaServiceTest extends TestCase
{
    private FakeTransactionManager $transactions;
    private UserContext $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->transactions = new FakeTransactionManager();
        $this->user = new UserContext(
            userId: 99,
            isMachine: false,
            school: '12345678',
            year: 2026,
            roles: ['admin'],
            scopes: [],
        );
    }

    public function testHappyPathNumericRuleCalculatesMediaUpdatesSituationAndCommits(): void
    {
        $rulesRepo = $this->makeRulesRepo(
            classroom: new ClassroomStageContext(10, 19, isMultiStage: false, isMinorEducation: false),
            rule: $this->makeNumericAverageRule(id: 50, countUnities: 2),
        );
        $resultRepo = $this->makeResultRepo(
            enrollments: [
                new EnrollmentGradeContext(101, 'MATRICULADO', 90.0),
                new EnrollmentGradeContext(102, 'MATRICULADO', 80.0),
            ],
            resultsByEnrollment: [
                101 => new GradeResultData(1001, 101, 7, [8.0, 7.0], []),
                102 => new GradeResultData(1002, 102, 7, [4.0, 5.0], []),
            ],
        );

        $service = new RecalculateFinalMediaService($rulesRepo, $resultRepo, $this->transactions);
        $result = $service->handle(new RecalculateFinalMediaInput(10, null, 7, false), $this->user);

        self::assertTrue($result->valid);
        self::assertSame(10, $result->classroomId);
        self::assertSame(19, $result->stageId);
        self::assertSame(7, $result->disciplineId);
        self::assertSame(2, $result->processedEnrollments);
        self::assertSame(1, $this->transactions->calls);
        self::assertSame(1, $this->transactions->completed);
        self::assertSame(0, $this->transactions->failed);

        self::assertSame(7.5, $resultRepo->savedFinalMedia[1001]);
        self::assertSame(Situation::Approved->value, $resultRepo->savedSituations[1001]);
        self::assertSame(4.5, $resultRepo->savedFinalMedia[1002]);
        self::assertSame(Situation::Disapproved->value, $resultRepo->savedSituations[1002]);
        self::assertSame([101, 102], $resultRepo->syncedEnrollments);
        self::assertNull($resultRepo->lastFilterByStageId);
        self::assertFalse($resultRepo->lastIsMinorEducation);
    }

    public function testConceptRuleTypeSkipsSituationAndEnrollmentSync(): void
    {
        $rulesRepo = $this->makeRulesRepo(
            classroom: new ClassroomStageContext(10, 14, isMultiStage: false, isMinorEducation: true),
            rule: $this->makeNumericAverageRule(id: 51, countUnities: 2, ruleType: 'C'),
        );
        $resultRepo = $this->makeResultRepo(
            enrollments: [new EnrollmentGradeContext(201, 'MATRICULADO', 95.0)],
            resultsByEnrollment: [201 => new GradeResultData(2001, 201, 7, [7.0, 8.0], [])],
        );

        $service = new RecalculateFinalMediaService($rulesRepo, $resultRepo, $this->transactions);
        $result = $service->handle(new RecalculateFinalMediaInput(10, 14, 7, false), $this->user);

        self::assertSame(1, $result->processedEnrollments);
        self::assertSame(7.5, $resultRepo->savedFinalMedia[2001]);
        self::assertSame([], $resultRepo->savedSituations);
        self::assertSame([], $resultRepo->syncedEnrollments);
        self::assertTrue($resultRepo->lastIsMinorEducation);
    }

    public function testMultistageClassroomFiltersByStageWhenIsClassroomStageIsFalse(): void
    {
        $rulesRepo = $this->makeRulesRepo(
            classroom: new ClassroomStageContext(20, 22, isMultiStage: true, isMinorEducation: false),
            rule: $this->makeNumericAverageRule(id: 52, countUnities: 2),
        );
        $resultRepo = $this->makeResultRepo(
            enrollments: [new EnrollmentGradeContext(301, 'MATRICULADO', 100.0)],
            resultsByEnrollment: [301 => new GradeResultData(3001, 301, 9, [6.0, 6.0], [])],
        );

        $service = new RecalculateFinalMediaService($rulesRepo, $resultRepo, $this->transactions);
        $result = $service->handle(new RecalculateFinalMediaInput(20, 15, 9, isClassroomStage: false), $this->user);

        self::assertSame(15, $result->stageId);
        self::assertSame(15, $rulesRepo->lastRequestedStageId);
        self::assertSame(15, $resultRepo->lastFilterByStageId);
    }

    public function testMultistageClassroomDoesNotFilterWhenIsClassroomStageIsTrue(): void
    {
        $rulesRepo = $this->makeRulesRepo(
            classroom: new ClassroomStageContext(20, 22, isMultiStage: true, isMinorEducation: false),
            rule: $this->makeNumericAverageRule(id: 52, countUnities: 2),
        );
        $resultRepo = $this->makeResultRepo(
            enrollments: [],
            resultsByEnrollment: [],
        );

        $service = new RecalculateFinalMediaService($rulesRepo, $resultRepo, $this->transactions);
        $service->handle(new RecalculateFinalMediaInput(20, 15, 9, isClassroomStage: true), $this->user);

        self::assertNull($resultRepo->lastFilterByStageId);
    }

    public function testFinalRecoverySavesRecFinalAndUpdatesSituationAccordingly(): void
    {
        $rule = new GradeRulesData(
            id: 60,
            ruleType: 'N',
            calculationKind: CalculationKind::Other,
            formula: GradeFormula::Average,
            approvationMedia: 6.0,
            finalRecoverMedia: 5.0,
            hasFinalRecovery: true,
            ruleUnitWeights: [],
            unitSpecs: [
                ['semester' => 1, 'weight' => null, 'partialRecoveryOrder' => null],
                ['semester' => 2, 'weight' => null, 'partialRecoveryOrder' => null],
            ],
            countUnities: 2,
            finalRecovery: [
                'unityId' => 900,
                'calculationKind' => CalculationKind::Other,
                'formula' => GradeFormula::Average,
                'averageFormula' => null,
                'weightFinalRecovery' => null,
                'weightFinalMedia' => null,
            ],
        );
        $rulesRepo = $this->makeRulesRepo(
            classroom: new ClassroomStageContext(30, 19, isMultiStage: false, isMinorEducation: false),
            rule: $rule,
        );
        $resultRepo = $this->makeResultRepo(
            enrollments: [new EnrollmentGradeContext(401, 'MATRICULADO', 85.0)],
            resultsByEnrollment: [
                401 => new GradeResultData(
                    id: 4001,
                    enrollmentId: 401,
                    disciplineId: 5,
                    unitGrades: [4.0, 5.0],
                    partialRecoveryGrades: [],
                    finalRecoveryGrade: 7.0,
                ),
            ],
        );

        $service = new RecalculateFinalMediaService($rulesRepo, $resultRepo, $this->transactions);
        $service->handle(new RecalculateFinalMediaInput(30, 19, 5, false), $this->user);

        // finalMedia = 4.5, recFinal = floor((4.5+7.0)/2*10)/10 = 5.7 >= 5.0 -> APROVADO
        self::assertSame(4.5, $resultRepo->savedFinalMedia[4001]);
        self::assertSame(5.7, $resultRepo->savedRecFinal[4001]);
        self::assertSame(Situation::Approved->value, $resultRepo->savedSituations[4001]);
        self::assertSame(900, $resultRepo->lastFinalRecoveryUnityId);
        self::assertSame([401], $resultRepo->syncedEnrollments);
    }

    public function testExistingRecFinalIsNotOverwrittenWhenFinalMediaAlreadyMeetsApprovation(): void
    {
        $rulesRepo = $this->makeRulesRepo(
            classroom: new ClassroomStageContext(31, 19, isMultiStage: false, isMinorEducation: false),
            rule: $this->makeNumericAverageRule(id: 62, countUnities: 2),
        );
        $resultRepo = $this->makeResultRepo(
            enrollments: [new EnrollmentGradeContext(402, 'MATRICULADO', 90.0)],
            resultsByEnrollment: [
                402 => new GradeResultData(
                    id: 4002,
                    enrollmentId: 402,
                    disciplineId: 5,
                    unitGrades: [7.0, 8.0],
                    partialRecoveryGrades: [],
                    recFinal: 6.5,
                ),
            ],
        );

        $service = new RecalculateFinalMediaService($rulesRepo, $resultRepo, $this->transactions);
        $service->handle(new RecalculateFinalMediaInput(31, 19, 5, false), $this->user);

        self::assertSame(7.5, $resultRepo->savedFinalMedia[4002]);
        self::assertArrayNotHasKey(4002, $resultRepo->savedRecFinal);
        self::assertSame(Situation::Approved->value, $resultRepo->savedSituations[4002]);
    }

    public function testIncompleteGradesTransferredStatusAndLegacyFrequencySemantics(): void
    {
        $rulesRepo = $this->makeRulesRepo(
            classroom: new ClassroomStageContext(40, 19, isMultiStage: false, isMinorEducation: false),
            rule: $this->makeNumericAverageRule(id: 61, countUnities: 2),
        );
        $resultRepo = $this->makeResultRepo(
            enrollments: [
                new EnrollmentGradeContext(501, 'TRANSFERIDO', 100.0),
                new EnrollmentGradeContext(502, 'MATRICULADO', 100.0),
                new EnrollmentGradeContext(503, '', 0),       // status null->'', frequency int 0 -> null (sem frequencia -> APROVADO)
                new EnrollmentGradeContext(504, 'MATRICULADO', '0'), // string '0' -> 0.0 (< 75 -> REPROVADO)
            ],
            resultsByEnrollment: [
                501 => new GradeResultData(5001, 501, 7, [8.0, 8.0], []),
                502 => new GradeResultData(5002, 502, 7, [8.0, null], []),
                503 => new GradeResultData(5003, 503, 7, [8.0, 8.0], []),
                504 => new GradeResultData(5004, 504, 7, [8.0, 8.0], []),
            ],
        );

        $service = new RecalculateFinalMediaService($rulesRepo, $resultRepo, $this->transactions);
        $service->handle(new RecalculateFinalMediaInput(40, 19, 7, false), $this->user);

        self::assertSame('TRANSFERIDO', $resultRepo->savedSituations[5001]);
        self::assertSame(RecalculateFinalMediaService::STATUS_ACTIVE, $resultRepo->savedSituations[5002]);
        self::assertSame(Situation::Approved->value, $resultRepo->savedSituations[5003]);
        self::assertSame(Situation::Disapproved->value, $resultRepo->savedSituations[5004]);
        // Apenas 503 e 504 sincronizam enrollment status (501 e transferido, 502 esta incompleto).
        self::assertSame([503, 504], $resultRepo->syncedEnrollments);
    }

    public function testThrowsNotFoundAndRollsBackWhenClassroomDoesNotExist(): void
    {
        $rulesRepo = $this->makeRulesRepo(classroom: null, rule: null);
        $resultRepo = $this->makeResultRepo([], []);
        $service = new RecalculateFinalMediaService($rulesRepo, $resultRepo, $this->transactions);

        try {
            $service->handle(new RecalculateFinalMediaInput(999, null, 7, false), $this->user);
            self::fail('Era esperado NotFoundException.');
        } catch (NotFoundException) {
            self::assertSame(1, $this->transactions->calls);
            self::assertSame(0, $this->transactions->completed);
            self::assertSame(1, $this->transactions->failed);
        }
    }

    public function testThrowsNotFoundAndRollsBackWhenGradeRuleDoesNotExist(): void
    {
        $rulesRepo = $this->makeRulesRepo(
            classroom: new ClassroomStageContext(10, 19, isMultiStage: false, isMinorEducation: false),
            rule: null,
        );
        $resultRepo = $this->makeResultRepo([], []);
        $service = new RecalculateFinalMediaService($rulesRepo, $resultRepo, $this->transactions);

        try {
            $service->handle(new RecalculateFinalMediaInput(10, 19, 7, false), $this->user);
            self::fail('Era esperado NotFoundException.');
        } catch (NotFoundException) {
            self::assertSame(1, $this->transactions->calls);
            self::assertSame(0, $this->transactions->completed);
            self::assertSame(1, $this->transactions->failed);
        }
    }

    public function testFailureMidLoopPropagatesAndRollsBackTransaction(): void
    {
        $rulesRepo = $this->makeRulesRepo(
            classroom: new ClassroomStageContext(10, 19, isMultiStage: false, isMinorEducation: false),
            rule: $this->makeNumericAverageRule(id: 70, countUnities: 2),
        );
        $resultRepo = $this->makeResultRepo(
            enrollments: [
                new EnrollmentGradeContext(601, 'MATRICULADO', 90.0),
                new EnrollmentGradeContext(602, 'MATRICULADO', 90.0),
            ],
            resultsByEnrollment: [
                601 => new GradeResultData(6001, 601, 7, [8.0, 8.0], []),
                602 => new GradeResultData(6002, 602, 7, [7.0, 7.0], []),
            ],
            failOnSaveFinalMediaId: 6002,
        );

        $service = new RecalculateFinalMediaService($rulesRepo, $resultRepo, $this->transactions);

        try {
            $service->handle(new RecalculateFinalMediaInput(10, 19, 7, false), $this->user);
            self::fail('Era esperado RuntimeException no segundo aluno.');
        } catch (RuntimeException $e) {
            self::assertSame('Falha simulada ao gravar final_media', $e->getMessage());
            self::assertSame(1, $this->transactions->calls);
            self::assertSame(0, $this->transactions->completed);
            self::assertSame(1, $this->transactions->failed);
        }
    }

    public function testDivisionByZeroErrorInFinalRecoveryRollsBackAndMapsToHttp500WithSentry(): void
    {
        $rule = new GradeRulesData(
            id: 71,
            ruleType: 'N',
            calculationKind: CalculationKind::Other,
            formula: GradeFormula::Average,
            approvationMedia: 6.0,
            finalRecoverMedia: 5.0,
            hasFinalRecovery: true,
            ruleUnitWeights: [],
            unitSpecs: [
                ['semester' => 1, 'weight' => null, 'partialRecoveryOrder' => null],
                ['semester' => 2, 'weight' => null, 'partialRecoveryOrder' => null],
            ],
            countUnities: 2,
            finalRecovery: [
                'unityId' => 901,
                'calculationKind' => CalculationKind::Weighted,
                'formula' => GradeFormula::WeightedAverage,
                'averageFormula' => null,
                'weightFinalRecovery' => 0,
                'weightFinalMedia' => 0,
            ],
        );
        $rulesRepo = $this->makeRulesRepo(
            classroom: new ClassroomStageContext(10, 19, isMultiStage: false, isMinorEducation: false),
            rule: $rule,
        );
        $resultRepo = $this->makeResultRepo(
            enrollments: [new EnrollmentGradeContext(701, 'MATRICULADO', 90.0)],
            resultsByEnrollment: [
                701 => new GradeResultData(7001, 701, 7, [4.0, 5.0], [], finalRecoveryGrade: 7.0),
            ],
        );

        $service = new RecalculateFinalMediaService($rulesRepo, $resultRepo, $this->transactions);
        $reporter = new SpyExceptionReporter();
        $mapper = new ExceptionMapper($reporter);

        try {
            $service->handle(new RecalculateFinalMediaInput(10, 19, 7, false), $this->user);
            self::fail('Era esperado DivisionByZeroError.');
        } catch (DivisionByZeroError $e) {
            self::assertSame(1, $this->transactions->failed);
            self::assertSame(0, $this->transactions->completed);
            $errorResponse = $mapper->map($e);
            self::assertSame(500, $errorResponse->status);
            self::assertSame('internal_error', $errorResponse->body['code']);
            self::assertCount(1, $reporter->reported);
        }

        // Confirma o mapeamento dos demais erros de dominio/aplicacao esperados na action.
        self::assertSame(404, $mapper->map(new NotFoundException('x'))->status);
        self::assertSame(422, $mapper->map(ValidationFailedException::forField('classroom', 'inválido'))->status);
        self::assertSame(422, $mapper->map(new BusinessRuleException('vazio'))->status);
    }

    private function makeNumericAverageRule(int $id, int $countUnities, string $ruleType = 'N'): GradeRulesData
    {
        $specs = [];
        for ($i = 0; $i < $countUnities; $i++) {
            $specs[] = ['semester' => 1, 'weight' => null, 'partialRecoveryOrder' => null];
        }

        return new GradeRulesData(
            id: $id,
            ruleType: $ruleType,
            calculationKind: CalculationKind::Other,
            formula: GradeFormula::Average,
            approvationMedia: 6.0,
            finalRecoverMedia: 5.0,
            hasFinalRecovery: false,
            ruleUnitWeights: [],
            unitSpecs: $specs,
            countUnities: $countUnities,
            finalRecovery: null,
        );
    }

    private function makeRulesRepo(?ClassroomStageContext $classroom, ?GradeRulesData $rule): GradeRulesRepository
    {
        return new class ($classroom, $rule) extends GradeRulesRepository {
            public ?int $lastRequestedStageId = null;

            public function __construct(
                private readonly ?ClassroomStageContext $classroom,
                private readonly ?GradeRulesData $rule,
            ) {
            }

            public function findClassroomContext(int $classroomId): ?ClassroomStageContext
            {
                return $this->classroom;
            }

            public function forClassroomStage(int $classroomId, int $stageId): ?GradeRulesData
            {
                $this->lastRequestedStageId = $stageId;

                return $this->rule;
            }
        };
    }

    /**
     * @param list<EnrollmentGradeContext> $enrollments
     * @param array<int, GradeResultData>  $resultsByEnrollment
     */
    private function makeResultRepo(
        array $enrollments,
        array $resultsByEnrollment,
        ?int $failOnSaveFinalMediaId = null,
    ): GradeResultRepository {
        return new class ($enrollments, $resultsByEnrollment, $failOnSaveFinalMediaId) extends GradeResultRepository {
            public ?int $lastFilterByStageId = null;
            public ?bool $lastIsMinorEducation = null;
            public ?int $lastFinalRecoveryUnityId = null;
            /** @var array<int, float> */
            public array $savedFinalMedia = [];
            /** @var array<int, float> */
            public array $savedRecFinal = [];
            /** @var array<int, string> */
            public array $savedSituations = [];
            /** @var list<int> */
            public array $syncedEnrollments = [];

            /**
             * @param list<EnrollmentGradeContext> $enrollments
             * @param array<int, GradeResultData>  $resultsByEnrollment
             */
            public function __construct(
                private readonly array $enrollments,
                private readonly array $resultsByEnrollment,
                private readonly ?int $failOnSaveFinalMediaId,
            ) {
            }

            public function findActiveEnrollmentsForCalculation(
                int $classroomId,
                ?int $filterByStageId,
                int $disciplineId,
                bool $isMinorEducation,
            ): array {
                $this->lastFilterByStageId = $filterByStageId;
                $this->lastIsMinorEducation = $isMinorEducation;

                return $this->enrollments;
            }

            public function findOrCreateForEnrollmentDiscipline(
                int $enrollmentId,
                int $disciplineId,
                ?int $finalRecoveryUnityId = null,
            ): GradeResultData {
                $this->lastFinalRecoveryUnityId = $finalRecoveryUnityId;

                return $this->resultsByEnrollment[$enrollmentId];
            }

            public function saveFinalMedia(int $gradeResultId, float $finalMedia): void
            {
                if ($this->failOnSaveFinalMediaId === $gradeResultId) {
                    throw new RuntimeException('Falha simulada ao gravar final_media');
                }
                $this->savedFinalMedia[$gradeResultId] = $finalMedia;
            }

            public function saveFinalRecoveryMedia(int $gradeResultId, float $recFinal): void
            {
                $this->savedRecFinal[$gradeResultId] = $recFinal;
            }

            public function saveSituation(int $gradeResultId, string $situation): bool
            {
                $this->savedSituations[$gradeResultId] = $situation;

                return true;
            }

            public function syncEnrollmentStatus(int $enrollmentId): void
            {
                $this->syncedEnrollments[] = $enrollmentId;
            }
        };
    }
}
