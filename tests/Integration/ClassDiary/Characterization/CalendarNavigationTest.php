<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\Characterization;

use ClassesController;
use CWebModule;
use DefaultController;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;
use Tag\Tests\Support\ClassDiary\CapturedAction;
use Tag\Tests\Support\ClassDiary\ClassDiaryDatasetBuilder;
use Tag\Tests\Support\ClassDiary\ClassDiaryWebHarness;
use Tag\Tests\Support\ClassDiary\LegacyClassDiaryRunner;
use Tag\Tests\Support\IntegrationTestCase;
use Yii;

use function class_exists;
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
 * Caracterizacao da navegacao por meses, dias e disciplinas do diario (R4-CLASSDIARY-17):
 * - `DefaultController::actionGetMonths` (com calendario, sem calendario, meio do mes atravessando o ano);
 * - `ClassesController::actionGetMonthsAndDisciplines` (professor vs. nao professor, etapa menor vs. maior, sem calendario, atravessando o ano);
 * - `DefaultController::actionGetDates` (etapa maior/menor, titular vs. substituto, sem aulas, `discipline_name` em `null`);
 * - `DefaultController::actionClassDays` (renderizacao da view `classDays` com os parametros de GET).
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CalendarNavigationTest extends IntegrationTestCase
{
    private const string SNAPSHOT_PATH = 'tests/_data/classdiary-characterization/calendar-navigation.json';
    private const string DIAGNOSTICS_PATH = 'tests/_data/classdiary-characterization/calendar-navigation-diagnostics.json';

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

    private int $noCalendarClassroomId;
    private int $crossYearClassroomId;
    private int $substituteUserId;
    private int $substituteInstructorId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dataset = (new ClassDiaryDatasetBuilder($this->db()))->build();

        // Duas disciplinas na matriz curricular da etapa maior (2020):
        // Matematica (3) vinculada ao professor via teaching_matrixes; Ciencias (5) apenas na matriz curricular.
        $this->db()->createCommand()->insert('curricular_matrix', [
            'stage_fk' => ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
            'discipline_fk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            'workload' => 100,
            'credits' => 4,
            'school_year' => ClassDiaryDatasetBuilder::SCHOOL_YEAR,
        ]);
        $matMatrixId = (int) $this->db()->getLastInsertID();

        $this->db()->createCommand()->insert('curricular_matrix', [
            'stage_fk' => ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
            'discipline_fk' => ClassDiaryDatasetBuilder::DISCIPLINE_CIENCIAS,
            'workload' => 80,
            'credits' => 3,
            'school_year' => ClassDiaryDatasetBuilder::SCHOOL_YEAR,
        ]);

        $teachingMajorId = (int) $this->db()->createCommand(
            'SELECT id FROM instructor_teaching_data WHERE instructor_fk = :i AND classroom_id_fk = :c LIMIT 1',
        )->queryScalar([
            ':i' => $this->dataset['instructorId'],
            ':c' => $this->dataset['majorClassroomId'],
        ]);
        $this->db()->createCommand()->insert('teaching_matrixes', [
            'teaching_data_fk' => $teachingMajorId,
            'curricular_matrix_fk' => $matMatrixId,
        ]);

        // Turma sem calendario vinculado
        $this->db()->createCommand()->insert('classroom', [
            'school_inep_fk' => $this->dataset['schoolInepId'],
            'name' => 'TURMA SEM CALENDARIO NAV',
            'edcenso_stage_vs_modality_fk' => ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
            'school_year' => ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            'calendar_fk' => null,
            'classroom_status' => 2,
            'initial_hour' => '07',
            'initial_minute' => '30',
            'final_hour' => '11',
            'final_minute' => '30',
            'week_days_monday' => 1,
            'week_days_tuesday' => 1,
            'week_days_wednesday' => 1,
            'week_days_thursday' => 1,
            'week_days_friday' => 1,
            'assistance_type' => 0,
            'modality' => 1,
            'turn' => 'M',
        ]);
        $this->noCalendarClassroomId = (int) $this->db()->getLastInsertID();
        $this->db()->createCommand()->insert('instructor_teaching_data', [
            'school_inep_id_fk' => $this->dataset['schoolInepId'],
            'instructor_fk' => $this->dataset['instructorId'],
            'classroom_id_fk' => $this->noCalendarClassroomId,
            'role' => 1,
        ]);

        // Calendario que comeca no meio do mes e atravessa o ano (2020-11-15 a 2021-02-10)
        $this->db()->createCommand()->insert('calendar', [
            'title' => 'Calendario Atravessa Ano',
            'start_date' => '2020-11-15',
            'end_date' => '2021-02-10',
            'school_year' => ClassDiaryDatasetBuilder::SCHOOL_YEAR,
        ]);
        $crossYearCalendarId = (int) $this->db()->getLastInsertID();

        $this->db()->createCommand()->insert('classroom', [
            'school_inep_fk' => $this->dataset['schoolInepId'],
            'name' => 'TURMA ATRAVESSA ANO NAV',
            'edcenso_stage_vs_modality_fk' => ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
            'school_year' => ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            'calendar_fk' => $crossYearCalendarId,
            'classroom_status' => 2,
            'initial_hour' => '07',
            'initial_minute' => '30',
            'final_hour' => '11',
            'final_minute' => '30',
            'week_days_monday' => 1,
            'week_days_tuesday' => 1,
            'week_days_wednesday' => 1,
            'week_days_thursday' => 1,
            'week_days_friday' => 1,
            'assistance_type' => 0,
            'modality' => 1,
            'turn' => 'M',
        ]);
        $this->crossYearClassroomId = (int) $this->db()->getLastInsertID();
        $this->db()->createCommand()->insert('instructor_teaching_data', [
            'school_inep_id_fk' => $this->dataset['schoolInepId'],
            'instructor_fk' => $this->dataset['instructorId'],
            'classroom_id_fk' => $this->crossYearClassroomId,
            'role' => 1,
        ]);

        // Professor substituto (role = 9) na turma maior + aula atribuida a ele no mesmo mes (marco/2020)
        $this->db()->createCommand()->insert('users', [
            'name' => 'Professor Substituto Nav',
            'username' => 'qa_classdiary_sub_nav',
            'password' => 'hash_placeholder',
            'active' => 1,
        ]);
        $this->substituteUserId = (int) $this->db()->getLastInsertID();

        $nationId = (int) $this->db()->createCommand('SELECT id FROM edcenso_nation LIMIT 1')->queryScalar();
        $this->db()->createCommand()->insert('instructor_identification', [
            'school_inep_id_fk' => $this->dataset['schoolInepId'],
            'name' => 'PROFESSOR SUBSTITUTO NAV',
            'birthday_date' => '15/06/1986',
            'sex' => 1,
            'color_race' => 0,
            'nationality' => 1,
            'edcenso_nation_fk' => $nationId,
            'deficiency' => 0,
            'users_fk' => $this->substituteUserId,
        ]);
        $this->substituteInstructorId = (int) $this->db()->getLastInsertID();

        $this->db()->createCommand()->insert('instructor_teaching_data', [
            'school_inep_id_fk' => $this->dataset['schoolInepId'],
            'instructor_fk' => $this->substituteInstructorId,
            'classroom_id_fk' => $this->dataset['majorClassroomId'],
            'role' => 9,
        ]);
        $substituteTeachingDataId = (int) $this->db()->getLastInsertID();

        $this->db()->createCommand()->insert('substitute_instructor', [
            'instructor_fk' => $this->substituteInstructorId,
            'teaching_data_fk' => $substituteTeachingDataId,
        ]);
        $substituteRecordId = (int) $this->db()->getLastInsertID();

        // Dois horarios no dia 11/03/2020 (quarta-feira, week_day=3) para o substituto,
        // garantindo deduplicacao por data e filtragem de substitute_instructor_fk IS NOT NULL.
        $this->db()->createCommand()->insert('schedule', [
            'instructor_fk' => $this->dataset['instructorId'],
            'discipline_fk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            'classroom_fk' => $this->dataset['majorClassroomId'],
            'day' => 11,
            'month' => ClassDiaryDatasetBuilder::MONTH_ONE,
            'year' => ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            'week' => 2,
            'week_day' => 3,
            'schedule' => 1,
            'turn' => 'M',
            'unavailable' => 0,
            'substitute_instructor_fk' => $substituteRecordId,
        ]);
        $this->db()->createCommand()->insert('schedule', [
            'instructor_fk' => $this->dataset['instructorId'],
            'discipline_fk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            'classroom_fk' => $this->dataset['majorClassroomId'],
            'day' => 11,
            'month' => ClassDiaryDatasetBuilder::MONTH_ONE,
            'year' => ClassDiaryDatasetBuilder::SCHOOL_YEAR,
            'week' => 2,
            'week_day' => 3,
            'schedule' => 2,
            'turn' => 'M',
            'unavailable' => 0,
            'substitute_instructor_fk' => $substituteRecordId,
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

    public function testCalendarNavigationMatchesCharacterizationSnapshot(): void
    {
        $behavior = [];
        $diagnostics = [];

        // 1. DefaultController::actionGetMonths
        $this->mountAs(['instructor'], $this->dataset['userId']);
        $this->recordJson(
            'default_get_months_with_calendar',
            $this->runner->run(DefaultController::class, 'actionGetMonths', [
                'classroom' => (string) $this->dataset['majorClassroomId'],
            ]),
            $behavior,
            $diagnostics,
        );
        $this->recordJson(
            'default_get_months_without_calendar',
            $this->runner->run(DefaultController::class, 'actionGetMonths', [
                'classroom' => (string) $this->noCalendarClassroomId,
            ]),
            $behavior,
            $diagnostics,
        );
        $this->recordJson(
            'default_get_months_mid_month_cross_year',
            $this->runner->run(DefaultController::class, 'actionGetMonths', [
                'classroom' => (string) $this->crossYearClassroomId,
            ]),
            $behavior,
            $diagnostics,
        );

        // 2. ClassesController::actionGetMonthsAndDisciplines (professor: etapa maior, menor, sem calendario, atravessa ano)
        $this->recordJson(
            'classes_get_months_disciplines_instructor_major',
            $this->runner->run(ClassesController::class, 'actionGetMonthsAndDisciplines', [
                'classroom' => (string) $this->dataset['majorClassroomId'],
            ]),
            $behavior,
            $diagnostics,
        );
        $this->recordJson(
            'classes_get_months_disciplines_instructor_minor',
            $this->runner->run(ClassesController::class, 'actionGetMonthsAndDisciplines', [
                'classroom' => (string) $this->dataset['minorClassroomId'],
            ]),
            $behavior,
            $diagnostics,
        );
        $this->recordJson(
            'classes_get_months_disciplines_without_calendar',
            $this->runner->run(ClassesController::class, 'actionGetMonthsAndDisciplines', [
                'classroom' => (string) $this->noCalendarClassroomId,
            ]),
            $behavior,
            $diagnostics,
        );
        $this->recordJson(
            'classes_get_months_disciplines_mid_month_cross_year',
            $this->runner->run(ClassesController::class, 'actionGetMonthsAndDisciplines', [
                'classroom' => (string) $this->crossYearClassroomId,
            ]),
            $behavior,
            $diagnostics,
        );

        // 3. DefaultController::actionGetDates (titular, menor com discipline='', sem aulas maior/menor)
        $this->recordJson(
            'default_get_dates_major_titular_instructor',
            $this->runner->run(DefaultController::class, 'actionGetDates', [
                'classroom' => (string) $this->dataset['majorClassroomId'],
                'year' => (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR,
                'month' => (string) ClassDiaryDatasetBuilder::MONTH_ONE,
                'discipline' => (string) ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            ]),
            $behavior,
            $diagnostics,
        );
        $this->recordJson(
            'default_get_dates_minor_empty_discipline',
            $this->runner->run(DefaultController::class, 'actionGetDates', [
                'classroom' => (string) $this->dataset['minorClassroomId'],
                'year' => (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR,
                'month' => (string) ClassDiaryDatasetBuilder::MONTH_ONE,
                'discipline' => '',
            ]),
            $behavior,
            $diagnostics,
        );
        $this->recordJson(
            'default_get_dates_major_no_schedules',
            $this->runner->run(DefaultController::class, 'actionGetDates', [
                'classroom' => (string) $this->dataset['majorClassroomId'],
                'year' => (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR,
                'month' => '8',
                'discipline' => (string) ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            ]),
            $behavior,
            $diagnostics,
        );
        $this->recordJson(
            'default_get_dates_minor_no_schedules',
            $this->runner->run(DefaultController::class, 'actionGetDates', [
                'classroom' => (string) $this->dataset['minorClassroomId'],
                'year' => (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR,
                'month' => '8',
                'discipline' => '',
            ]),
            $behavior,
            $diagnostics,
        );

        // 4. DefaultController::actionClassDays (pagina)
        $behavior['default_class_days_render'] = $this->captureClassDaysRender(
            'Matemática',
            'TURMA 6 ANO MAIOR GM',
        );

        // 5. Professor substituto em actionGetDates
        $this->remountAs(['instructor'], $this->substituteUserId);
        $this->recordJson(
            'default_get_dates_major_substitute_instructor',
            $this->runner->run(DefaultController::class, 'actionGetDates', [
                'classroom' => (string) $this->dataset['majorClassroomId'],
                'year' => (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR,
                'month' => (string) ClassDiaryDatasetBuilder::MONTH_ONE,
                'discipline' => (string) ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            ]),
            $behavior,
            $diagnostics,
        );

        // 6. Nao professor (admin) em actionGetMonthsAndDisciplines (recebe todas as disciplinas da matriz curricular)
        // e em actionGetDates (ve todas as aulas, titular + substituto)
        $this->remountAs(['admin'], $this->dataset['userId']);
        $this->recordJson(
            'classes_get_months_disciplines_admin_major',
            $this->runner->run(ClassesController::class, 'actionGetMonthsAndDisciplines', [
                'classroom' => (string) $this->dataset['majorClassroomId'],
            ]),
            $behavior,
            $diagnostics,
        );
        $this->recordJson(
            'default_get_dates_major_admin',
            $this->runner->run(DefaultController::class, 'actionGetDates', [
                'classroom' => (string) $this->dataset['majorClassroomId'],
                'year' => (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR,
                'month' => (string) ClassDiaryDatasetBuilder::MONTH_ONE,
                'discipline' => (string) ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            ]),
            $behavior,
            $diagnostics,
        );

        $this->assertMatchesJsonFile(self::SNAPSHOT_PATH, $behavior);
        $this->assertMatchesJsonFile(self::DIAGNOSTICS_PATH, $diagnostics);
    }

    /**
     * @param list<string> $roles
     */
    private function mountAs(array $roles, int $userId): void
    {
        $this->harness = new ClassDiaryWebHarness(
            db: $this->db(),
            schoolInep: $this->dataset['schoolInepId'],
            schoolYear: $this->dataset['schoolYear'],
            userId: $userId,
        );
        $this->harness->mount($roles);
    }

    /**
     * @param list<string> $roles
     */
    private function remountAs(array $roles, int $userId): void
    {
        $this->harness?->tearDown();
        $this->harness = null;
        $this->mountAs($roles, $userId);
    }

    /**
     * @param array<string, mixed> $behavior
     * @param array<string, mixed> $diagnostics
     */
    private function recordJson(
        string $scenario,
        CapturedAction $captured,
        array &$behavior,
        array &$diagnostics,
    ): void {
        $decoded = $captured->output !== ''
            ? json_decode($captured->output, true, 512, JSON_THROW_ON_ERROR)
            : null;

        if (is_array($decoded)) {
            $decoded = $this->normalizeIds($decoded);
        }

        $behavior[$scenario] = [
            'outcome' => $captured->outcome,
            'payload' => $decoded,
        ];
        $diagnostics[$scenario] = [
            'exceptionClass' => $captured->exceptionClass,
            'warnings' => $captured->warnings,
        ];
    }

    /**
     * @param array<mixed> $payload
     * @return array<mixed>
     */
    private function normalizeIds(array $payload): array
    {
        $idMap = [
            (string) $this->dataset['minorClassroomId'] => '<minorClassroom>',
            (string) $this->dataset['majorClassroomId'] => '<majorClassroom>',
            (string) $this->noCalendarClassroomId => '<noCalendarClassroom>',
            (string) $this->crossYearClassroomId => '<crossYearClassroom>',
        ];

        if (isset($payload['classroom_fk']) && isset($idMap[(string) $payload['classroom_fk']])) {
            $payload['classroom_fk'] = $idMap[(string) $payload['classroom_fk']];
        }

        return $payload;
    }

    /**
     * @return array{view: string, data: array<string, mixed>}
     */
    private function captureClassDaysRender(string $disciplineName, string $classroomName): array
    {
        if (!class_exists(DefaultController::class, false)) {
            require_once dirname(__DIR__, 4) . '/app/modules/classdiary/controllers/DefaultController.php';
        }
        $module = Yii::app()->getModule('classdiary') ?? new CWebModule('classdiary', null);

        $controller = new class ('default', $module) extends DefaultController {
            public string $renderedView = '';
            /** @var array<string, mixed> */
            public array $renderedData = [];

            public function render($view, $data = null, $return = false)
            {
                $this->renderedView = (string) $view;
                $this->renderedData = is_array($data) ? $data : [];

                return '';
            }
        };
        Yii::app()->setController($controller);
        $controller->actionClassDays($disciplineName, $classroomName);

        return [
            'view' => $controller->renderedView,
            'data' => $controller->renderedData,
        ];
    }

    /**
     * @param array<string, mixed> $actual
     */
    private function assertMatchesJsonFile(string $relativePath, array $actual): void
    {
        $actualJson = json_encode(
            $actual,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ) . "\n";

        $fullPath = dirname(__DIR__, 4) . '/' . $relativePath;
        if (getenv('GM_UPDATE') === '1') {
            $dir = dirname($fullPath);
            if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new RuntimeException(sprintf('Nao foi possivel criar %s', $dir));
            }
            file_put_contents($fullPath, $actualJson);
        }

        self::assertFileExists($fullPath);
        $expectedJson = file_get_contents($fullPath);
        self::assertIsString($expectedJson);
        self::assertSame($expectedJson, $actualJson);
    }
}
