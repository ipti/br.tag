<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\GoldenMaster;

use ClassesController;
use CWebModule;
use GetFrequency;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Schedule;
use StudentEnrollment;
use Tag\Tests\Support\ClassDiary\ClassDiaryDatasetBuilder;
use Tag\Tests\Support\ClassDiary\ClassDiaryWebHarness;
use Tag\Tests\Support\ClassDiary\FrequencyQueryDataset;
use Tag\Tests\Support\ClassDiary\LegacyClassDiaryRunner;
use Tag\Tests\Support\IntegrationTestCase;
use Yii;

use function json_decode;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use function str_contains;

use const E_DEPRECATED;
use const E_NOTICE;
use const E_WARNING;
use const JSON_THROW_ON_ERROR;

/**
 * Caracterizacao e especificacao dos 5 bugs conhecidos na consulta de frequencia (R4-CLASSDIARY-07).
 *
 * Os testes `*CurrentBehavior` confirmam o comportamento atual do legado (verdes).
 * Os testes `*ExpectedBehavior` registram o comportamento desejado com `markTestIncomplete`
 * para futura decisao de produto e abertura de issues.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class FrequencyQueryKnownBugsTest extends IntegrationTestCase
{
    private ?ClassDiaryWebHarness $harness = null;
    private FrequencyQueryDataset $queryDataset;

    /**
     * @var array{
     *     base: array{
     *         schoolInepId: string,
     *         otherSchoolInepId: string,
     *         schoolYear: int,
     *         userId: int,
     *         instructorId: int,
     *         calendarId: int,
     *         minorClassroomId: int,
     *         majorClassroomId: int,
     *         otherSchoolClassroomId: int,
     *         students: array<string, array{id: int, name: string}>,
     *         schedules: array<string, int>
     *     },
     *     emptyClassroomId: int,
     *     futureSchedules: array{minor_2099: int, major_2099: int},
     *     substituteScheduleId: int
     * }
     */
    private array $dataset;

    private LegacyClassDiaryRunner $runner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->queryDataset = new FrequencyQueryDataset($this->db());
        $this->dataset = $this->queryDataset->buildForQuery();

        $base = $this->dataset['base'];
        $this->harness = new ClassDiaryWebHarness(
            db: $this->db(),
            schoolInep: $base['schoolInepId'],
            schoolYear: $base['schoolYear'],
            userId: $base['userId'],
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

    // --- Bug (a): justification em null nao emite mais warning PHP 8.3 (corrigido em R4-CLASSDIARY-12, #1386) ---

    public function testNullJustificationDoesNotEmitPhpWarningAfterExtraction(): void
    {
        $base = $this->dataset['base'];
        $captured = $this->runner->run(ClassesController::class, 'actionGetFrequency', [
            'classroom' => (string) $base['minorClassroomId'],
            'year' => (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            'month' => (string) ClassDiaryDatasetBuilder::MONTH_ONE,
            'discipline' => '',
        ]);

        $hasWebWarning = false;
        foreach ($captured->warnings as $warning) {
            if (str_contains($warning, 'Attempt to read property "justification" on null')) {
                $hasWebWarning = true;
                break;
            }
        }
        self::assertFalse($hasWebWarning);

        /** @var array<string, mixed> $webPayload */
        $webPayload = json_decode($captured->output, true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($webPayload['valid']);
        self::assertNull($webPayload['students'][0]['schedules'][0]['justification']);

        $dateBr = sprintf('%02d/%02d/%04d', ClassDiaryDatasetBuilder::DAY_ONE, ClassDiaryDatasetBuilder::MONTH_ONE, ClassDiaryDatasetBuilder::SCHOOL_YEAR);
        $hasMobileWarning = false;
        set_error_handler(static function (int $severity, string $message) use (&$hasMobileWarning): bool {
            if (str_contains($message, 'Attempt to read property "justification" on null')) {
                $hasMobileWarning = true;
            }

            return ($severity & (E_WARNING | E_NOTICE | E_DEPRECATED)) !== 0;
        });
        try {
            $mobilePayload = (new GetFrequency())->exec(
                $base['minorClassroomId'],
                ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                $dateBr,
            );
        } finally {
            restore_error_handler();
        }
        self::assertFalse($hasMobileWarning);
        self::assertTrue($mobilePayload['valid']);
        self::assertNull($mobilePayload['students'][0]['schedule'][1]['justification']);
    }

    // --- Bug (b): status 1 (MATRICULADO) unificado entre web e mobile (#1387) ---

    public function testStatus1AgreesBetweenClassesControllerAndStudentService(): void
    {
        $base = $this->dataset['base'];
        $studentAfterId = $base['students']['matriculado_depois']['id'];
        $dateBr = sprintf('%02d/%02d/%04d', ClassDiaryDatasetBuilder::DAY_ONE, ClassDiaryDatasetBuilder::MONTH_ONE, ClassDiaryDatasetBuilder::SCHOOL_YEAR);

        $schedule = Schedule::model()->findByPk($base['schedules']['minor_d1_s1']);
        $enrollment = StudentEnrollment::model()->findByAttributes([
            'classroom_fk' => $base['minorClassroomId'],
            'student_fk' => $studentAfterId,
        ]);
        self::assertNotNull($schedule);
        self::assertNotNull($enrollment);

        $controller = new ClassesController('classes', new CWebModule('classdiary', null));

        set_error_handler(static fn (int $severity): bool => ($severity & (E_WARNING | E_NOTICE | E_DEPRECATED)) !== 0);
        try {
            $classesValid = (bool) $controller->verifyStatusEnrollment($enrollment, $schedule);
            /** @var array{students: list<array{studentId: int|string, schedule: array<int|string, array{valid: bool}>}>} $serviceRes */
            $serviceRes = (new GetFrequency())->exec(
                $base['minorClassroomId'],
                ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                $dateBr,
            );
        } finally {
            restore_error_handler();
        }

        $serviceValid = null;
        foreach ($serviceRes['students'] as $row) {
            if ((int) $row['studentId'] === $studentAfterId) {
                $serviceValid = (bool) $row['schedule'][1]['valid'];
                break;
            }
        }

        self::assertFalse($classesValid);
        self::assertFalse($serviceValid);
    }

    // --- Bug (c): available usa data completa do schedule nas duas entradas (#1388) ---

    public function testAvailableUsesFullScheduleDateConsistently(): void
    {
        $base = $this->dataset['base'];
        $dateBr = sprintf('%02d/%02d/%04d', ClassDiaryDatasetBuilder::DAY_ONE, ClassDiaryDatasetBuilder::MONTH_ONE, ClassDiaryDatasetBuilder::SCHOOL_YEAR);

        // Na consulta web (ClassesController), aula de 2099 tem available=false
        $captured = $this->runner->run(ClassesController::class, 'actionGetFrequency', [
            'classroom' => (string) $base['minorClassroomId'],
            'year' => (string) FrequencyQueryDataset::FUTURE_YEAR,
            'month' => (string) ClassDiaryDatasetBuilder::MONTH_ONE,
            'discipline' => '',
        ]);
        /** @var array{students: list<array{schedules: list<array{available: bool}>}>} $webRes */
        $webRes = json_decode($captured->output, true, 512, JSON_THROW_ON_ERROR);
        self::assertFalse($webRes['students'][0]['schedules'][0]['available']);

        // Em StudentService::getFrequency, aula real de 2020 continua available=true mesmo com sessao em 2099
        $previousYear = Yii::app()->user->year;
        Yii::app()->user->year = FrequencyQueryDataset::FUTURE_YEAR;
        set_error_handler(static fn (int $severity): bool => ($severity & (E_WARNING | E_NOTICE | E_DEPRECATED)) !== 0);
        try {
            /** @var array{students: list<array{schedule: array<int|string, array{available: bool}>}>} $mobileRes */
            $mobileRes = (new GetFrequency())->exec(
                $base['minorClassroomId'],
                ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                $dateBr,
            );
        } finally {
            restore_error_handler();
            Yii::app()->user->year = $previousYear;
        }

        self::assertTrue($mobileRes['students'][0]['schedule'][1]['available']);
    }

    // --- Bug (d): status 13 elegivel fora do periodo de ausencia (#1389) ---

    public function testStatus13IsEligibleOutsideAbsenceWindow(): void
    {
        $base = $this->dataset['base'];
        $studentId = $base['students']['saiu_retornou']['id'];
        $scheduleInsideAbsence = Schedule::model()->findByPk($base['schedules']['minor_d1_s1']);
        $scheduleAfterReadmission = Schedule::model()->findByPk($base['schedules']['minor_d2_s1']);
        $enrollment = StudentEnrollment::model()->findByAttributes([
            'classroom_fk' => $base['minorClassroomId'],
            'student_fk' => $studentId,
        ]);
        self::assertNotNull($scheduleInsideAbsence);
        self::assertNotNull($scheduleAfterReadmission);
        self::assertNotNull($enrollment);

        $controller = new ClassesController('classes', new CWebModule('classdiary', null));
        self::assertFalse((bool) $controller->verifyStatusEnrollment($enrollment, $scheduleInsideAbsence));
        self::assertTrue((bool) $controller->verifyStatusEnrollment($enrollment, $scheduleAfterReadmission));
    }

    // --- Bug (e): mensagem de turma sem matriculas unificada (#1390) ---

    public function testEmptyEnrollmentsErrorMessageIsUnifiedBetweenEntries(): void
    {
        $emptyId = $this->dataset['emptyClassroomId'];
        $dateBr = sprintf('%02d/%02d/%04d', ClassDiaryDatasetBuilder::DAY_ONE, ClassDiaryDatasetBuilder::MONTH_ONE, ClassDiaryDatasetBuilder::SCHOOL_YEAR);

        $captured = $this->runner->run(ClassesController::class, 'actionGetFrequency', [
            'classroom' => (string) $emptyId,
            'year' => (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            'month' => (string) ClassDiaryDatasetBuilder::MONTH_ONE,
            'discipline' => '',
        ]);
        /** @var array{error: string} $webRes */
        $webRes = json_decode($captured->output, true, 512, JSON_THROW_ON_ERROR);

        /** @var array{error: string} $mobileRes */
        $mobileRes = (new GetFrequency())->exec(
            $emptyId,
            ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
            ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            $dateBr,
        );

        self::assertSame('Matricule alunos nesta turma para trazer o quadro de frequência.', $webRes['error']);
        self::assertSame('Matricule alunos nesta turma para trazer o quadro de frequência.', $mobileRes['error']);
    }
}
