<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\GoldenMaster;

use ClassesController;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tag\Shared\Exception\NotFoundException;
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

    // --- Bug (a): falta inexistente derruba a action com Error (500) ---

    public function testMissingFaultThrowsInternalErrorCurrentBehavior(): void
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

        self::assertSame(CapturedAction::OUTCOME_INTERNAL_ERROR, $captured->outcome);
        self::assertSame(NotFoundException::class, $captured->exceptionClass);
    }

    public function testMissingFaultShouldReturnControlledErrorExpectedBehavior(): void
    {
        self::markTestIncomplete(
            'Bug #1392 (https://github.com/ipti/br.tag/issues/1392): justificar falta inexistente lanca Error (Attempt to assign property "justification" on null -> 500) em vez de retornar 404/400 controlado.'
        );
    }

    // --- Bug (b): texto entre 201 e 500 caracteres falha silenciosamente no save() ---

    public function testJustificationOver200CharsFailsSilentlyCurrentBehavior(): void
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
        $saved = $this->db()->createCommand(
            'SELECT justification FROM class_faults WHERE schedule_fk = :s AND student_fk = :st'
        )->queryScalar([
            ':s' => $base['schedules']['major_d1_s1'],
            ':st' => $studentId,
        ]);
        self::assertNull($saved);
    }

    public function testJustificationOver200CharsShouldMatchUiLimitOrReturnErrorExpectedBehavior(): void
    {
        self::markTestIncomplete(
            'Bug #1393 (https://github.com/ipti/br.tag/issues/1393): views/default/studentClassDiary.php permite maxlength=500, mas ClassFaults::rules() limita justification a 200 caracteres e save() falha silenciosamente sem avisar o usuario.'
        );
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

    // --- Bug (d): etapa menor altera justificativa de todas as aulas do dia sem checar unavailable ---

    public function testMinorStageJustificationUpdatesUnavailableSchedulesCurrentBehavior(): void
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
            'justification' => 'Afeta aula indisponivel',
        ]);

        $savedOnUnavailable = $this->db()->createCommand(
            'SELECT justification FROM class_faults WHERE schedule_fk = :s AND student_fk = :st'
        )->queryScalar([
            ':s' => $this->dataset['minorUnavailableScheduleId'],
            ':st' => $studentId,
        ]);
        self::assertSame('Afeta aula indisponivel', $savedOnUnavailable);
    }

    public function testMinorStageJustificationShouldIgnoreUnavailableSchedulesExpectedBehavior(): void
    {
        self::markTestIncomplete(
            'Bug #1395 (https://github.com/ipti/br.tag/issues/1395): na etapa menor, actionSaveJustification e StudentService::saveJustification atualizam justificativa de todas as aulas do dia sem filtrar unavailable = 0.'
        );
    }
}
