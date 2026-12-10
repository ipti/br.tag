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

    // --- Bug (a): falta duplicada ao lancar duas vezes ---

    public function testDuplicateFaultSavesTwoRowsCurrentBehavior(): void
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
        self::assertSame(2, $count);
    }

    public function testDuplicateFaultShouldBeIdempotentExpectedBehavior(): void
    {
        self::markTestIncomplete(
            'Bug #1375 (https://github.com/ipti/br.tag/issues/1375): lancar fault=1 duas vezes para o mesmo aluno e schedule cria registros duplicados em class_faults.'
        );
    }

    // --- Bug (b): fault=1 individual nao consulta elegibilidade (turma inteira consulta) ---

    public function testIndividualFaultIgnoresEnrollmentEligibilityCurrentBehavior(): void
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

        self::assertSame(1, $this->countFaults($this->dataset['schedules']['major_d1_s1'], $deceasedStudentId));
    }

    public function testIndividualFaultShouldRespectEnrollmentEligibilityExpectedBehavior(): void
    {
        self::markTestIncomplete(
            'Bug #1376 (https://github.com/ipti/br.tag/issues/1376): fault=1 individual nao chama verifyStatusEnrollment, permitindo lancar falta para aluno falecido/transferido/matriculado depois da data.'
        );
    }

    // --- Bug (c): DefaultController::actionSaveFresquency nao filtra o ano ---

    public function testDefaultControllerSaveFresquencyDoesNotFilterYearCurrentBehavior(): void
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

        // Tambem grava falta no schedule de 2019 porque StudentService::getSechedulesToSaveFrequency nao filtra year
        self::assertSame(1, $this->countFaults($schedulePreviousYear, $studentId));
    }

    public function testDefaultControllerSaveFresquencyShouldFilterYearExpectedBehavior(): void
    {
        self::markTestIncomplete(
            'Bug #1377 (https://github.com/ipti/br.tag/issues/1377): StudentService::getSechedulesToSaveFrequency consulta schedule apenas por classroom_fk, day e month, ignorando o ano da data informada.'
        );
    }

    // --- Bug (d): actionSaveFrequencies marca todas as disciplinas do dia na etapa maior ---

    public function testSaveFrequenciesMarksAllDisciplinesOfDayOnMajorStageCurrentBehavior(): void
    {
        $studentId = $this->dataset['students']['matriculado_antes']['id'];
        $this->runner->run(ClassesController::class, 'actionSaveFrequencies', [
            'classroomId' => (string) $this->dataset['majorClassroomId'],
            'day' => (string) ClassDiaryDatasetBuilder::DAY_ONE,
            'month' => (string) ClassDiaryDatasetBuilder::MONTH_ONE,
            'year' => (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            'studentId' => (string) $studentId,
            'fault' => '1',
        ]);

        // Grava em Matematica (schedule 1) e Ciencias (schedule 2) sem filtrar disciplina
        self::assertSame(1, $this->countFaults($this->dataset['schedules']['major_d1_s1'], $studentId));
        self::assertSame(1, $this->countFaults($this->dataset['schedules']['major_d1_s2'], $studentId));
    }

    public function testSaveFrequenciesShouldRespectDisciplineOrBeRemovedExpectedBehavior(): void
    {
        self::markTestIncomplete(
            'Bug #1378 (https://github.com/ipti/br.tag/issues/1378): ClassesController::actionSaveFrequencies marca todas as disciplinas do dia na etapa maior sem filtro de disciplina.'
        );
    }

    // --- Bug (e): aula inexistente na etapa maior grava avisos PHP em vez de erro controlado ---

    public function testMissingScheduleOnMajorStageEmitsPhpWarningsCurrentBehavior(): void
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

        self::assertNotEmpty($captured->warnings);
    }

    public function testMissingScheduleOnMajorStageShouldReturnControlledErrorExpectedBehavior(): void
    {
        self::markTestIncomplete(
            'Bug #1379 (https://github.com/ipti/br.tag/issues/1379): ao informar schedule inexistente na etapa maior, saveFrequency acessa $schedule->id em null gerando warnings PHP em vez de erro controlado.'
        );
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
