<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\GoldenMaster;

use CHttpException;
use CInlineAction;
use ClassesController;
use CWebModule;
use DefaultController;
use GetFrequency;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;
use Tag\Tests\Support\ClassDiary\CapturedAction;
use Tag\Tests\Support\ClassDiary\ClassDiaryDatasetBuilder;
use Tag\Tests\Support\ClassDiary\ClassDiaryWebHarness;
use Tag\Tests\Support\ClassDiary\FrequencyQueryDataset;
use Tag\Tests\Support\ClassDiary\LegacyClassDiaryRunner;
use Tag\Tests\Support\IntegrationTestCase;
use Throwable;
use Yii;

use function array_is_list;
use function array_map;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function is_array;
use function is_dir;
use function json_decode;
use function json_encode;
use function ksort;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_start;
use function preg_replace;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use function str_replace;
use function trim;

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
 * Golden master da consulta de frequencia (R4-CLASSDIARY-07):
 * - ClassesController::actionGetFrequency
 * - StudentService::getFrequency (via GetFrequency::exec)
 * - DefaultController::actionRenderFrequencyElementMobile
 *
 * Regravar snapshots exige `GM_UPDATE=1` e aprovacao humana registrada no card.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class FrequencyQueryGoldenMasterTest extends IntegrationTestCase
{
    private const string BEHAVIOR_SNAPSHOT_PATH = 'tests/_data/classdiary-golden-master/frequency-query.json';
    private const string DIAGNOSTICS_SNAPSHOT_PATH = 'tests/_data/classdiary-golden-master/frequency-query-diagnostics.json';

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

        // Registra assetManager em diretorio temporario e o modulo classdiary para renderPartial achar views/default/*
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

    public function testFrequencyQueryBehaviorMatchesGoldenMasterSnapshot(): void
    {
        ['behavior' => $behavior] = $this->executeAllScenarios();
        $this->assertMatchesSnapshot(
            self::BEHAVIOR_SNAPSHOT_PATH,
            $behavior,
            'Divergencia no golden master de comportamento da consulta de frequencia! Nao regrave sem aprovacao humana.',
        );
    }

    public function testFrequencyQueryDiagnosticsMatchGoldenMasterSnapshot(): void
    {
        ['diagnostics' => $diagnostics] = $this->executeAllScenarios();
        $this->assertMatchesSnapshot(
            self::DIAGNOSTICS_SNAPSHOT_PATH,
            $diagnostics,
            'Divergencia no golden master de diagnosticos da consulta de frequencia! Registre a decisao antes de atualizar.',
        );
    }

    /**
     * @return array{behavior: array<string, array<string, mixed>>, diagnostics: array<string, array<string, mixed>>}
     */
    private function executeAllScenarios(): array
    {
        $base = $this->dataset['base'];
        $minorId = $base['minorClassroomId'];
        $majorId = $base['majorClassroomId'];
        $emptyId = $this->dataset['emptyClassroomId'];
        $otherId = $base['otherSchoolClassroomId'];
        $year = (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR;
        $futureYear = (string) FrequencyQueryDataset::FUTURE_YEAR;
        $month = (string) ClassDiaryDatasetBuilder::MONTH_ONE;
        $emptyMonth = (string) FrequencyQueryDataset::EMPTY_MONTH;
        $discMat = (string) ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA;
        $dateBr = sprintf('%02d/%02d/%04d', ClassDiaryDatasetBuilder::DAY_ONE, ClassDiaryDatasetBuilder::MONTH_ONE, ClassDiaryDatasetBuilder::SCHOOL_YEAR);
        $emptyDateBr = sprintf('25/%02d/%04d', FrequencyQueryDataset::EMPTY_MONTH, ClassDiaryDatasetBuilder::SCHOOL_YEAR);

        $behavior = [];
        $diagnostics = [];

        $recordAction = function (string $name, string $entry, array $post, callable $exec) use (&$behavior, &$diagnostics): void {
            /** @var CapturedAction $captured */
            $captured = $exec();
            $decoded = $this->decodeOutput($captured->output);

            $behavior[$name] = [
                'entry' => $entry,
                'input' => $this->normalizeTokens($post),
                'outcome' => $captured->outcome,
                'payload' => $this->normalizeTokens($decoded),
            ];
            $diagnostics[$name] = [
                'warnings' => $captured->warnings,
                'exception_class' => $captured->exceptionClass,
            ];
        };

        // 1. ClassesController::actionGetFrequency
        $recordAction(
            'classes_get_frequency_minor_past_2020',
            'ClassesController::actionGetFrequency',
            ['classroom' => (string) $minorId, 'year' => $year, 'month' => $month, 'discipline' => ''],
            fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionGetFrequency', [
                'classroom' => (string) $minorId,
                'year' => $year,
                'month' => $month,
                'discipline' => '',
            ]),
        );

        $recordAction(
            'classes_get_frequency_minor_future_2099',
            'ClassesController::actionGetFrequency',
            ['classroom' => (string) $minorId, 'year' => $futureYear, 'month' => $month, 'discipline' => ''],
            fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionGetFrequency', [
                'classroom' => (string) $minorId,
                'year' => $futureYear,
                'month' => $month,
                'discipline' => '',
            ]),
        );

        $recordAction(
            'classes_get_frequency_major_with_discipline_past_2020',
            'ClassesController::actionGetFrequency',
            ['classroom' => (string) $majorId, 'year' => $year, 'month' => $month, 'discipline' => $discMat],
            fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionGetFrequency', [
                'classroom' => (string) $majorId,
                'year' => $year,
                'month' => $month,
                'discipline' => $discMat,
            ]),
        );

        $recordAction(
            'classes_get_frequency_major_without_discipline_past_2020',
            'ClassesController::actionGetFrequency',
            ['classroom' => (string) $majorId, 'year' => $year, 'month' => $month, 'discipline' => ''],
            fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionGetFrequency', [
                'classroom' => (string) $majorId,
                'year' => $year,
                'month' => $month,
                'discipline' => '',
            ]),
        );

        $recordAction(
            'classes_get_frequency_major_future_2099',
            'ClassesController::actionGetFrequency',
            ['classroom' => (string) $majorId, 'year' => $futureYear, 'month' => $month, 'discipline' => $discMat],
            fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionGetFrequency', [
                'classroom' => (string) $majorId,
                'year' => $futureYear,
                'month' => $month,
                'discipline' => $discMat,
            ]),
        );

        $recordAction(
            'classes_get_frequency_empty_enrollments',
            'ClassesController::actionGetFrequency',
            ['classroom' => (string) $emptyId, 'year' => $year, 'month' => $month, 'discipline' => ''],
            fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionGetFrequency', [
                'classroom' => (string) $emptyId,
                'year' => $year,
                'month' => $month,
                'discipline' => '',
            ]),
        );

        $recordAction(
            'classes_get_frequency_empty_month',
            'ClassesController::actionGetFrequency',
            ['classroom' => (string) $minorId, 'year' => $year, 'month' => $emptyMonth, 'discipline' => ''],
            fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionGetFrequency', [
                'classroom' => (string) $minorId,
                'year' => $year,
                'month' => $emptyMonth,
                'discipline' => '',
            ]),
        );

        // Professor titular (role=1): enxerga apenas aulas com substitute_instructor_fk IS NULL
        $recordAction(
            'classes_get_frequency_instructor_titular',
            'ClassesController::actionGetFrequency',
            ['classroom' => (string) $majorId, 'year' => $year, 'month' => $month, 'discipline' => $discMat, '_role' => 'instructor:titular'],
            function () use ($majorId, $year, $month, $discMat, $base): CapturedAction {
                $this->harness?->setRoles(['instructor']);
                $this->queryDataset->setInstructorTeachingRole($base['instructorId'], $majorId, 1);
                try {
                    return $this->runner->run(ClassesController::class, 'actionGetFrequency', [
                        'classroom' => (string) $majorId,
                        'year' => $year,
                        'month' => $month,
                        'discipline' => $discMat,
                    ]);
                } finally {
                    $this->harness?->setRoles(['admin']);
                }
            },
        );

        // Professor substituto (role=9): enxerga apenas aulas com substitute_instructor_fk IS NOT NULL
        $recordAction(
            'classes_get_frequency_instructor_substitute',
            'ClassesController::actionGetFrequency',
            ['classroom' => (string) $majorId, 'year' => $year, 'month' => $month, 'discipline' => $discMat, '_role' => 'instructor:substitute'],
            function () use ($majorId, $year, $month, $discMat, $base): CapturedAction {
                $this->harness?->setRoles(['instructor']);
                $this->queryDataset->setInstructorTeachingRole($base['instructorId'], $majorId, 9);
                try {
                    return $this->runner->run(ClassesController::class, 'actionGetFrequency', [
                        'classroom' => (string) $majorId,
                        'year' => $year,
                        'month' => $month,
                        'discipline' => $discMat,
                    ]);
                } finally {
                    $this->queryDataset->setInstructorTeachingRole($base['instructorId'], $majorId, 1);
                    $this->harness?->setRoles(['admin']);
                }
            },
        );

        $recordAction(
            'classes_get_frequency_other_school_403',
            'ClassesController::actionGetFrequency',
            ['classroom' => (string) $otherId, 'year' => $year, 'month' => $month, 'discipline' => ''],
            fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionGetFrequency', [
                'classroom' => (string) $otherId,
                'year' => $year,
                'month' => $month,
                'discipline' => '',
            ]),
        );

        // 2. StudentService::getFrequency via GetFrequency::exec
        $recordUseCase = function (string $name, array $args, ?int $sessionYearOverride = null) use (&$behavior, &$diagnostics): void {
            $previousYear = Yii::app()->user->year;
            if ($sessionYearOverride !== null) {
                Yii::app()->user->year = $sessionYearOverride;
            }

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
            $result = null;
            try {
                $usecase = new GetFrequency();
                $result = $usecase->exec($args['classroomFk'], $args['stageFk'], $args['disciplineFk'], $args['date']);
            } catch (Throwable $e) {
                $outcome = CapturedAction::OUTCOME_INTERNAL_ERROR;
                $exceptionClass = $e::class;
            } finally {
                restore_error_handler();
                Yii::app()->user->year = $previousYear;
            }

            $input = $args;
            if ($sessionYearOverride !== null) {
                $input['_sessionYear'] = $sessionYearOverride;
            }

            $behavior[$name] = [
                'entry' => 'GetFrequency::exec',
                'input' => $this->normalizeTokens($input),
                'outcome' => $outcome,
                'payload' => $this->normalizeTokens($result),
            ];
            $diagnostics[$name] = [
                'warnings' => $warnings,
                'exception_class' => $exceptionClass,
            ];
        };

        $recordUseCase('student_service_get_frequency_minor_past_year', [
            'classroomFk' => $minorId,
            'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
            'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            'date' => $dateBr,
        ], ClassDiaryDatasetBuilder::SCHOOL_YEAR);

        $recordUseCase('student_service_get_frequency_minor_future_year', [
            'classroomFk' => $minorId,
            'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
            'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            'date' => $dateBr,
        ], FrequencyQueryDataset::FUTURE_YEAR);

        $recordUseCase('student_service_get_frequency_major_past_year', [
            'classroomFk' => $majorId,
            'stageFk' => ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
            'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            'date' => $dateBr,
        ], ClassDiaryDatasetBuilder::SCHOOL_YEAR);

        $recordUseCase('student_service_get_frequency_empty_enrollments', [
            'classroomFk' => $emptyId,
            'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
            'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            'date' => $dateBr,
        ], ClassDiaryDatasetBuilder::SCHOOL_YEAR);

        $recordUseCase('student_service_get_frequency_empty_day', [
            'classroomFk' => $minorId,
            'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
            'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            'date' => $emptyDateBr,
        ], ClassDiaryDatasetBuilder::SCHOOL_YEAR);

        // 3. DefaultController::actionRenderFrequencyElementMobile (HTML normalizado)
        $recordMobileHtml = function (string $name, int $classroomId, int $stageFk, int $disciplineFk, string $date) use (&$behavior, &$diagnostics): void {
            $captured = $this->runRenderFrequencyElementMobile($classroomId, $stageFk, $disciplineFk, $date);
            $behavior[$name] = [
                'entry' => 'DefaultController::actionRenderFrequencyElementMobile',
                'input' => $this->normalizeTokens([
                    'classroomFk' => $classroomId,
                    'stageFk' => $stageFk,
                    'disciplineFk' => $disciplineFk,
                    'date' => $date,
                ]),
                'outcome' => $captured->outcome,
                'html' => $this->normalizeHtml($captured->output),
            ];
            $diagnostics[$name] = [
                'warnings' => $captured->warnings,
                'exception_class' => $captured->exceptionClass,
            ];
        };

        $recordMobileHtml(
            'default_render_frequency_mobile_minor',
            $minorId,
            ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
            ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            $dateBr,
        );

        $recordMobileHtml(
            'default_render_frequency_mobile_major',
            $majorId,
            ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
            ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
            $dateBr,
        );

        ksort($behavior);
        ksort($diagnostics);

        return [
            'behavior' => $behavior,
            'diagnostics' => $diagnostics,
        ];
    }

    private function runRenderFrequencyElementMobile(int $classroomFk, int $stageFk, int $disciplineFk, string $date): CapturedAction
    {
        $module = Yii::app()->getModule('classdiary');
        if (!$module instanceof CWebModule) {
            throw new RuntimeException('Modulo classdiary nao registrado no harness.');
        }

        $controller = new DefaultController('default', $module);
        $controller->setAction(new CInlineAction($controller, 'renderFrequencyElementMobile'));
        Yii::app()->setController($controller);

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

        ob_start();
        try {
            $controller->actionRenderFrequencyElementMobile($classroomFk, $stageFk, $disciplineFk, $date);
            $output = (string) ob_get_clean();
        } catch (CHttpException $httpException) {
            $output = (string) ob_get_clean();
            $outcome = sprintf('http-%d', (int) $httpException->statusCode);
        } catch (Throwable $throwable) {
            ob_end_clean();
            $outcome = CapturedAction::OUTCOME_INTERNAL_ERROR;
            $exceptionClass = $throwable::class;
        } finally {
            restore_error_handler();
        }

        return new CapturedAction(
            output: $output,
            outcome: $outcome,
            warnings: $warnings,
            exceptionClass: $exceptionClass,
        );
    }

    private function decodeOutput(string $output): mixed
    {
        if ($output === '') {
            return '';
        }

        $decoded = json_decode($output, true);

        return $decoded ?? $output;
    }

    private function normalizeHtml(string $html): string
    {
        $base = $this->dataset['base'];
        // Remove bloco <style>...</style> no final e normaliza espacos em branco
        $normalized = preg_replace('/<style\b[^>]*>.*?<\/style>/is', '', $html) ?? $html;

        // Normaliza script name de URLs geradas por createUrl em CLI (ex.: /vendor/bin/phpunit ou /index.php)
        $normalized = preg_replace('/href=\'[^\']*\?r=/', "href='/?r=", $normalized) ?? $normalized;

        // Substitui IDs auto-increment de alunos e turmas por tokens estaveis
        $replacements = [
            'classroomId=' . $base['minorClassroomId'] => 'classroomId=<minorClassroom>',
            'classroomId=' . $base['majorClassroomId'] => 'classroomId=<majorClassroom>',
            "data-classroom_id='" . $base['minorClassroomId'] . "'" => "data-classroom_id='<minorClassroom>'",
            "data-classroom_id='" . $base['majorClassroomId'] . "'" => "data-classroom_id='<majorClassroom>'",
        ];
        foreach ($base['students'] as $key => $student) {
            $token = sprintf('<student:%s>', $key);
            $replacements['studentId=' . $student['id']] = 'studentId=' . $token;
            $replacements['id="' . $student['id'] . '"'] = 'id="' . $token . '"';
            $replacements["data-studentId='" . $student['id'] . "'"] = "data-studentId='" . $token . "'";
        }

        $normalized = str_replace(array_keys($replacements), array_values($replacements), $normalized);
        $normalized = preg_replace('/\s+/', ' ', $normalized) ?? $normalized;

        return trim($normalized);
    }

    private function normalizeTokens(mixed $value): mixed
    {
        $base = $this->dataset['base'];
        $classroomTokens = [
            (string) $base['minorClassroomId'] => '<minorClassroom>',
            (string) $base['majorClassroomId'] => '<majorClassroom>',
            (string) $base['otherSchoolClassroomId'] => '<otherSchoolClassroom>',
            (string) $this->dataset['emptyClassroomId'] => '<emptyClassroom>',
        ];
        $studentTokens = [];
        foreach ($base['students'] as $key => $student) {
            $studentTokens[(string) $student['id']] = sprintf('<student:%s>', $key);
        }

        return $this->walkNormalize($value, $classroomTokens, $studentTokens);
    }

    /**
     * @param array<string, string> $classroomTokens
     * @param array<string, string> $studentTokens
     */
    private function walkNormalize(mixed $value, array $classroomTokens, array $studentTokens, ?string $parentKey = null): mixed
    {
        if (is_array($value)) {
            if (array_is_list($value)) {
                return array_map(
                    fn (mixed $item): mixed => $this->walkNormalize($item, $classroomTokens, $studentTokens),
                    $value,
                );
            }

            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = $this->walkNormalize($v, $classroomTokens, $studentTokens, (string) $k);
            }

            return $out;
        }

        if ($parentKey !== null && ($value !== null && $value !== '')) {
            $strVal = (string) $value;
            if (($parentKey === 'classroom' || $parentKey === 'classroomFk') && isset($classroomTokens[$strVal])) {
                return $classroomTokens[$strVal];
            }
            if ($parentKey === 'studentId' && isset($studentTokens[$strVal])) {
                return $studentTokens[$strVal];
            }
        }

        return $value;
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
