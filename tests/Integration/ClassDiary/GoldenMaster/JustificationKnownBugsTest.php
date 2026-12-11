<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\GoldenMaster;

use ClassesController;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tag\Tests\Support\ClassDiary\CapturedAction;
use Tag\Tests\Support\ClassDiary\ClassDiaryDatasetBuilder;
use Tag\Tests\Support\ClassDiary\ClassDiaryWebHarness;
use Tag\Tests\Support\ClassDiary\JustificationDataset;
use Tag\Tests\Support\ClassDiary\LegacyClassDiaryRunner;
use Tag\Tests\Support\IntegrationTestCase;

use function dirname;
use function file_get_contents;
use function str_repeat;

/**
 * Caracterizacao e especificacao dos 4 bugs conhecidos na justificativa de falta e observacao do aluno (R4-CLASSDIARY-08).
 *
 * Os testes `*CurrentBehavior` confirmam o comportamento atual do legado (verdes).
 * Os testes `*ExpectedBehavior` registram o comportamento desejado com `markTestIncomplete`
 * para futura decisao de produto e abertura de issues.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class JustificationKnownBugsTest extends IntegrationTestCase
{
    private ?ClassDiaryWebHarness $harness = null;
    private LegacyClassDiaryRunner $runner;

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
     *     minorUnavailableScheduleId: int
     * }
     */
    private array $dataset;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dataset = (new JustificationDataset($this->db()))->build();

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

    // --- Bug (a): falta inexistente retorna erro controlado not_found (#1392) ---

    public function testMissingFaultReturnsControlledNotFoundError(): void
    {
        $base = $this->dataset['base'];
        $captured = $this->runner->run(ClassesController::class, 'actionSaveJustification', [
            'classroomId' => (string) $base['majorClassroomId'],
            'day' => (string) ClassDiaryDatasetBuilder::DAY_ONE,
            'month' => (string) ClassDiaryDatasetBuilder::MONTH_ONE,
            'year' => (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            'schedule' => '1',
            'studentId' => (string) $base['students']['outro_status']['id'],
            'justification' => 'Aluno sem falta',
        ]);

        self::assertSame(CapturedAction::OUTCOME_OK, $captured->outcome);
        self::assertStringContainsString('not_found', $captured->output);
    }

    // --- Bug (b): texto acima de 200 caracteres retorna erro explicito de validacao (#1393) ---

    public function testJustificationOver200CharsReturnsValidationError(): void
    {
        $base = $this->dataset['base'];
        $studentId = $base['students']['matriculado_antes']['id'];
        $captured = $this->runner->run(ClassesController::class, 'actionSaveJustification', [
            'classroomId' => (string) $base['majorClassroomId'],
            'day' => (string) ClassDiaryDatasetBuilder::DAY_ONE,
            'month' => (string) ClassDiaryDatasetBuilder::MONTH_ONE,
            'year' => (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            'schedule' => '1',
            'studentId' => (string) $studentId,
            'justification' => str_repeat('X', 201),
        ]);

        self::assertSame(CapturedAction::OUTCOME_OK, $captured->outcome);
        self::assertStringContainsString('validation_failed', $captured->output);
        $saved = $this->db()->createCommand(
            'SELECT justification FROM class_faults WHERE schedule_fk = :s AND student_fk = :st'
        )->queryScalar([
            ':s' => $base['schedules']['major_d1_s1'],
            ':st' => $studentId,
        ]);
        self::assertNull($saved);
    }

    // --- Bug (c): var_dump/exit removido na gravacao da observacao (corrigido em R4-CLASSDIARY-13 passo 8, #1394) ---

    public function testSaveStudentDiaryNoLongerContainsVarDumpOrExitAfterStep8(): void
    {
        $files = [
            dirname(__DIR__, 4) . '/app/modules/classdiary/usecases/SaveStudentDiary.php',
            dirname(__DIR__, 4) . '/app/modules/classdiary/services/StudentService.php',
            dirname(__DIR__, 4) . '/app/modules/classdiary/controllers/DefaultController.php',
            dirname(__DIR__, 4) . '/app/src/ClassDiary/Application/SaveStudentObservationService.php',
        ];

        foreach ($files as $file) {
            $source = file_get_contents($file);
            self::assertIsString($source);
            self::assertStringNotContainsString('var_dump(', $source);
            self::assertStringNotContainsString('exit(', $source);
        }
    }

    // --- Bug (d): etapa menor ignora aulas indisponiveis (unavailable = 1) (#1395) ---

    public function testMinorStageJustificationIgnoresUnavailableSchedules(): void
    {
        $base = $this->dataset['base'];
        $studentId = $base['students']['matriculado_antes']['id'];
        $this->runner->run(ClassesController::class, 'actionSaveJustification', [
            'classroomId' => (string) $base['minorClassroomId'],
            'day' => (string) ClassDiaryDatasetBuilder::DAY_ONE,
            'month' => (string) ClassDiaryDatasetBuilder::MONTH_ONE,
            'year' => (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            'schedule' => '1',
            'studentId' => (string) $studentId,
            'justification' => 'Nao afeta aula indisponivel',
        ]);

        $savedOnUnavailable = $this->db()->createCommand(
            'SELECT justification FROM class_faults WHERE schedule_fk = :s AND student_fk = :st'
        )->queryScalar([
            ':s' => $this->dataset['minorUnavailableScheduleId'],
            ':st' => $studentId,
        ]);
        self::assertNull($savedOnUnavailable);
    }
}
