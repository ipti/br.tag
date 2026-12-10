<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\GoldenMaster;

use ClassesController;
use CWebModule;
use GetFrequency;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;
use Schedule;
use StudentEnrollment;
use Tag\Tests\Support\ClassDiary\ClassDiaryDatasetBuilder;
use Tag\Tests\Support\ClassDiary\ClassDiaryWebHarness;
use Tag\Tests\Support\ClassDiary\FrequencyQueryDataset;
use Tag\Tests\Support\IntegrationTestCase;

use function dirname;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function is_dir;
use function json_encode;
use function ksort;
use function mkdir;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;

use const E_DEPRECATED;
use const E_NOTICE;
use const E_WARNING;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Golden master da matriz de elegibilidade por status de matricula (R4-CLASSDIARY-07).
 *
 * Compara lado a lado as duas implementacoes legadas:
 * - ClassesController::verifyStatusEnrollment (publico)
 * - StudentService::verifyStatusEnrollment (via GetFrequency::exec -> campo `valid`)
 *
 * Torna explicita a divergencia no status 1 (MATRICULADO) entre as duas implementacoes.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class FrequencyEligibilityGoldenMasterTest extends IntegrationTestCase
{
    private const string SNAPSHOT_PATH = 'tests/_data/classdiary-golden-master/frequency-eligibility.json';

    private ?ClassDiaryWebHarness $harness = null;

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
     *     classroomId: int,
     *     scheduleId: int,
     *     cases: array<string, array{studentId: int, studentName: string, enrollmentId: int}>
     * }
     */
    private array $dataset;

    protected function setUp(): void
    {
        parent::setUp();

        $queryDataset = new FrequencyQueryDataset($this->db());
        $this->dataset = $queryDataset->buildForEligibilityMatrix();

        $base = $this->dataset['base'];
        $this->harness = new ClassDiaryWebHarness(
            db: $this->db(),
            schoolInep: $base['schoolInepId'],
            schoolYear: $base['schoolYear'],
            userId: $base['userId'],
        );
        $this->harness->mount(['admin']);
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

    public function testEligibilityMatrixMatchesGoldenMasterSnapshot(): void
    {
        $schedule = Schedule::model()->findByPk($this->dataset['scheduleId']);
        self::assertNotNull($schedule);

        $controller = new ClassesController('classes', new CWebModule('classdiary', null));
        $dateBr = sprintf(
            '%02d/%02d/%04d',
            ClassDiaryDatasetBuilder::DAY_ONE,
            ClassDiaryDatasetBuilder::MONTH_ONE,
            ClassDiaryDatasetBuilder::SCHOOL_YEAR,
        );

        // Captura warnings/deprecations legados (DateTime::createFromFormat com null e justification em null)
        set_error_handler(static function (int $severity): bool {
            return ($severity & (E_WARNING | E_NOTICE | E_DEPRECATED)) !== 0;
        });

        try {
            $getFrequency = new GetFrequency();
            /** @var array{valid: bool, students?: list<array{studentId: int|string, schedule: array<int|string, array{valid: bool}>}>} $serviceResponse */
            $serviceResponse = $getFrequency->exec(
                $this->dataset['classroomId'],
                ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                $dateBr,
            );

            $serviceValidByStudentId = [];
            foreach ($serviceResponse['students'] ?? [] as $studentRow) {
                $serviceValidByStudentId[(int) $studentRow['studentId']] = (bool) $studentRow['schedule'][1]['valid'];
            }

            $matrixResult = [];
            foreach ($this->dataset['cases'] as $caseKey => $case) {
                $enrollment = StudentEnrollment::model()->findByPk($case['enrollmentId']);
                self::assertNotNull($enrollment);

                $classesValid = (bool) $controller->verifyStatusEnrollment($enrollment, $schedule);
                $serviceValid = $serviceValidByStudentId[$case['studentId']] ?? null;

                $matrixResult[$caseKey] = [
                    'classes_controller_valid' => $classesValid,
                    'student_service_valid' => $serviceValid,
                    'diverges' => $classesValid !== $serviceValid,
                ];
            }
        } finally {
            restore_error_handler();
        }

        ksort($matrixResult);

        $actualJson = json_encode(
            $matrixResult,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ) . "\n";

        $snapshotPath = dirname(__DIR__, 4) . '/' . self::SNAPSHOT_PATH;

        if (getenv('GM_UPDATE') === '1') {
            $snapshotDir = dirname($snapshotPath);
            if (!is_dir($snapshotDir) && !mkdir($snapshotDir, 0775, true) && !is_dir($snapshotDir)) {
                throw new RuntimeException(sprintf('Nao foi possivel criar o diretorio de snapshot: %s', $snapshotDir));
            }
            file_put_contents($snapshotPath, $actualJson);
        }

        self::assertFileExists(
            $snapshotPath,
            sprintf('Snapshot ausente em %s. Gere com GM_UPDATE=1 apos aprovacao humana.', $snapshotPath),
        );

        $expectedJson = file_get_contents($snapshotPath);
        self::assertIsString($expectedJson);
        self::assertSame(
            $expectedJson,
            $actualJson,
            'Divergencia no golden master da matriz de elegibilidade! Nao regrave sem aprovacao humana.',
        );
    }
}
