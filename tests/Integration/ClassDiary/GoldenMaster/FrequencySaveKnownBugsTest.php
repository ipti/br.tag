<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\GoldenMaster;

use ClassesController;
use DefaultController;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tag\Tests\Support\ClassDiary\ClassDiaryDatasetBuilder;
use Tag\Tests\Support\ClassDiary\ClassDiaryWebHarness;
use Tag\Tests\Support\ClassDiary\LegacyClassDiaryRunner;
use Tag\Tests\Support\IntegrationTestCase;

use function sprintf;

/**
 * Caracterizacao e especificacao dos 5 bugs conhecidos no lancamento de frequencia (R4-CLASSDIARY-06).
 *
 * Os testes `*CurrentBehavior` confirmam o comportamento atual do legado (verdes).
 * Os testes `*ExpectedBehavior` registram o comportamento desejado com `markTestIncomplete`
 * para futura decisao de produto e abertura de issues.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class FrequencySaveKnownBugsTest extends IntegrationTestCase
{
    private ?ClassDiaryWebHarness $harness = null;
    private ClassDiaryDatasetBuilder $builder;

    /**
     * @var array{
     *     schoolInepId: string,
     *     otherSchoolInepId: string,
     *     schoolYear: int,
     *     userId: int,
     *     instructorId: int,
     *     calendarId: int,
     *     minorClassroomId: int,
     *     majorClassroomId: int,
     *     otherSchoolClassroomId: int,
     *     students: array<string, array{id: int, name: string}>,
     *     schedules: array<string, int>
     * }
     */
    private array $dataset;

    private LegacyClassDiaryRunner $runner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->builder = new ClassDiaryDatasetBuilder($this->db());
        $this->dataset = $this->builder->build();

        $this->harness = new ClassDiaryWebHarness(
            db: $this->db(),
            schoolInep: $this->dataset['schoolInepId'],
            schoolYear: $this->dataset['schoolYear'],
            userId: $this->dataset['userId'],
        );
        $this->harness->mount(['admin']);

        $this->runner = new LegacyClassDiaryRunner();
    }

    protected function tearDown(): void
    {
        try {
            $this->harness?->tearDown();
            $this->harness = null;
        } finally {
            parent::tearDown();
        }
    }

    // --- Bug (a): falta duplicada corrigida (#1375) ---

    public function testDuplicateFaultIsIdempotent(): void
    {
        $studentId = $this->dataset['students']['matriculado_antes']['id'];
        $post = [
            'classroomId' => (string) $this->dataset['majorClassroomId'],
            'day' => (string) ClassDiaryDatasetBuilder::DAY_ONE,
            'month' => (string) ClassDiaryDatasetBuilder::MONTH_ONE,
            'year' => (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            'schedule' => '1',
            'studentId' => (string) $studentId,
            'fault' => '1',
        ];

        $this->runner->run(ClassesController::class, 'actionSaveFrequency', $post);
        $this->runner->run(ClassesController::class, 'actionSaveFrequency', $post);

        $count = $this->countFaults($this->dataset['schedules']['major_d1_s1'], $studentId);
        self::assertSame(1, $count);
    }

    // --- Bug (b): fault=1 individual respeita elegibilidade (#1376) ---

    public function testIndividualFaultRespectsEnrollmentEligibility(): void
    {
        $deceasedStudentId = $this->dataset['students']['falecido']['id'];
        $this->runner->run(ClassesController::class, 'actionSaveFrequency', [
            'classroomId' => (string) $this->dataset['majorClassroomId'],
            'day' => (string) ClassDiaryDatasetBuilder::DAY_ONE,
            'month' => (string) ClassDiaryDatasetBuilder::MONTH_ONE,
            'year' => (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            'schedule' => '1',
            'studentId' => (string) $deceasedStudentId,
            'fault' => '1',
        ]);

        self::assertSame(0, $this->countFaults($this->dataset['schedules']['major_d1_s1'], $deceasedStudentId));
    }

    // --- Bug (c): DefaultController::actionSaveFresquency agora filtra o ano (corrigido em R4-CLASSDIARY-11, #1377) ---

    public function testDefaultControllerSaveFresquencyFiltersYearAfterExtraction(): void
    {
        $studentId = $this->dataset['students']['matriculado_antes']['id'];
        $schedulePreviousYear = $this->builder->addSchedule(
            $this->dataset['minorClassroomId'],
            ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            ClassDiaryDatasetBuilder::DAY_ONE,
            ClassDiaryDatasetBuilder::MONTH_ONE,
            ClassDiaryDatasetBuilder::SCHOOL_YEAR - 1,
            1,
        );

        $dateBr = sprintf(
            '%02d/%02d/%04d',
            ClassDiaryDatasetBuilder::DAY_ONE,
            ClassDiaryDatasetBuilder::MONTH_ONE,
            ClassDiaryDatasetBuilder::SCHOOL_YEAR,
        );

        $this->runner->run(DefaultController::class, 'actionSaveFresquency', [
            'classroom_id' => (string) $this->dataset['minorClassroomId'],
            'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
            'date' => $dateBr,
            'schedule' => '1',
            'studentId' => (string) $studentId,
            'fault' => '1',
        ]);

        // SaveFrequencyService filtra tambem por year (R4-CLASSDIARY-11): nao afeta o schedule de 2019
        self::assertSame(0, $this->countFaults($schedulePreviousYear, $studentId));
        self::assertSame(1, $this->countFaults($this->dataset['schedules']['minor_d1_s1'], $studentId));
    }

    // --- Bug (d): actionSaveFrequencies exige e filtra disciplina na etapa maior (#1378) ---

    public function testSaveFrequenciesFiltersByDisciplineOnMajorStage(): void
    {
        $studentId = $this->dataset['students']['matriculado_antes']['id'];

        // Sem disciplina na etapa maior -> erro de validacao controlado
        $withoutDiscipline = $this->runner->run(ClassesController::class, 'actionSaveFrequencies', [
            'classroomId' => (string) $this->dataset['majorClassroomId'],
            'day' => (string) ClassDiaryDatasetBuilder::DAY_ONE,
            'month' => (string) ClassDiaryDatasetBuilder::MONTH_ONE,
            'year' => (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            'studentId' => (string) $studentId,
            'fault' => '1',
        ]);
        self::assertStringContainsString('validation_failed', $withoutDiscipline->output);
        self::assertSame(0, $this->countFaults($this->dataset['schedules']['major_d1_s1'], $studentId));
        self::assertSame(0, $this->countFaults($this->dataset['schedules']['major_d1_s2'], $studentId));

        // Com disciplina Matematica -> grava apenas em schedule 1, nao afeta Ciencias (schedule 2)
        $this->runner->run(ClassesController::class, 'actionSaveFrequencies', [
            'classroomId' => (string) $this->dataset['majorClassroomId'],
            'day' => (string) ClassDiaryDatasetBuilder::DAY_ONE,
            'month' => (string) ClassDiaryDatasetBuilder::MONTH_ONE,
            'year' => (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            'discipline' => (string) ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            'studentId' => (string) $studentId,
            'fault' => '1',
        ]);
        self::assertSame(1, $this->countFaults($this->dataset['schedules']['major_d1_s1'], $studentId));
        self::assertSame(0, $this->countFaults($this->dataset['schedules']['major_d1_s2'], $studentId));
    }

    // --- Bug (e): aula inexistente na etapa maior retorna erro controlado 404 sem warnings (#1379) ---

    public function testMissingScheduleOnMajorStageReturnsControlledNotFoundWithoutWarnings(): void
    {
        $studentId = $this->dataset['students']['matriculado_antes']['id'];
        $captured = $this->runner->run(ClassesController::class, 'actionSaveFrequency', [
            'classroomId' => (string) $this->dataset['majorClassroomId'],
            'day' => (string) ClassDiaryDatasetBuilder::DAY_ONE,
            'month' => (string) ClassDiaryDatasetBuilder::MONTH_ONE,
            'year' => (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            'schedule' => '99',
            'studentId' => (string) $studentId,
            'fault' => '1',
        ]);

        self::assertSame([], $captured->warnings);
        self::assertStringContainsString('not_found', $captured->output);
    }

    private function countFaults(int $scheduleId, int $studentId): int
    {
        return (int) $this->db()->createCommand(
            'SELECT COUNT(*) FROM class_faults WHERE schedule_fk = :schedule_fk AND student_fk = :student_fk'
        )->queryScalar([
            ':schedule_fk' => $scheduleId,
            ':student_fk' => $studentId,
        ]);
    }
}
