<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\Characterization;

use ClassesController;
use CWebModule;
use DefaultController;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;
use Tag\Tests\Support\ClassDiary\ClassDiaryDatasetBuilder;
use Tag\Tests\Support\ClassDiary\ClassDiaryWebHarness;
use Tag\Tests\Support\ClassDiary\LegacyClassDiaryRunner;
use Tag\Tests\Support\IntegrationTestCase;
use Yii;

use function array_map;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function is_array;
use function is_dir;
use function json_decode;
use function json_encode;
use function mkdir;
use function sprintf;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Caracterizacao das listas de turmas do diario (R4-CLASSDIARY-16):
 * - `DefaultController::actionGetClassrooms` para professor (com/sem disciplina e turma de outra escola);
 * - `DefaultController::actionGetClassrooms` para nao professor (corrigido no passo 5);
 * - Listas de turmas das tres paginas (`actionClassContents`, `actionValidateClassContents`, `actionFrequency`).
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DiaryHomeClassroomsTest extends IntegrationTestCase
{
    private const string SNAPSHOT_PATH = 'tests/_data/classdiary-characterization/diary-home-classrooms.json';

    private ?ClassDiaryWebHarness $harness = null;
    private LegacyClassDiaryRunner $runner;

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

    protected function setUp(): void
    {
        parent::setUp();

        $this->dataset = (new ClassDiaryDatasetBuilder($this->db()))->build();

        // Vincula o professor tambem a uma matriz curricular (etapa maior) e a turma da outra escola
        $this->db()->createCommand()->insert('curricular_matrix', [
            'stage_fk' => ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
            'discipline_fk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            'workload' => 100,
            'credits' => 4,
            'school_year' => ClassDiaryDatasetBuilder::SCHOOL_YEAR,
        ]);
        $matrixId = (int) $this->db()->getLastInsertID();

        $teachingMajorId = (int) $this->db()->createCommand(
            'SELECT id FROM instructor_teaching_data WHERE instructor_fk = :i AND classroom_id_fk = :c LIMIT 1',
        )->queryScalar([
            ':i' => $this->dataset['instructorId'],
            ':c' => $this->dataset['majorClassroomId'],
        ]);
        $this->db()->createCommand()->insert('teaching_matrixes', [
            'teaching_data_fk' => $teachingMajorId,
            'curricular_matrix_fk' => $matrixId,
        ]);

        // Turma de outra escola no mesmo ano onde o professor tambem leciona (entra no ramo do professor)
        $this->db()->createCommand()->insert('instructor_teaching_data', [
            'school_inep_id_fk' => $this->dataset['otherSchoolInepId'],
            'instructor_fk' => $this->dataset['instructorId'],
            'classroom_id_fk' => $this->dataset['otherSchoolClassroomId'],
            'role' => 1,
            'contract_type' => 1,
            'register_type' => '51',
        ]);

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

    public function testInstructorHomeClassroomsMatchesCharacterizationSnapshot(): void
    {
        $this->mountAs(['instructor']);

        $allCaptured = $this->runner->run(DefaultController::class, 'actionGetClassrooms', ['discipline' => '']);
        $filteredCaptured = $this->runner->run(DefaultController::class, 'actionGetClassrooms', [
            'discipline' => (string) ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
        ]);
        $otherDiscCaptured = $this->runner->run(DefaultController::class, 'actionGetClassrooms', [
            'discipline' => (string) ClassDiaryDatasetBuilder::DISCIPLINE_CIENCIAS,
        ]);

        /** @var array<string, mixed> $all */
        $all = json_decode($allCaptured->output, true, 512, JSON_THROW_ON_ERROR);
        /** @var array<string, mixed> $filtered */
        $filtered = json_decode($filteredCaptured->output, true, 512, JSON_THROW_ON_ERROR);
        /** @var array<string, mixed> $otherDisc */
        $otherDisc = json_decode($otherDiscCaptured->output, true, 512, JSON_THROW_ON_ERROR);

        $snapshot = [
            'instructor_all' => $this->normalizeHomePayload($all),
            'instructor_discipline_mat' => $this->normalizeHomePayload($filtered),
            'instructor_discipline_cie' => $this->normalizeHomePayload($otherDisc),
        ];

        $this->assertMatchesSnapshot($snapshot);
    }

    public function testNonInstructorHomeClassroomsReturnsUnifiedPayload(): void
    {
        $this->mountAs(['admin']);

        $allCaptured = $this->runner->run(DefaultController::class, 'actionGetClassrooms', ['discipline' => '']);
        /** @var array<string, mixed> $all */
        $all = json_decode($allCaptured->output, true, 512, JSON_THROW_ON_ERROR);

        self::assertTrue($all['valid']);
        self::assertIsArray($all['classrooms']);
        self::assertIsArray($all['minorSchoolingClassroom']);
        self::assertCount(1, $all['classrooms']);
        self::assertSame($this->dataset['majorClassroomId'], $all['classrooms'][0]['id']);
        self::assertSame('Matemática', $all['classrooms'][0]['discipline_name']);
        self::assertNull($all['classrooms'][0]['instructor_name']);

        // Nao-professor filtra por escola: inclui apenas minorClassroom da escola da sessao (nao otherSchoolClassroom)
        self::assertCount(1, $all['minorSchoolingClassroom']);
        self::assertSame($this->dataset['minorClassroomId'], $all['minorSchoolingClassroom'][0]['id']);

        // Filtro por disciplina sem turmas devolve lista vazia (nao undefined)
        $filteredCaptured = $this->runner->run(DefaultController::class, 'actionGetClassrooms', [
            'discipline' => (string) ClassDiaryDatasetBuilder::DISCIPLINE_CIENCIAS,
        ]);
        /** @var array<string, mixed> $filtered */
        $filtered = json_decode($filteredCaptured->output, true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($filtered['valid']);
        self::assertSame([], $filtered['classrooms']);
        self::assertCount(1, $filtered['minorSchoolingClassroom']);
    }

    public function testPageClassroomListsForInstructorAndAdmin(): void
    {
        // Admin: apenas turmas da escola e ano da sessao, ordenadas por nome
        $this->mountAs(['admin']);
        self::assertSame(['TURMA 1 ANO MENOR GM', 'TURMA 6 ANO MAIOR GM'], $this->capturePageClassroomNames('actionClassContents'));
        self::assertSame(['TURMA 1 ANO MENOR GM', 'TURMA 6 ANO MAIOR GM'], $this->capturePageClassroomNames('actionValidateClassContents'));
        self::assertSame(['TURMA 1 ANO MENOR GM', 'TURMA 6 ANO MAIOR GM'], $this->capturePageClassroomNames('actionFrequency'));

        // Instructor: apenas turmas da escola e ano da sessao onde leciona (nao inclui outra escola nas paginas)
        $this->harness?->tearDown();
        $this->harness = null;
        $this->mountAs(['instructor']);
        self::assertSame(['TURMA 1 ANO MENOR GM', 'TURMA 6 ANO MAIOR GM'], $this->capturePageClassroomNames('actionClassContents'));
        self::assertSame(['TURMA 1 ANO MENOR GM', 'TURMA 6 ANO MAIOR GM'], $this->capturePageClassroomNames('actionValidateClassContents'));
        self::assertSame(['TURMA 1 ANO MENOR GM', 'TURMA 6 ANO MAIOR GM'], $this->capturePageClassroomNames('actionFrequency'));
    }

    /**
     * @param list<string> $roles
     */
    private function mountAs(array $roles): void
    {
        $this->harness = new ClassDiaryWebHarness(
            db: $this->db(),
            schoolInep: $this->dataset['schoolInepId'],
            schoolYear: $this->dataset['schoolYear'],
            userId: $this->dataset['userId'],
        );
        $this->harness->mount($roles);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function normalizeHomePayload(array $payload): array
    {
        $idMap = [
            $this->dataset['minorClassroomId'] => '<minorClassroom>',
            $this->dataset['majorClassroomId'] => '<majorClassroom>',
            $this->dataset['otherSchoolClassroomId'] => '<otherSchoolClassroom>',
        ];

        $normalizeList = static function (array $items) use ($idMap): array {
            return array_map(static function (array $item) use ($idMap): array {
                if (isset($item['id']) && isset($idMap[(int) $item['id']])) {
                    $item['id'] = $idMap[(int) $item['id']];
                }

                return $item;
            }, $items);
        };

        return [
            'valid' => $payload['valid'] ?? null,
            'classrooms' => is_array($payload['classrooms'] ?? null) ? $normalizeList($payload['classrooms']) : null,
            'minorSchoolingClassroom' => is_array($payload['minorSchoolingClassroom'] ?? null) ? $normalizeList($payload['minorSchoolingClassroom']) : null,
        ];
    }

    /**
     * @return list<string>
     */
    private function capturePageClassroomNames(string $actionMethod): array
    {
        if (!class_exists(ClassesController::class, false)) {
            require_once dirname(__DIR__, 4) . '/app/modules/classdiary/controllers/ClassesController.php';
        }
        $module = Yii::app()->getModule('classdiary') ?? new CWebModule('classdiary', null);

        $controller = new class ('classes', $module) extends ClassesController {
            /** @var array<string, mixed> */
            public array $renderedData = [];

            public function render($view, $data = null, $return = false)
            {
                $this->renderedData = is_array($data) ? $data : [];

                return '';
            }
        };
        Yii::app()->setController($controller);
        $controller->{$actionMethod}();

        /** @var list<object{name: string}> $classrooms */
        $classrooms = $controller->renderedData['classrooms'] ?? [];
        $names = [];
        foreach ($classrooms as $classroom) {
            $names[] = (string) $classroom->name;
        }

        return $names;
    }

    /**
     * @param array<string, mixed> $actual
     */
    private function assertMatchesSnapshot(array $actual): void
    {
        $actualJson = json_encode(
            $actual,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ) . "\n";

        $snapshotPath = dirname(__DIR__, 4) . '/' . self::SNAPSHOT_PATH;
        if (getenv('GM_UPDATE') === '1') {
            $dir = dirname($snapshotPath);
            if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new RuntimeException(sprintf('Nao foi possivel criar %s', $dir));
            }
            file_put_contents($snapshotPath, $actualJson);
        }

        self::assertFileExists($snapshotPath);
        $expectedJson = file_get_contents($snapshotPath);
        self::assertIsString($expectedJson);
        self::assertSame($expectedJson, $actualJson);
    }
}
