<?php

declare(strict_types=1);

namespace Tag\Tests\Unit\Grades;

use PHPUnit\Framework\TestCase;
use Tag\Grades\Application\RecalculateFinalMediaService;
use Tag\Grades\Application\SaveGradesReleaseInput;
use Tag\Grades\Application\SaveGradesReleaseService;
use Tag\Grades\Domain\CalculationKind;
use Tag\Grades\Domain\ClassroomStageContext;
use Tag\Grades\Domain\EnrollmentStatusInfo;
use Tag\Grades\Domain\GradeFormula;
use Tag\Grades\Domain\GradeResultData;
use Tag\Grades\Domain\GradeRulesData;
use Tag\Grades\Domain\ReleaseGradeEntry;
use Tag\Grades\Domain\ReleaseStudentGrades;
use Tag\Grades\Domain\Situation;
use Tag\Grades\Infrastructure\Yii\GradeResultRepository;
use Tag\Grades\Infrastructure\Yii\GradeRulesRepository;
use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;

final class SaveGradesReleaseServiceTest extends TestCase
{
    private UserContext $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = new UserContext(
            userId: 10,
            isMachine: false,
            school: '12345678',
            year: 2026,
            roles: ['admin'],
            scopes: [],
        );
    }

    public function testNumericRuleCalculatesFinalMediaUpdatesSituationAndSyncsEnrollment(): void
    {
        $rulesRepo = $this->makeRulesRepo(
            classroom: new ClassroomStageContext(10, 19, isMultiStage: false, isMinorEducation: false),
            rule: $this->makeAverageRule(id: 50),
        );
        $resultRepo = $this->makeResultRepo(
            enrollmentStatuses: [
                101 => new EnrollmentStatusInfo(101, isActive: true, currentStatus: 'MATRICULADO'),
                102 => new EnrollmentStatusInfo(102, isActive: true, currentStatus: 'MATRICULADO'),
            ],
        );

        $service = new SaveGradesReleaseService($rulesRepo, $resultRepo);
        $result = $service->handle(
            new SaveGradesReleaseInput(
                classroomId: 10,
                disciplineId: 3,
                rule: 'N',
                students: [
                    new ReleaseStudentGrades(101, [
                        new ReleaseGradeEntry('8.0', '2', '20'),
                        new ReleaseGradeEntry('7.0', '1', '20'),
                    ]),
                    new ReleaseStudentGrades(102, [
                        new ReleaseGradeEntry('4.0', '0', '20'),
                        new ReleaseGradeEntry('5.0', '0', '20'),
                    ]),
                ],
            ),
            $this->user,
        );

        self::assertTrue($result->valid);
        self::assertSame(10, $result->classroomId);
        self::assertSame(3, $result->disciplineId);
        self::assertSame(2, $result->processedStudents);
        self::assertSame(19, $rulesRepo->lastDirectStageId);

        self::assertSame(7.5, $resultRepo->savedFinalMedia[101]);
        self::assertSame(Situation::Approved->value, $resultRepo->savedSituations[101]);
        self::assertSame(4.5, $resultRepo->savedFinalMedia[102]);
        self::assertSame(Situation::Disapproved->value, $resultRepo->savedSituations[102]);
        self::assertSame([101, 102], $resultRepo->syncedEnrollments);
    }

    public function testPreservedFrequencyBugApprovesStudentWithZeroFrequencyWhenGradeIsSufficient(): void
    {
        // Caracterizacao (Passo 4): mesmo com 100% de faltas (frequencia real 0%),
        // o fluxo legado passa frequency = null e aprova pela media.
        $rulesRepo = $this->makeRulesRepo(
            classroom: new ClassroomStageContext(10, 19, isMultiStage: false, isMinorEducation: false),
            rule: $this->makeAverageRule(id: 51),
        );
        $resultRepo = $this->makeResultRepo(
            enrollmentStatuses: [
                201 => new EnrollmentStatusInfo(201, isActive: true, currentStatus: 'MATRICULADO'),
            ],
        );

        $service = new SaveGradesReleaseService($rulesRepo, $resultRepo);
        $service->handle(
            new SaveGradesReleaseInput(
                classroomId: 10,
                disciplineId: 3,
                rule: 'N',
                students: [
                    new ReleaseStudentGrades(201, [
                        new ReleaseGradeEntry('8.0', '20', '20'),
                        new ReleaseGradeEntry('8.0', '20', '20'),
                    ]),
                ],
            ),
            $this->user,
        );

        self::assertSame(8.0, $resultRepo->savedFinalMedia[201]);
        self::assertSame(Situation::Approved->value, $resultRepo->savedSituations[201]);
    }

    public function testLowFrequencyShouldDisapproveStudentAfterProductDecision(): void
    {
        $this->markTestIncomplete('Bug: R2-GRADES-08');

        $rulesRepo = $this->makeRulesRepo(
            classroom: new ClassroomStageContext(10, 19, isMultiStage: false, isMinorEducation: false),
            rule: $this->makeAverageRule(id: 51),
        );
        $resultRepo = $this->makeResultRepo(
            enrollmentStatuses: [
                201 => new EnrollmentStatusInfo(201, isActive: true, currentStatus: 'MATRICULADO'),
            ],
        );

        $service = new SaveGradesReleaseService($rulesRepo, $resultRepo);
        $service->handle(
            new SaveGradesReleaseInput(
                classroomId: 10,
                disciplineId: 3,
                rule: 'N',
                students: [
                    new ReleaseStudentGrades(201, [
                        new ReleaseGradeEntry('8.0', '16', '20'),
                        new ReleaseGradeEntry('8.0', '16', '20'),
                    ]),
                ],
            ),
            $this->user,
        );

        self::assertSame(Situation::Disapproved->value, $resultRepo->savedSituations[201]);
    }

    public function testPreservedMissingGradesStudentIgnoresPartialRecoveryOnWeightedRule(): void
    {
        // Caracterizacao (Passo 5): unitSpecs e null ($gradesStudent omitido), logo rec_partial_1 = 9.0 e ignorada.
        $weightedRule = new GradeRulesData(
            id: 52,
            ruleType: 'N',
            calculationKind: CalculationKind::Weighted,
            formula: GradeFormula::WeightedAverage,
            approvationMedia: 6.0,
            finalRecoverMedia: 5.0,
            hasFinalRecovery: false,
            ruleUnitWeights: [1.0, 1.0],
            unitSpecs: [
                ['semester' => 1, 'weight' => 1.0, 'partialRecoveryOrder' => 1],
                ['semester' => 1, 'weight' => 1.0, 'partialRecoveryOrder' => 1],
            ],
            countUnities: 2,
        );
        $rulesRepo = $this->makeRulesRepo(
            classroom: new ClassroomStageContext(10, 19, isMultiStage: false, isMinorEducation: false),
            rule: $weightedRule,
        );
        $resultRepo = $this->makeResultRepo(
            enrollmentStatuses: [
                301 => new EnrollmentStatusInfo(301, isActive: true, currentStatus: 'MATRICULADO'),
            ],
            partialRecoveryByEnrollment: [301 => [1 => 9.0]],
        );

        $service = new SaveGradesReleaseService($rulesRepo, $resultRepo);
        $service->handle(
            new SaveGradesReleaseInput(
                classroomId: 10,
                disciplineId: 3,
                rule: 'N',
                students: [
                    new ReleaseStudentGrades(301, [
                        new ReleaseGradeEntry('3.0', '0', '10'),
                        new ReleaseGradeEntry('7.0', '0', '10'),
                    ]),
                ],
            ),
            $this->user,
        );

        // Sem recuperacao parcial: (3 + 7) / 2 = 5.0 -> REPROVADO (com rec parcial seria 8.0 -> APROVADO).
        self::assertSame(5.0, $resultRepo->savedFinalMedia[301]);
        self::assertSame(Situation::Disapproved->value, $resultRepo->savedSituations[301]);
    }

    public function testPartialRecoveryShouldBeAppliedWhenGradesStudentIsProvidedAfterProductDecision(): void
    {
        $this->markTestIncomplete('Bug: R2-GRADES-08');

        $weightedRule = new GradeRulesData(
            id: 52,
            ruleType: 'N',
            calculationKind: CalculationKind::Weighted,
            formula: GradeFormula::WeightedAverage,
            approvationMedia: 6.0,
            finalRecoverMedia: 5.0,
            hasFinalRecovery: false,
            ruleUnitWeights: [1.0, 1.0],
            unitSpecs: [
                ['semester' => 1, 'weight' => 1.0, 'partialRecoveryOrder' => 1],
                ['semester' => 1, 'weight' => 1.0, 'partialRecoveryOrder' => 1],
            ],
            countUnities: 2,
        );
        $rulesRepo = $this->makeRulesRepo(
            classroom: new ClassroomStageContext(10, 19, isMultiStage: false, isMinorEducation: false),
            rule: $weightedRule,
        );
        $resultRepo = $this->makeResultRepo(
            enrollmentStatuses: [
                301 => new EnrollmentStatusInfo(301, isActive: true, currentStatus: 'MATRICULADO'),
            ],
            partialRecoveryByEnrollment: [301 => [1 => 9.0]],
        );

        $service = new SaveGradesReleaseService($rulesRepo, $resultRepo);
        $service->handle(
            new SaveGradesReleaseInput(
                classroomId: 10,
                disciplineId: 3,
                rule: 'N',
                students: [
                    new ReleaseStudentGrades(301, [
                        new ReleaseGradeEntry('3.0', '0', '10'),
                        new ReleaseGradeEntry('7.0', '0', '10'),
                    ]),
                ],
            ),
            $this->user,
        );

        self::assertSame(8.0, $resultRepo->savedFinalMedia[301]);
    }

    public function testConceptRuleWithFinalConceptMarksApprovedAndMissingValuesClearsFinalMedia(): void
    {
        $rulesRepo = $this->makeRulesRepo(
            classroom: new ClassroomStageContext(10, 14, isMultiStage: false, isMinorEducation: true),
            rule: $this->makeAverageRule(id: 53, ruleType: 'C'),
        );
        $resultRepo = $this->makeResultRepo(
            enrollmentStatuses: [
                401 => new EnrollmentStatusInfo(401, isActive: true, currentStatus: 'MATRICULADO'),
                402 => new EnrollmentStatusInfo(402, isActive: true, currentStatus: 'MATRICULADO'),
                403 => new EnrollmentStatusInfo(403, isActive: true, currentStatus: 'MATRICULADO'),
            ],
        );

        $service = new SaveGradesReleaseService($rulesRepo, $resultRepo);
        $service->handle(
            new SaveGradesReleaseInput(
                classroomId: 10,
                disciplineId: 3,
                rule: 'C',
                students: [
                    // Conceitos completos + finalConcept -> APROVADO
                    new ReleaseStudentGrades(401, [
                        new ReleaseGradeEntry('O', '0', '10'),
                        new ReleaseGradeEntry('B', '0', '10'),
                    ], recFinal: '', finalConcept: '1'),
                    // Conceitos completos sem finalConcept -> grade_1..2 sao null -> MATRICULADO
                    new ReleaseStudentGrades(402, [
                        new ReleaseGradeEntry('O', '0', '10'),
                        new ReleaseGradeEntry('B', '0', '10'),
                    ], recFinal: '', finalConcept: ''),
                    // Valor faltando (mesmo com finalConcept) -> final_media = null, situation = MATRICULADO
                    new ReleaseStudentGrades(403, [
                        new ReleaseGradeEntry('O', '0', '10'),
                        new ReleaseGradeEntry('', '0', '10'),
                    ], recFinal: '', finalConcept: '1'),
                ],
            ),
            $this->user,
        );

        self::assertSame(Situation::Approved->value, $resultRepo->savedSituations[401]);
        self::assertSame(RecalculateFinalMediaService::STATUS_ACTIVE, $resultRepo->savedSituations[402]);
        self::assertSame(RecalculateFinalMediaService::STATUS_ACTIVE, $resultRepo->clearedSituations[403]);
        self::assertArrayNotHasKey(403, $resultRepo->savedFinalMedia);
    }

    public function testFinalRecoveryInactiveEnrollmentAndSpecialActiveStatusArePreserved(): void
    {
        $rfRule = new GradeRulesData(
            id: 54,
            ruleType: 'N',
            calculationKind: CalculationKind::Other,
            formula: GradeFormula::Average,
            approvationMedia: 6.0,
            finalRecoverMedia: 5.0,
            hasFinalRecovery: true,
            ruleUnitWeights: [],
            unitSpecs: [],
            countUnities: 2,
            finalRecovery: [
                'unityId' => 888,
                'calculationKind' => CalculationKind::Other,
                'formula' => GradeFormula::Average,
                'averageFormula' => null,
                'weightFinalRecovery' => null,
                'weightFinalMedia' => null,
            ],
        );
        $rulesRepo = $this->makeRulesRepo(
            classroom: new ClassroomStageContext(10, 19, isMultiStage: false, isMinorEducation: false),
            rule: $rfRule,
        );
        $resultRepo = $this->makeResultRepo(
            enrollmentStatuses: [
                501 => new EnrollmentStatusInfo(501, isActive: true, currentStatus: 'MATRICULADO'),
                502 => new EnrollmentStatusInfo(502, isActive: false, currentStatus: 'TRANSFERIDO'),
                503 => new EnrollmentStatusInfo(503, isActive: true, currentStatus: 'RESTAURADO'),
                504 => new EnrollmentStatusInfo(504, isActive: true, currentStatus: 'MATRICULADO'),
            ],
            rfGradeByEnrollment: [501 => 7.0],
        );

        $service = new SaveGradesReleaseService($rulesRepo, $resultRepo);
        $service->handle(
            new SaveGradesReleaseInput(
                classroomId: 10,
                disciplineId: 3,
                rule: 'N',
                students: [
                    // RF acionada: finalMedia=4.5, recFinal=5.7 >= 5.0 -> APROVADO
                    new ReleaseStudentGrades(501, [
                        new ReleaseGradeEntry('4.0', '0', '10'),
                        new ReleaseGradeEntry('5.0', '0', '10'),
                    ]),
                    // Matricula inativa (isActive=false): grava final_media, nao altera situacao
                    new ReleaseStudentGrades(502, [
                        new ReleaseGradeEntry('8.0', '0', '10'),
                        new ReleaseGradeEntry('8.0', '0', '10'),
                    ]),
                    // Matricula isActive=true com status fora de allowed (RESTAURADO): preserva status na situacao
                    new ReleaseStudentGrades(503, [
                        new ReleaseGradeEntry('8.0', '0', '10'),
                        new ReleaseGradeEntry('8.0', '0', '10'),
                    ]),
                    // Media >= aprovacao com recFinal pre-existente no payload -> nao sobrescreve recFinal e aprova
                    new ReleaseStudentGrades(504, [
                        new ReleaseGradeEntry('7.0', '0', '10'),
                        new ReleaseGradeEntry('8.0', '0', '10'),
                    ], recFinal: '6.5'),
                ],
            ),
            $this->user,
        );

        self::assertSame(4.5, $resultRepo->savedFinalMedia[501]);
        self::assertSame(5.7, $resultRepo->savedRecFinal[501]);
        self::assertSame(Situation::Approved->value, $resultRepo->savedSituations[501]);
        self::assertSame(8.0, $resultRepo->savedFinalMedia[502]);
        self::assertArrayNotHasKey(502, $resultRepo->savedSituations);
        self::assertSame('RESTAURADO', $resultRepo->savedSituations[503]);
        self::assertSame(Situation::Approved->value, $resultRepo->savedSituations[504]);
        self::assertSame([501, 504], $resultRepo->syncedEnrollments);
    }

    public function testValidationFailureMidBatchPropagatesAndLeavesPreviousStudentSavedWithoutTransaction(): void
    {
        $rulesRepo = $this->makeRulesRepo(
            classroom: new ClassroomStageContext(10, 19, isMultiStage: false, isMinorEducation: false),
            rule: $this->makeAverageRule(id: 55),
        );
        $resultRepo = $this->makeResultRepo(
            enrollmentStatuses: [
                601 => new EnrollmentStatusInfo(601, isActive: true, currentStatus: 'MATRICULADO'),
                602 => new EnrollmentStatusInfo(602, isActive: true, currentStatus: 'MATRICULADO'),
            ],
            failValidationForEnrollmentId: 602,
        );

        $service = new SaveGradesReleaseService($rulesRepo, $resultRepo);

        try {
            $service->handle(
                new SaveGradesReleaseInput(
                    classroomId: 10,
                    disciplineId: 3,
                    rule: 'N',
                    students: [
                        new ReleaseStudentGrades(601, [new ReleaseGradeEntry('8.0'), new ReleaseGradeEntry('8.0')]),
                        new ReleaseStudentGrades(602, [new ReleaseGradeEntry('abc'), new ReleaseGradeEntry('8.0')]),
                    ],
                ),
                $this->user,
            );
            self::fail('Era esperado ValidationFailedException no 2o aluno.');
        } catch (ValidationFailedException $e) {
            self::assertArrayHasKey('grade_1', $e->errors());
            // Sem transacao (Passo 6): 1o aluno permanece salvo.
            self::assertSame(8.0, $resultRepo->savedFinalMedia[601]);
            self::assertSame(Situation::Approved->value, $resultRepo->savedSituations[601]);
            self::assertArrayNotHasKey(602, $resultRepo->savedFinalMedia);
        }
    }

    public function testThrowsNotFoundWhenClassroomOrRuleIsMissing(): void
    {
        $missingClassroomService = new SaveGradesReleaseService(
            $this->makeRulesRepo(classroom: null, rule: null),
            $this->makeResultRepo([]),
        );

        try {
            $missingClassroomService->handle(new SaveGradesReleaseInput(999, 3, 'N', []), $this->user);
            self::fail('Era esperado NotFoundException para turma ausente.');
        } catch (NotFoundException) {
            // esperado
        }

        $missingRuleService = new SaveGradesReleaseService(
            $this->makeRulesRepo(
                classroom: new ClassroomStageContext(10, 19, isMultiStage: false, isMinorEducation: false),
                rule: null,
            ),
            $this->makeResultRepo([]),
        );

        $this->expectException(NotFoundException::class);
        $missingRuleService->handle(new SaveGradesReleaseInput(10, 3, 'N', []), $this->user);
    }

    private function makeAverageRule(int $id, string $ruleType = 'N'): GradeRulesData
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
            unitSpecs: [],
            countUnities: 2,
        );
    }

    private function makeRulesRepo(?ClassroomStageContext $classroom, ?GradeRulesData $rule): GradeRulesRepository
    {
        return new class ($classroom, $rule) extends GradeRulesRepository {
            public ?int $lastDirectStageId = null;

            public function __construct(
                private readonly ?ClassroomStageContext $classroom,
                private readonly ?GradeRulesData $rule,
            ) {
            }

            public function findClassroomContext(int $classroomId): ?ClassroomStageContext
            {
                return $this->classroom;
            }

            public function forStageDirectLegacy(int $stageId): ?GradeRulesData
            {
                $this->lastDirectStageId = $stageId;

                return $this->rule;
            }
        };
    }

    /**
     * @param array<int, EnrollmentStatusInfo>                    $enrollmentStatuses
     * @param array<int, array<int, float|int|string|null>>       $partialRecoveryByEnrollment
     * @param array<int, float|int|string|null>                   $rfGradeByEnrollment
     */
    private function makeResultRepo(
        array $enrollmentStatuses,
        array $partialRecoveryByEnrollment = [],
        array $rfGradeByEnrollment = [],
        ?int $failValidationForEnrollmentId = null,
    ): GradeResultRepository {
        return new class (
            $enrollmentStatuses,
            $partialRecoveryByEnrollment,
            $rfGradeByEnrollment,
            $failValidationForEnrollmentId,
        ) extends GradeResultRepository {
            /** @var array<int, float> */
            public array $savedFinalMedia = [];
            /** @var array<int, float> */
            public array $savedRecFinal = [];
            /** @var array<int, string> */
            public array $savedSituations = [];
            /** @var array<int, string> */
            public array $clearedSituations = [];
            /** @var list<int> */
            public array $syncedEnrollments = [];

            /**
             * @param array<int, EnrollmentStatusInfo>              $enrollmentStatuses
             * @param array<int, array<int, float|int|string|null>> $partialRecoveryByEnrollment
             * @param array<int, float|int|string|null>             $rfGradeByEnrollment
             */
            public function __construct(
                private readonly array $enrollmentStatuses,
                private readonly array $partialRecoveryByEnrollment,
                private readonly array $rfGradeByEnrollment,
                private readonly ?int $failValidationForEnrollmentId,
            ) {
            }

            public function saveReleaseGrades(
                int $enrollmentId,
                int $disciplineId,
                string $rule,
                ReleaseStudentGrades $studentGrades,
                ?int $finalRecoveryUnityId = null,
            ): GradeResultData {
                if ($this->failValidationForEnrollmentId === $enrollmentId) {
                    throw ValidationFailedException::forField('grade_1', 'Grade 1 must be a number.');
                }

                $unitGrades = [];
                foreach ($studentGrades->grades as $entry) {
                    $unitGrades[] = $rule === 'C' ? null : $entry->value;
                }

                return new GradeResultData(
                    id: $enrollmentId,
                    enrollmentId: $enrollmentId,
                    disciplineId: $disciplineId,
                    unitGrades: $unitGrades,
                    partialRecoveryGrades: $this->partialRecoveryByEnrollment[$enrollmentId] ?? [],
                    recFinal: $studentGrades->recFinal,
                    finalRecoveryGrade: $this->rfGradeByEnrollment[$enrollmentId] ?? null,
                );
            }

            public function saveFinalMedia(int $gradeResultId, float $finalMedia): void
            {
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

            public function clearFinalMediaAndSaveSituation(int $gradeResultId, string $situation): void
            {
                $this->clearedSituations[$gradeResultId] = $situation;
            }

            public function findEnrollmentStatusInfo(int $enrollmentId): ?EnrollmentStatusInfo
            {
                return $this->enrollmentStatuses[$enrollmentId] ?? null;
            }

            public function syncEnrollmentStatus(int $enrollmentId): void
            {
                $this->syncedEnrollments[] = $enrollmentId;
            }
        };
    }
}
