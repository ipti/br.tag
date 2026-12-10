<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\GoldenMaster;

use CHttpException;
use CInlineAction;
use ClassesController;
use CWebModule;
use DefaultController;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;
use Tag\Tests\Support\ClassDiary\CapturedAction;
use Tag\Tests\Support\ClassDiary\ClassDiaryDatasetBuilder;
use Tag\Tests\Support\ClassDiary\ClassDiaryWebHarness;
use Tag\Tests\Support\ClassDiary\JustificationDataset;
use Tag\Tests\Support\ClassDiary\LegacyClassDiaryRunner;
use Tag\Tests\Support\ClassDiary\RecordingHttpRequest;
use Tag\Tests\Support\IntegrationTestCase;
use Throwable;
use Yii;

use function array_keys;
use function array_map;
use function array_values;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function implode;
use function is_callable;
use function is_dir;
use function json_encode;
use function ksort;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function preg_match;
use function preg_replace;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use function str_contains;
use function str_repeat;
use function str_replace;
use function sys_get_temp_dir;

use const E_DEPRECATED;
use const E_NOTICE;
use const E_USER_DEPRECATED;
use const E_USER_NOTICE;
use const E_USER_WARNING;
use const E_WARNING;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Golden master da justificativa de falta e da observacao do aluno (R4-CLASSDIARY-08):
 * - ClassesController::actionSaveJustification
 * - ClassesController::actionSaveJustifications
 * - DefaultController::actionStudentClassDiary
 *
 * Regravar snapshots exige `GM_UPDATE=1` e aprovacao humana registrada no card.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class JustificationGoldenMasterTest extends IntegrationTestCase
{
    private const string BEHAVIOR_SNAPSHOT_PATH = 'tests/_data/classdiary-golden-master/justification.json';
    private const string DIAGNOSTICS_SNAPSHOT_PATH = 'tests/_data/classdiary-golden-master/justification-diagnostics.json';

    private ?ClassDiaryWebHarness $harness = null;
    private JustificationDataset $justificationDataset;
    private RecordingHttpRequest $recordingRequest;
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

        $this->justificationDataset = new JustificationDataset($this->db());
        $this->dataset = $this->justificationDataset->build();

        $base = $this->dataset['base'];
        $this->harness = new ClassDiaryWebHarness(
            db: $this->db(),
            schoolInep: $base['schoolInepId'],
            schoolYear: $base['schoolYear'],
            userId: $base['userId'],
        );
        $this->harness->mount(['admin']);

        $this->recordingRequest = new RecordingHttpRequest();
        Yii::app()->setComponent('request', $this->recordingRequest);

        Yii::app()->setComponent('assetManager', Yii::createComponent([
            'class' => 'CAssetManager',
            'basePath' => sys_get_temp_dir(),
            'baseUrl' => '/assets',
        ]));
        Yii::app()->setModules([
            'classdiary' => [
                'class' => 'application.modules.classdiary.ClassdiaryModule',
            ],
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

    public function testJustificationBehaviorMatchesGoldenMasterSnapshot(): void
    {
        ['behavior' => $behavior] = $this->executeAllScenarios();
        $this->assertMatchesSnapshot(
            self::BEHAVIOR_SNAPSHOT_PATH,
            $behavior,
            'Divergencia no golden master de comportamento de justificativa/observacao! Nao regrave sem aprovacao humana.',
        );
    }

    public function testJustificationDiagnosticsMatchGoldenMasterSnapshot(): void
    {
        ['diagnostics' => $diagnostics] = $this->executeAllScenarios();
        $this->assertMatchesSnapshot(
            self::DIAGNOSTICS_SNAPSHOT_PATH,
            $diagnostics,
            'Divergencia no golden master de diagnosticos de justificativa/observacao! Registre a decisao antes de atualizar.',
        );
    }

    /**
     * @return array{behavior: array<string, array<string, mixed>>, diagnostics: array<string, array<string, mixed>>}
     */
    private function executeAllScenarios(): array
    {
        $behavior = [];
        $diagnostics = [];

        foreach ($this->scenarioDefinitions() as $name => $def) {
            $this->db()->createCommand('SAVEPOINT gm_just_scenario')->execute();
            $this->recordingRequest->reset();
            try {
                if (isset($def['setup']) && is_callable($def['setup'])) {
                    ($def['setup'])();
                }

                $logIdBefore = $this->lastLogId();

                /** @var CapturedAction $captured */
                $captured = ($def['exec'])();

                $outcome = $this->recordingRequest->hasRedirect() ? 'redirect' : $captured->outcome;
                $redirect = $this->recordingRequest->redirectUrl !== null
                    ? $this->normalizeRedirectUrl($this->recordingRequest->redirectUrl)
                    : null;

                $outputSummary = isset($def['summarizeOutput']) && is_callable($def['summarizeOutput'])
                    ? ($def['summarizeOutput'])($captured->output)
                    : $captured->output;

                $behavior[$name] = [
                    'entry' => $def['entry'],
                    'post' => $this->normalizeInput($def['post'] ?? []),
                    'get' => $this->normalizeInput($def['get'] ?? []),
                    'output' => $outputSummary,
                    'outcome' => $outcome,
                    'redirect' => $redirect,
                    'class_faults' => $this->snapshotClassFaults(),
                    'class_diaries' => $this->snapshotClassDiaries(),
                    'logs' => $this->snapshotLogsSince($logIdBefore),
                ];

                $diagnostics[$name] = [
                    'warnings' => $captured->warnings,
                    'exception_class' => $captured->exceptionClass,
                ];
            } finally {
                $this->db()->createCommand('ROLLBACK TO SAVEPOINT gm_just_scenario')->execute();
                $this->db()->createCommand('RELEASE SAVEPOINT gm_just_scenario')->execute();
            }
        }

        ksort($behavior);
        ksort($diagnostics);

        return [
            'behavior' => $behavior,
            'diagnostics' => $diagnostics,
        ];
    }

    /**
     * @return array<string, array{
     *     entry: string,
     *     post?: array<string, mixed>,
     *     get?: array<string, mixed>,
     *     setup?: callable(): void,
     *     exec: callable(): CapturedAction,
     *     summarizeOutput?: callable(string): mixed
     * }>
     */
    private function scenarioDefinitions(): array
    {
        $base = $this->dataset['base'];
        $minorId = $base['minorClassroomId'];
        $majorId = $base['majorClassroomId'];
        $otherId = $base['otherSchoolClassroomId'];
        $studentNoJust = $base['students']['matriculado_antes']['id'];
        $studentWithJust = $base['students']['transferido_depois']['id'];
        $studentNoFault = $base['students']['outro_status']['id'];
        $day = (string) ClassDiaryDatasetBuilder::DAY_ONE;
        $month = (string) ClassDiaryDatasetBuilder::MONTH_ONE;
        $year = (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR;
        $dateBr = sprintf('%02d/%02d/%04d', ClassDiaryDatasetBuilder::DAY_ONE, ClassDiaryDatasetBuilder::MONTH_ONE, ClassDiaryDatasetBuilder::SCHOOL_YEAR);
        $text200 = str_repeat('A', 200);
        $text201 = str_repeat('B', 201);
        $text250 = str_repeat('C', 250);

        $saveJust = fn (array $post): array => [
            'entry' => 'ClassesController::actionSaveJustification',
            'post' => $post,
            'exec' => fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionSaveJustification', $post),
        ];

        $saveJusts = fn (array $post): array => [
            'entry' => 'ClassesController::actionSaveJustifications',
            'post' => $post,
            'exec' => fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionSaveJustifications', $post),
        ];

        $studentDiary = function (array $args, array $post = [], ?callable $setup = null, ?callable $summarizeOutput = null): array {
            $def = [
                'entry' => 'DefaultController::actionStudentClassDiary',
                'post' => $post,
                'get' => $args,
                'exec' => fn (): CapturedAction => $this->runStudentClassDiary($args, $post),
            ];
            if ($setup !== null) {
                $def['setup'] = $setup;
            }
            if ($summarizeOutput !== null) {
                $def['summarizeOutput'] = $summarizeOutput;
            }

            return $def;
        };

        $summarizeHtml = static function (string $html): array {
            $justTagMatch = [];
            $justTag = preg_match('/<textarea\b[^>]*name="justification"[^>]*>/i', $html, $justTagMatch) === 1
                ? $justTagMatch[0]
                : '';
            $disabled = str_contains($justTag, 'disabled=');
            $obsMatch = [];
            $observation = preg_match('/<textarea[^>]*name="student_observation"[^>]*>(.*?)<\/textarea>/is', $html, $obsMatch) === 1
                ? $obsMatch[1]
                : null;

            return [
                'has_form' => str_contains($html, 'id="StudentClassDiary"'),
                'justification_disabled' => $disabled,
                'student_observation_value' => $observation,
            ];
        };

        return [
            // --- ClassesController::actionSaveJustification (etapa maior) ---
            'classes_save_justification_major_new_text' => $saveJust([
                'classroomId' => (string) $majorId,
                'day' => $day,
                'month' => $month,
                'year' => $year,
                'schedule' => '1',
                'studentId' => (string) $studentNoJust,
                'justification' => 'Atestado médico',
            ]),
            'classes_save_justification_major_replace_text' => $saveJust([
                'classroomId' => (string) $majorId,
                'day' => $day,
                'month' => $month,
                'year' => $year,
                'schedule' => '1',
                'studentId' => (string) $studentWithJust,
                'justification' => 'Justificativa atualizada',
            ]),
            'classes_save_justification_major_clear_empty' => $saveJust([
                'classroomId' => (string) $majorId,
                'day' => $day,
                'month' => $month,
                'year' => $year,
                'schedule' => '1',
                'studentId' => (string) $studentWithJust,
                'justification' => '',
            ]),
            'classes_save_justification_major_len_200' => $saveJust([
                'classroomId' => (string) $majorId,
                'day' => $day,
                'month' => $month,
                'year' => $year,
                'schedule' => '1',
                'studentId' => (string) $studentNoJust,
                'justification' => $text200,
            ]),
            'classes_save_justification_major_len_201' => $saveJust([
                'classroomId' => (string) $majorId,
                'day' => $day,
                'month' => $month,
                'year' => $year,
                'schedule' => '1',
                'studentId' => (string) $studentNoJust,
                'justification' => $text201,
            ]),
            'classes_save_justification_major_no_fault' => $saveJust([
                'classroomId' => (string) $majorId,
                'day' => $day,
                'month' => $month,
                'year' => $year,
                'schedule' => '1',
                'studentId' => (string) $studentNoFault,
                'justification' => 'Sem falta previa',
            ]),

            // --- ClassesController::actionSaveJustification (etapa menor) ---
            'classes_save_justification_minor_new_text' => $saveJust([
                'classroomId' => (string) $minorId,
                'day' => $day,
                'month' => $month,
                'year' => $year,
                'schedule' => '1',
                'studentId' => (string) $studentNoJust,
                'justification' => 'Atestado médico',
            ]),
            'classes_save_justification_minor_replace_text' => $saveJust([
                'classroomId' => (string) $minorId,
                'day' => $day,
                'month' => $month,
                'year' => $year,
                'schedule' => '1',
                'studentId' => (string) $studentWithJust,
                'justification' => 'Justificativa atualizada',
            ]),
            'classes_save_justification_minor_clear_empty' => $saveJust([
                'classroomId' => (string) $minorId,
                'day' => $day,
                'month' => $month,
                'year' => $year,
                'schedule' => '1',
                'studentId' => (string) $studentWithJust,
                'justification' => '',
            ]),
            'classes_save_justification_minor_len_200' => $saveJust([
                'classroomId' => (string) $minorId,
                'day' => $day,
                'month' => $month,
                'year' => $year,
                'schedule' => '1',
                'studentId' => (string) $studentNoJust,
                'justification' => $text200,
            ]),
            'classes_save_justification_minor_len_201' => $saveJust([
                'classroomId' => (string) $minorId,
                'day' => $day,
                'month' => $month,
                'year' => $year,
                'schedule' => '1',
                'studentId' => (string) $studentNoJust,
                'justification' => $text201,
            ]),
            'classes_save_justification_minor_no_fault' => $saveJust([
                'classroomId' => (string) $minorId,
                'day' => $day,
                'month' => $month,
                'year' => $year,
                'schedule' => '1',
                'studentId' => (string) $studentNoFault,
                'justification' => 'Sem falta previa',
            ]),
            'classes_save_justification_other_school_403' => $saveJust([
                'classroomId' => (string) $otherId,
                'day' => $day,
                'month' => $month,
                'year' => $year,
                'schedule' => '1',
                'studentId' => (string) $studentNoJust,
                'justification' => 'Bloqueado',
            ]),

            // --- ClassesController::actionSaveJustifications (dia inteiro) ---
            'classes_save_justifications_minor_with_fault' => $saveJusts([
                'classroomId' => (string) $minorId,
                'day' => $day,
                'month' => $month,
                'year' => $year,
                'studentId' => (string) $studentNoJust,
                'justification' => 'Justificativa dia inteiro',
            ]),
            'classes_save_justifications_minor_no_fault' => $saveJusts([
                'classroomId' => (string) $minorId,
                'day' => $day,
                'month' => $month,
                'year' => $year,
                'studentId' => (string) $studentNoFault,
                'justification' => 'Sem falta',
            ]),
            'classes_save_justifications_other_school_403' => $saveJusts([
                'classroomId' => (string) $otherId,
                'day' => $day,
                'month' => $month,
                'year' => $year,
                'studentId' => (string) $studentNoJust,
                'justification' => 'Bloqueado',
            ]),

            // --- DefaultController::actionStudentClassDiary ---
            'default_student_class_diary_get_with_fault' => $studentDiary(
                [
                    'studentId' => $studentWithJust,
                    'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'classroomId' => $minorId,
                    'schedule' => 1,
                    'date' => $dateBr,
                    'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                    'justification' => 'Justificativa anterior',
                ],
                [],
                function () use ($base, $studentWithJust): void {
                    $this->justificationDataset->insertClassDiary($base['schedules']['minor_d1_s1'], $studentWithJust, 'Observacao existente');
                },
                $summarizeHtml,
            ),
            'default_student_class_diary_get_without_fault' => $studentDiary(
                [
                    'studentId' => $studentNoFault,
                    'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'classroomId' => $minorId,
                    'schedule' => 1,
                    'date' => $dateBr,
                    'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                    'justification' => '',
                ],
                [],
                null,
                $summarizeHtml,
            ),
            'default_student_class_diary_post_justification_valid' => $studentDiary(
                [
                    'studentId' => $studentNoJust,
                    'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'classroomId' => $minorId,
                    'schedule' => 1,
                    'date' => $dateBr,
                    'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                    'justification' => '',
                ],
                ['justification' => 'Atestado pelo diario'],
            ),
            'default_student_class_diary_post_justification_len_250' => $studentDiary(
                [
                    'studentId' => $studentNoJust,
                    'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'classroomId' => $minorId,
                    'schedule' => 1,
                    'date' => $dateBr,
                    'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                    'justification' => '',
                ],
                ['justification' => $text250],
            ),
            'default_student_class_diary_post_justification_no_fault' => $studentDiary(
                [
                    'studentId' => $studentNoFault,
                    'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'classroomId' => $minorId,
                    'schedule' => 1,
                    'date' => $dateBr,
                    'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                    'justification' => '',
                ],
                ['justification' => 'Sem falta no diario'],
            ),
            'default_student_class_diary_post_observation_create' => $studentDiary(
                [
                    'studentId' => $studentNoJust,
                    'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'classroomId' => $minorId,
                    'schedule' => 1,
                    'date' => $dateBr,
                    'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                    'justification' => '',
                ],
                ['student_observation' => 'Aluno participativo na aula'],
            ),
            'default_student_class_diary_post_observation_update' => $studentDiary(
                [
                    'studentId' => $studentNoJust,
                    'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'classroomId' => $minorId,
                    'schedule' => 1,
                    'date' => $dateBr,
                    'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                    'justification' => '',
                ],
                ['student_observation' => 'Observacao atualizada'],
                function () use ($base, $studentNoJust): void {
                    $this->justificationDataset->insertClassDiary($base['schedules']['minor_d1_s1'], $studentNoJust, 'Observacao inicial');
                },
            ),
            'default_student_class_diary_post_observation_delete' => $studentDiary(
                [
                    'studentId' => $studentNoJust,
                    'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'classroomId' => $minorId,
                    'schedule' => 1,
                    'date' => $dateBr,
                    'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                    'justification' => '',
                ],
                ['student_observation' => ''],
                function () use ($base, $studentNoJust): void {
                    $this->justificationDataset->insertClassDiary($base['schedules']['minor_d1_s1'], $studentNoJust, 'Observacao para apagar');
                },
            ),
            'default_student_class_diary_post_both_fields' => $studentDiary(
                [
                    'studentId' => $studentNoJust,
                    'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'classroomId' => $minorId,
                    'schedule' => 1,
                    'date' => $dateBr,
                    'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                    'justification' => '',
                ],
                [
                    'justification' => 'Atestado combinado',
                    'student_observation' => 'Observacao combinada',
                ],
            ),
            'default_student_class_diary_missing_get_params' => [
                'entry' => 'DefaultController::actionStudentClassDiary',
                'get' => [],
                'post' => [],
                'exec' => fn (): CapturedAction => $this->runStudentClassDiary([], []),
            ],
            'default_student_class_diary_other_school_403' => $studentDiary(
                [
                    'studentId' => $studentNoJust,
                    'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'classroomId' => $otherId,
                    'schedule' => 1,
                    'date' => $dateBr,
                    'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                    'justification' => '',
                ],
                [],
            ),
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @param array<string, mixed> $post
     */
    private function runStudentClassDiary(array $args, array $post): CapturedAction
    {
        $module = Yii::app()->getModule('classdiary');
        if (!$module instanceof CWebModule) {
            throw new RuntimeException('Modulo classdiary nao registrado no harness.');
        }

        $controller = new DefaultController('default', $module);
        $controller->layout = false;
        $controller->setAction(new CInlineAction($controller, 'studentClassDiary'));
        Yii::app()->setController($controller);

        $previousPost = $_POST;
        $_POST = $post;

        /** @var list<string> $warnings */
        $warnings = [];
        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            $mask = E_WARNING | E_NOTICE | E_DEPRECATED | E_USER_WARNING | E_USER_NOTICE | E_USER_DEPRECATED;
            if (($severity & $mask) === 0) {
                return false;
            }
            $warnings[] = self::normalizeWarning($severity, $message);

            return true;
        });

        $outcome = CapturedAction::OUTCOME_OK;
        $exceptionClass = null;
        $output = '';

        $obLevel = ob_get_level();
        ob_start();
        try {
            $controller->actionStudentClassDiary(...array_values($args));
            $output = (string) ob_get_clean();
        } catch (CHttpException $httpException) {
            $output = (string) ob_get_clean();
            $outcome = sprintf('http-%d', (int) $httpException->statusCode);
        } catch (Throwable $throwable) {
            $outcome = CapturedAction::OUTCOME_INTERNAL_ERROR;
            $exceptionClass = $throwable::class;
        } finally {
            while (ob_get_level() > $obLevel) {
                ob_end_clean();
            }
            restore_error_handler();
            $_POST = $previousPost;
        }

        return new CapturedAction(
            output: $output,
            outcome: $outcome,
            warnings: $warnings,
            exceptionClass: $exceptionClass,
        );
    }

    private function lastLogId(): int
    {
        return (int) $this->db()->createCommand('SELECT COALESCE(MAX(id), 0) FROM log')->queryScalar();
    }

    /**
     * @return list<array{classroom: string, day: int, month: int, year: int, schedule: int, unavailable: int, student_name: string, justification: ?string}>
     */
    private function snapshotClassFaults(): array
    {
        $base = $this->dataset['base'];
        $scheduleIds = array_values($base['schedules']);
        $scheduleIds[] = $this->dataset['minorUnavailableScheduleId'];

        $placeholders = [];
        $params = [];
        foreach ($scheduleIds as $idx => $id) {
            $key = ':s' . $idx;
            $placeholders[] = $key;
            $params[$key] = $id;
        }

        $classroomTokens = [
            $base['minorClassroomId'] => '<minorClassroom>',
            $base['majorClassroomId'] => '<majorClassroom>',
            $base['otherSchoolClassroomId'] => '<otherSchoolClassroom>',
        ];

        $sql = sprintf(
            'SELECT s.classroom_fk, s.day, s.month, s.year, s.schedule, s.unavailable, st.name AS student_name, cf.justification
             FROM class_faults cf
             JOIN schedule s ON s.id = cf.schedule_fk
             JOIN student_identification st ON st.id = cf.student_fk
             WHERE cf.schedule_fk IN (%s)
             ORDER BY s.classroom_fk ASC, s.year ASC, s.month ASC, s.day ASC, s.schedule ASC, st.name ASC, cf.id ASC',
            implode(', ', $placeholders),
        );

        /** @var list<array{classroom_fk: string|int, day: string|int, month: string|int, year: string|int, schedule: string|int, unavailable: string|int, student_name: string, justification: ?string}> $rows */
        $rows = $this->db()->createCommand($sql)->queryAll(true, $params);

        return array_map(
            static fn (array $row): array => [
                'classroom' => $classroomTokens[(int) $row['classroom_fk']] ?? sprintf('<classroom:%d>', (int) $row['classroom_fk']),
                'day' => (int) $row['day'],
                'month' => (int) $row['month'],
                'year' => (int) $row['year'],
                'schedule' => (int) $row['schedule'],
                'unavailable' => (int) $row['unavailable'],
                'student_name' => (string) $row['student_name'],
                'justification' => $row['justification'],
            ],
            $rows,
        );
    }

    /**
     * @return list<array{classroom: string, day: int, month: int, year: int, schedule: int, student_name: string, diary: string}>
     */
    private function snapshotClassDiaries(): array
    {
        $base = $this->dataset['base'];
        $scheduleIds = array_values($base['schedules']);
        $scheduleIds[] = $this->dataset['minorUnavailableScheduleId'];

        $placeholders = [];
        $params = [];
        foreach ($scheduleIds as $idx => $id) {
            $key = ':d' . $idx;
            $placeholders[] = $key;
            $params[$key] = $id;
        }

        $classroomTokens = [
            $base['minorClassroomId'] => '<minorClassroom>',
            $base['majorClassroomId'] => '<majorClassroom>',
            $base['otherSchoolClassroomId'] => '<otherSchoolClassroom>',
        ];

        $sql = sprintf(
            'SELECT s.classroom_fk, s.day, s.month, s.year, s.schedule, st.name AS student_name, cd.diary
             FROM class_diaries cd
             JOIN schedule s ON s.id = cd.schedule_fk
             JOIN student_identification st ON st.id = cd.student_fk
             WHERE cd.schedule_fk IN (%s)
             ORDER BY s.classroom_fk ASC, s.year ASC, s.month ASC, s.day ASC, s.schedule ASC, st.name ASC, cd.id ASC',
            implode(', ', $placeholders),
        );

        /** @var list<array{classroom_fk: string|int, day: string|int, month: string|int, year: string|int, schedule: string|int, student_name: string, diary: string}> $rows */
        $rows = $this->db()->createCommand($sql)->queryAll(true, $params);

        return array_map(
            static fn (array $row): array => [
                'classroom' => $classroomTokens[(int) $row['classroom_fk']] ?? sprintf('<classroom:%d>', (int) $row['classroom_fk']),
                'day' => (int) $row['day'],
                'month' => (int) $row['month'],
                'year' => (int) $row['year'],
                'schedule' => (int) $row['schedule'],
                'student_name' => (string) $row['student_name'],
                'diary' => (string) $row['diary'],
            ],
            $rows,
        );
    }

    /**
     * @return list<array{reference: string, crud: string, additional_info: ?string}>
     */
    private function snapshotLogsSince(int $logIdBefore): array
    {
        /** @var list<array{reference: string, crud: string, additional_info: ?string}> $rows */
        $rows = $this->db()->createCommand(
            'SELECT reference, crud, additional_info FROM log WHERE id > :id ORDER BY id ASC'
        )->queryAll(true, [':id' => $logIdBefore]);

        return array_map(
            static fn (array $row): array => [
                'reference' => (string) $row['reference'],
                'crud' => (string) $row['crud'],
                'additional_info' => $row['additional_info'],
            ],
            $rows,
        );
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function normalizeInput(array $input): array
    {
        $base = $this->dataset['base'];
        $classroomTokens = [
            (string) $base['minorClassroomId'] => '<minorClassroom>',
            (string) $base['majorClassroomId'] => '<majorClassroom>',
            (string) $base['otherSchoolClassroomId'] => '<otherSchoolClassroom>',
        ];
        $studentTokens = [];
        foreach ($base['students'] as $key => $student) {
            $studentTokens[(string) $student['id']] = sprintf('<student:%s>', $key);
        }

        $normalized = [];
        foreach (array_keys($input) as $key) {
            $val = $input[$key];
            if (($key === 'classroomId' || $key === 'classroom_id') && isset($classroomTokens[(string) $val])) {
                $normalized[$key] = $classroomTokens[(string) $val];
            } elseif ($key === 'studentId' && isset($studentTokens[(string) $val])) {
                $normalized[$key] = $studentTokens[(string) $val];
            } else {
                $normalized[$key] = $val;
            }
        }
        ksort($normalized);

        return $normalized;
    }

    private function normalizeRedirectUrl(string $url): string
    {
        $base = $this->dataset['base'];
        $normalized = preg_replace('/^[^?]*\?r=/', '/?r=', $url) ?? $url;

        return str_replace(
            [
                'classroomFk=' . $base['minorClassroomId'],
                'classroomFk=' . $base['majorClassroomId'],
                'classroomFk=' . $base['otherSchoolClassroomId'],
            ],
            [
                'classroomFk=<minorClassroom>',
                'classroomFk=<majorClassroom>',
                'classroomFk=<otherSchoolClassroom>',
            ],
            $normalized,
        );
    }

    private static function normalizeWarning(int $severity, string $message): string
    {
        $label = match ($severity) {
            E_WARNING, E_USER_WARNING => 'WARNING',
            E_NOTICE, E_USER_NOTICE => 'NOTICE',
            E_DEPRECATED, E_USER_DEPRECATED => 'DEPRECATED',
            default => 'PHP',
        };

        $normalized = preg_replace('/ in \/[^\s]+ on line \d+/', '', $message) ?? $message;
        $normalized = preg_replace('/ in [A-Za-z]:\\\\[^\s]+ on line \d+/', '', $normalized) ?? $normalized;

        return sprintf('[%s] %s', $label, $normalized);
    }

    /**
     * @param array<string, mixed> $actual
     */
    private function assertMatchesSnapshot(string $relativePath, array $actual, string $failureMessage): void
    {
        $actualJson = json_encode(
            $actual,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ) . "\n";

        $snapshotPath = dirname(__DIR__, 4) . '/' . $relativePath;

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
        self::assertSame($expectedJson, $actualJson, $failureMessage);
    }
}
