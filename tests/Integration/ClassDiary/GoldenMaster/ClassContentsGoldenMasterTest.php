<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\GoldenMaster;

use CHttpException;
use CInlineAction;
use ClassesController;
use CWebModule;
use DefaultController;
use GetAbilities;
use GetCoursePlans;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;
use Tag\Tests\Support\ClassDiary\CapturedAction;
use Tag\Tests\Support\ClassDiary\ClassDiaryDatasetBuilder;
use Tag\Tests\Support\ClassDiary\ClassDiaryWebHarness;
use Tag\Tests\Support\ClassDiary\ContentDataset;
use Tag\Tests\Support\ClassDiary\LegacyClassDiaryRunner;
use Tag\Tests\Support\IntegrationTestCase;
use Throwable;
use Yii;

use function array_is_list;
use function array_map;
use function array_values;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function implode;
use function is_array;
use function is_callable;
use function is_dir;
use function is_string;
use function json_decode;
use function json_encode;
use function ksort;
use function mkdir;
use function ob_end_clean;
use function ob_get_clean;
use function ob_get_level;
use function ob_start;
use function preg_replace;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use function str_starts_with;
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
 * Golden master do conteudo ministrado (consultar e salvar nas duas telas) e do plano de curso do diario (R4-CLASSDIARY-09):
 * - ClassesController::actionGetClassContents / actionSaveClassContents
 * - DefaultController::actionGetClassesContents / actionSaveClassContents / actionRenderAccordion
 * - GetCoursePlans::exec / GetAbilities::exec
 *
 * Regravar snapshots exige `GM_UPDATE=1` e aprovacao humana registrada no card.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ClassContentsGoldenMasterTest extends IntegrationTestCase
{
    private const string BEHAVIOR_SNAPSHOT_PATH = 'tests/_data/classdiary-golden-master/class-contents.json';
    private const string DIAGNOSTICS_SNAPSHOT_PATH = 'tests/_data/classdiary-golden-master/class-contents-diagnostics.json';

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
     *     teacherBUserId: int,
     *     teacherBInstructorId: int,
     *     plans: array<string, int>,
     *     courseClasses: array<string, int>,
     *     abilities: array<string, int>,
     *     futureSchedules: array{minor_2099: int, major_2099: int}
     * }
     */
    private array $dataset;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dataset = (new ContentDataset($this->db()))->build();
        $this->mountHarnessForUser($this->dataset['base']['userId'], 'qa_classdiary_gm', 'Professor Teste Diario', ['admin']);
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

    public function testClassContentsBehaviorMatchesGoldenMasterSnapshot(): void
    {
        ['behavior' => $behavior] = $this->executeAllScenarios();
        $this->assertMatchesSnapshot(
            self::BEHAVIOR_SNAPSHOT_PATH,
            $behavior,
            'Divergencia no golden master de comportamento de conteudo ministrado! Nao regrave sem aprovacao humana.',
        );
    }

    public function testClassContentsDiagnosticsMatchGoldenMasterSnapshot(): void
    {
        ['diagnostics' => $diagnostics] = $this->executeAllScenarios();
        $this->assertMatchesSnapshot(
            self::DIAGNOSTICS_SNAPSHOT_PATH,
            $diagnostics,
            'Divergencia no golden master de diagnosticos de conteudo ministrado! Registre a decisao antes de atualizar.',
        );
    }

    /**
     * @param list<string> $roles
     */
    private function mountHarnessForUser(int $userId, string $username, string $name, array $roles): void
    {
        $this->harness?->tearDown();

        $base = $this->dataset['base'];
        $this->harness = new ClassDiaryWebHarness(
            db: $this->db(),
            schoolInep: $base['schoolInepId'],
            schoolYear: $base['schoolYear'],
            userId: $userId,
            username: $username,
            userName: $name,
        );
        $this->harness->mount($roles);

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
    }

    /**
     * @return array{behavior: array<string, array<string, mixed>>, diagnostics: array<string, array<string, mixed>>}
     */
    private function executeAllScenarios(): array
    {
        $behavior = [];
        $diagnostics = [];

        foreach ($this->readScenarios() as $name => $def) {
            $this->db()->createCommand('SAVEPOINT gm_content_read')->execute();
            try {
                /** @var CapturedAction $captured */
                $captured = ($def['exec'])();
                $output = isset($def['transformOutput']) && is_callable($def['transformOutput'])
                    ? ($def['transformOutput'])($captured->output)
                    : $this->decodeOutput($captured->output);

                $behavior[$name] = [
                    'kind' => 'read',
                    'entry' => $def['entry'],
                    'input' => $this->normalizeTokens($def['input']),
                    'outcome' => $captured->outcome,
                    'output' => $this->normalizeTokens($output),
                ];
                $diagnostics[$name] = [
                    'warnings' => $captured->warnings,
                    'exception_class' => $captured->exceptionClass,
                ];
            } finally {
                $this->mountHarnessForUser($this->dataset['base']['userId'], 'qa_classdiary_gm', 'Professor Teste Diario', ['admin']);
                $this->db()->createCommand('ROLLBACK TO SAVEPOINT gm_content_read')->execute();
                $this->db()->createCommand('RELEASE SAVEPOINT gm_content_read')->execute();
            }
        }

        foreach ($this->writeScenarios() as $name => $def) {
            $this->db()->createCommand('SAVEPOINT gm_content_write')->execute();
            try {
                if (isset($def['setup']) && is_callable($def['setup'])) {
                    ($def['setup'])();
                }

                $logIdBefore = $this->lastLogId();

                /** @var CapturedAction $captured */
                $captured = ($def['exec'])();

                $behavior[$name] = [
                    'kind' => 'write',
                    'entry' => $def['entry'],
                    'input' => $this->normalizeTokens($def['input']),
                    'outcome' => $captured->outcome,
                    'output' => $captured->output,
                    'class_contents' => $this->snapshotClassContents(),
                    'class_diaries' => $this->snapshotClassDiaries(),
                    'schedule_diaries' => $this->snapshotScheduleDiaries(),
                    'course_classes' => $this->snapshotCourseClasses(),
                    'course_class_abilities' => $this->snapshotCourseClassAbilities(),
                    'logs' => $this->snapshotLogsSince($logIdBefore),
                ];
                $diagnostics[$name] = [
                    'warnings' => $captured->warnings,
                    'exception_class' => $captured->exceptionClass,
                ];
            } finally {
                $this->mountHarnessForUser($this->dataset['base']['userId'], 'qa_classdiary_gm', 'Professor Teste Diario', ['admin']);
                $this->db()->createCommand('ROLLBACK TO SAVEPOINT gm_content_write')->execute();
                $this->db()->createCommand('RELEASE SAVEPOINT gm_content_write')->execute();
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
     *     input: array<string, mixed>,
     *     exec: callable(): CapturedAction,
     *     transformOutput?: callable(string): mixed
     * }>
     */
    private function readScenarios(): array
    {
        $base = $this->dataset['base'];
        $minorId = $base['minorClassroomId'];
        $majorId = $base['majorClassroomId'];
        $otherId = $base['otherSchoolClassroomId'];
        $year = (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR;
        $futureYear = (string) ContentDataset::FUTURE_YEAR;
        $month = (string) ClassDiaryDatasetBuilder::MONTH_ONE;
        $emptyMonth = (string) ContentDataset::EMPTY_MONTH;
        $discMat = (string) ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA;
        $dateBr = sprintf('%02d/%02d/%04d', ClassDiaryDatasetBuilder::DAY_ONE, ClassDiaryDatasetBuilder::MONTH_ONE, ClassDiaryDatasetBuilder::SCHOOL_YEAR);
        $emptyDateBr = sprintf('25/%02d/%04d', ContentDataset::EMPTY_MONTH, ClassDiaryDatasetBuilder::SCHOOL_YEAR);

        return [
            'read_classes_get_contents_minor_admin' => [
                'entry' => 'ClassesController::actionGetClassContents',
                'input' => ['classroom' => $minorId, 'month' => $month, 'year' => $year, 'discipline' => '', '_role' => 'admin'],
                'exec' => fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionGetClassContents', [
                    'classroom' => (string) $minorId,
                    'month' => $month,
                    'year' => $year,
                    'discipline' => '',
                ]),
            ],
            'read_classes_get_contents_minor_instructor' => [
                'entry' => 'ClassesController::actionGetClassContents',
                'input' => ['classroom' => $minorId, 'month' => $month, 'year' => $year, 'discipline' => '', '_role' => 'instructor'],
                'exec' => function () use ($minorId, $month, $year): CapturedAction {
                    $this->harness?->setRoles(['instructor']);

                    return $this->runner->run(ClassesController::class, 'actionGetClassContents', [
                        'classroom' => (string) $minorId,
                        'month' => $month,
                        'year' => $year,
                        'discipline' => '',
                    ]);
                },
            ],
            'read_classes_get_contents_major_admin' => [
                'entry' => 'ClassesController::actionGetClassContents',
                'input' => ['classroom' => $majorId, 'month' => $month, 'year' => $year, 'discipline' => $discMat, '_role' => 'admin'],
                'exec' => fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionGetClassContents', [
                    'classroom' => (string) $majorId,
                    'month' => $month,
                    'year' => $year,
                    'discipline' => $discMat,
                ]),
            ],
            'read_classes_get_contents_major_instructor' => [
                'entry' => 'ClassesController::actionGetClassContents',
                'input' => ['classroom' => $majorId, 'month' => $month, 'year' => $year, 'discipline' => $discMat, '_role' => 'instructor'],
                'exec' => function () use ($majorId, $month, $year, $discMat): CapturedAction {
                    $this->harness?->setRoles(['instructor']);

                    return $this->runner->run(ClassesController::class, 'actionGetClassContents', [
                        'classroom' => (string) $majorId,
                        'month' => $month,
                        'year' => $year,
                        'discipline' => $discMat,
                    ]);
                },
            ],
            'read_classes_get_contents_major_no_discipline' => [
                'entry' => 'ClassesController::actionGetClassContents',
                'input' => ['classroom' => $majorId, 'month' => $month, 'year' => $year, 'discipline' => ''],
                'exec' => fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionGetClassContents', [
                    'classroom' => (string) $majorId,
                    'month' => $month,
                    'year' => $year,
                    'discipline' => '',
                ]),
            ],
            'read_classes_get_contents_empty_month' => [
                'entry' => 'ClassesController::actionGetClassContents',
                'input' => ['classroom' => $minorId, 'month' => $emptyMonth, 'year' => $year, 'discipline' => ''],
                'exec' => fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionGetClassContents', [
                    'classroom' => (string) $minorId,
                    'month' => $emptyMonth,
                    'year' => $year,
                    'discipline' => '',
                ]),
            ],
            'read_classes_get_contents_future_2099' => [
                'entry' => 'ClassesController::actionGetClassContents',
                'input' => ['classroom' => $minorId, 'month' => $month, 'year' => $futureYear, 'discipline' => ''],
                'exec' => fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionGetClassContents', [
                    'classroom' => (string) $minorId,
                    'month' => $month,
                    'year' => $futureYear,
                    'discipline' => '',
                ]),
            ],
            'read_classes_get_contents_other_school_403' => [
                'entry' => 'ClassesController::actionGetClassContents',
                'input' => ['classroom' => $otherId, 'month' => $month, 'year' => $year, 'discipline' => ''],
                'exec' => fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionGetClassContents', [
                    'classroom' => (string) $otherId,
                    'month' => $month,
                    'year' => $year,
                    'discipline' => '',
                ]),
            ],
            'read_default_get_contents_minor_instructor' => [
                'entry' => 'DefaultController::actionGetClassesContents',
                'input' => ['classroomFk' => $minorId, 'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO, 'date' => $dateBr, 'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, '_role' => 'instructor'],
                'exec' => function () use ($minorId, $dateBr): CapturedAction {
                    $this->harness?->setRoles(['instructor']);

                    return $this->runner->run(
                        DefaultController::class,
                        'actionGetClassesContents',
                        [],
                        [],
                        [$minorId, ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO, $dateBr, ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA],
                    );
                },
            ],
            'read_default_get_contents_minor_non_instructor' => [
                'entry' => 'DefaultController::actionGetClassesContents',
                'input' => ['classroomFk' => $minorId, 'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO, 'date' => $dateBr, 'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, '_role' => 'admin'],
                'exec' => fn (): CapturedAction => $this->runner->run(
                    DefaultController::class,
                    'actionGetClassesContents',
                    [],
                    [],
                    [$minorId, ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO, $dateBr, ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA],
                ),
            ],
            'read_default_get_contents_major_instructor' => [
                'entry' => 'DefaultController::actionGetClassesContents',
                'input' => ['classroomFk' => $majorId, 'stageFk' => ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO, 'date' => $dateBr, 'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, '_role' => 'instructor'],
                'exec' => function () use ($majorId, $dateBr): CapturedAction {
                    $this->harness?->setRoles(['instructor']);

                    return $this->runner->run(
                        DefaultController::class,
                        'actionGetClassesContents',
                        [],
                        [],
                        [$majorId, ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO, $dateBr, ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA],
                    );
                },
            ],
            'read_default_get_contents_empty_date' => [
                'entry' => 'DefaultController::actionGetClassesContents',
                'input' => ['classroomFk' => $minorId, 'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO, 'date' => $emptyDateBr, 'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA],
                'exec' => fn (): CapturedAction => $this->runner->run(
                    DefaultController::class,
                    'actionGetClassesContents',
                    [],
                    [],
                    [$minorId, ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO, $emptyDateBr, ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA],
                ),
            ],
            'read_course_plans_minor' => [
                'entry' => 'GetCoursePlans::exec',
                'input' => ['disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, 'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO],
                'exec' => fn (): CapturedAction => $this->captureCallable(
                    static fn (): string => json_encode(
                        array_values((new GetCoursePlans())->exec(ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO)),
                        JSON_THROW_ON_ERROR,
                    ),
                ),
            ],
            'read_course_plans_major' => [
                'entry' => 'GetCoursePlans::exec',
                'input' => ['disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, 'stageFk' => ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO],
                'exec' => fn (): CapturedAction => $this->captureCallable(
                    static fn (): string => json_encode(
                        array_values((new GetCoursePlans())->exec(ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO)),
                        JSON_THROW_ON_ERROR,
                    ),
                ),
            ],
            'read_abilities_minor' => [
                'entry' => 'GetAbilities::exec',
                'input' => ['disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, 'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO],
                'exec' => fn (): CapturedAction => $this->captureCallable(function (): string {
                    $all = (new GetAbilities())->exec(ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO);
                    $gmOnly = [];
                    foreach ($all as $label) {
                        if (is_string($label) && str_starts_with($label, '(GM')) {
                            $gmOnly[] = $label;
                        }
                    }

                    return json_encode($gmOnly, JSON_THROW_ON_ERROR);
                }),
            ],
            'read_abilities_major' => [
                'entry' => 'GetAbilities::exec',
                'input' => ['disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, 'stageFk' => ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO],
                'exec' => fn (): CapturedAction => $this->captureCallable(function (): string {
                    $all = (new GetAbilities())->exec(ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA, ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO);
                    $gmOnly = [];
                    foreach ($all as $label) {
                        if (is_string($label) && str_starts_with($label, '(GM')) {
                            $gmOnly[] = $label;
                        }
                    }

                    return json_encode($gmOnly, JSON_THROW_ON_ERROR);
                }),
            ],
            'read_render_accordion_consecutive' => [
                'entry' => 'DefaultController::actionRenderAccordion',
                'input' => ['coursePlanId' => $this->dataset['plans']['a_major_mat'], 'plan_name' => 'PLANO A MAIOR MAT'],
                'exec' => fn (): CapturedAction => $this->runRenderAccordion($this->dataset['plans']['a_major_mat'], 'PLANO A MAIOR MAT'),
                'transformOutput' => fn (string $raw): array => $this->splitAccordionOutput($raw),
            ],
            'read_render_accordion_sparse' => [
                'entry' => 'DefaultController::actionRenderAccordion',
                'input' => ['coursePlanId' => $this->dataset['plans']['a_sparse'], 'plan_name' => 'PLANO A SALTO ORDEM'],
                'exec' => fn (): CapturedAction => $this->runRenderAccordion($this->dataset['plans']['a_sparse'], 'PLANO A SALTO ORDEM'),
                'transformOutput' => fn (string $raw): array => $this->splitAccordionOutput($raw),
            ],
        ];
    }

    /**
     * @return array<string, array{
     *     entry: string,
     *     input: array<string, mixed>,
     *     setup?: callable(): void,
     *     exec: callable(): CapturedAction
     * }>
     */
    private function writeScenarios(): array
    {
        $base = $this->dataset['base'];
        $minorId = $base['minorClassroomId'];
        $majorId = $base['majorClassroomId'];
        $year = (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR;
        $month1 = (string) ClassDiaryDatasetBuilder::MONTH_ONE;
        $month2 = (string) ClassDiaryDatasetBuilder::MONTH_TWO;
        $discMat = (string) ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA;
        $dateBr1 = sprintf('%02d/%02d/%04d', ClassDiaryDatasetBuilder::DAY_ONE, ClassDiaryDatasetBuilder::MONTH_ONE, ClassDiaryDatasetBuilder::SCHOOL_YEAR);
        $cc = $this->dataset['courseClasses'];
        $plans = $this->dataset['plans'];
        $ab = $this->dataset['abilities'];

        $sCreate = $base['students']['matriculado_antes']['id'];
        $sUpdate = $base['students']['transferido_depois']['id'];
        $sDelete = $base['students']['outro_status']['id'];

        return [
            'write_classes_save_minor_full_crud' => [
                'entry' => 'ClassesController::actionSaveClassContents',
                'input' => [
                    'classroom' => $minorId,
                    'month' => $month1,
                    'year' => $year,
                    'discipline' => '',
                    'classContents' => [[
                        'day' => ClassDiaryDatasetBuilder::DAY_ONE,
                        'diary' => 'Diario geral atualizado menor',
                        'contents' => [$cc['a_minor_mat_1'], $cc['a_minor_mat_2']],
                        'students' => [
                            ['id' => $sCreate, 'diary' => 'Novo diario aluno'],
                            ['id' => $sUpdate, 'diary' => 'Diario aluno atualizado'],
                            ['id' => $sDelete, 'diary' => ''],
                        ],
                    ]],
                ],
                'exec' => fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionSaveClassContents', [
                    'classroom' => (string) $minorId,
                    'month' => $month1,
                    'year' => $year,
                    'discipline' => '',
                    'classContents' => [[
                        'day' => ClassDiaryDatasetBuilder::DAY_ONE,
                        'diary' => 'Diario geral atualizado menor',
                        'contents' => [$cc['a_minor_mat_1'], $cc['a_minor_mat_2']],
                        'students' => [
                            ['id' => $sCreate, 'diary' => 'Novo diario aluno'],
                            ['id' => $sUpdate, 'diary' => 'Diario aluno atualizado'],
                            ['id' => $sDelete, 'diary' => ''],
                        ],
                    ]],
                ]),
            ],
            'write_classes_save_major_new_day_log_c' => [
                'entry' => 'ClassesController::actionSaveClassContents',
                'input' => [
                    'classroom' => $majorId,
                    'month' => $month2,
                    'year' => $year,
                    'discipline' => $discMat,
                    'classContents' => [[
                        'day' => ClassDiaryDatasetBuilder::DAY_TWO,
                        'diary' => 'Diario mes 4',
                        'contents' => [$cc['a_major_mat_2']],
                        'students' => [
                            ['id' => $sCreate, 'diary' => 'Observacao mes 4'],
                        ],
                    ]],
                ],
                'exec' => fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionSaveClassContents', [
                    'classroom' => (string) $majorId,
                    'month' => $month2,
                    'year' => $year,
                    'discipline' => $discMat,
                    'classContents' => [[
                        'day' => ClassDiaryDatasetBuilder::DAY_TWO,
                        'diary' => 'Diario mes 4',
                        'contents' => [$cc['a_major_mat_2']],
                        'students' => [
                            ['id' => $sCreate, 'diary' => 'Observacao mes 4'],
                        ],
                    ]],
                ]),
            ],
            'write_classes_save_minor_clear_all_log_d' => [
                'entry' => 'ClassesController::actionSaveClassContents',
                'input' => [
                    'classroom' => $minorId,
                    'month' => $month1,
                    'year' => $year,
                    'discipline' => '',
                    'classContents' => [[
                        'day' => ClassDiaryDatasetBuilder::DAY_ONE,
                        'diary' => '',
                        'contents' => [],
                        'students' => [],
                    ]],
                ],
                'setup' => function () use ($base, $cc): void {
                    // Remove conteudo de B para que after seja 0 e Log::saveBatchAction gere crud = D
                    $this->db()->createCommand()->delete(
                        'class_contents',
                        'schedule_fk = :s AND course_class_fk = :cc',
                        [':s' => $base['schedules']['minor_d1_s1'], ':cc' => $cc['b_minor_mat_1']],
                    );
                },
                'exec' => fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionSaveClassContents', [
                    'classroom' => (string) $minorId,
                    'month' => $month1,
                    'year' => $year,
                    'discipline' => '',
                    'classContents' => [[
                        'day' => ClassDiaryDatasetBuilder::DAY_ONE,
                        'diary' => '',
                        'contents' => [],
                        'students' => [],
                    ]],
                ]),
            ],
            'write_classes_save_day_without_contents_key' => [
                'entry' => 'ClassesController::actionSaveClassContents',
                'input' => [
                    'classroom' => $minorId,
                    'month' => $month1,
                    'year' => $year,
                    'discipline' => '',
                    'classContents' => [[
                        'day' => ClassDiaryDatasetBuilder::DAY_ONE,
                        'diary' => 'Sem chave contents',
                        'students' => [],
                    ]],
                ],
                'exec' => fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionSaveClassContents', [
                    'classroom' => (string) $minorId,
                    'month' => $month1,
                    'year' => $year,
                    'discipline' => '',
                    'classContents' => [[
                        'day' => ClassDiaryDatasetBuilder::DAY_ONE,
                        'diary' => 'Sem chave contents',
                        'students' => [],
                    ]],
                ]),
            ],
            'write_classes_save_nonexistent_day' => [
                'entry' => 'ClassesController::actionSaveClassContents',
                'input' => [
                    'classroom' => $minorId,
                    'month' => $month1,
                    'year' => $year,
                    'discipline' => '',
                    'classContents' => [[
                        'day' => 28,
                        'diary' => 'Dia inexistente',
                        'contents' => [$cc['a_minor_mat_2']],
                        'students' => [],
                    ]],
                ],
                'exec' => fn (): CapturedAction => $this->runner->run(ClassesController::class, 'actionSaveClassContents', [
                    'classroom' => (string) $minorId,
                    'month' => $month1,
                    'year' => $year,
                    'discipline' => '',
                    'classContents' => [[
                        'day' => 28,
                        'diary' => 'Dia inexistente',
                        'contents' => [$cc['a_minor_mat_2']],
                        'students' => [],
                    ]],
                ]),
            ],
            'write_classes_save_teacher_b_preserves_teacher_a' => [
                'entry' => 'ClassesController::actionSaveClassContents',
                'input' => [
                    '_actor' => 'teacher_b',
                    'classroom' => $minorId,
                    'month' => $month1,
                    'year' => $year,
                    'discipline' => '',
                    'classContents' => [[
                        'day' => ClassDiaryDatasetBuilder::DAY_ONE,
                        'diary' => 'Diario geral salvo por B',
                        'contents' => [$cc['b_minor_mat_2']],
                        'students' => [],
                    ]],
                ],
                'exec' => function () use ($minorId, $month1, $year, $cc): CapturedAction {
                    $this->mountHarnessForUser($this->dataset['teacherBUserId'], 'qa_classdiary_teacher_b', 'Professor B Teste Diario', ['instructor']);

                    return $this->runner->run(ClassesController::class, 'actionSaveClassContents', [
                        'classroom' => (string) $minorId,
                        'month' => $month1,
                        'year' => $year,
                        'discipline' => '',
                        'classContents' => [[
                            'day' => ClassDiaryDatasetBuilder::DAY_ONE,
                            'diary' => 'Diario geral salvo por B',
                            'contents' => [$cc['b_minor_mat_2']],
                            'students' => [],
                        ]],
                    ]);
                },
            ],
            'write_classes_save_teacher_a_replaces_only_own' => [
                'entry' => 'ClassesController::actionSaveClassContents',
                'input' => [
                    '_actor' => 'teacher_a',
                    'classroom' => $minorId,
                    'month' => $month1,
                    'year' => $year,
                    'discipline' => '',
                    'classContents' => [[
                        'day' => ClassDiaryDatasetBuilder::DAY_ONE,
                        'diary' => 'Diario geral salvo por A',
                        'contents' => [$cc['a_minor_mat_3']],
                        'students' => [],
                    ]],
                ],
                'exec' => function () use ($minorId, $month1, $year, $cc): CapturedAction {
                    $this->harness?->setRoles(['instructor']);

                    return $this->runner->run(ClassesController::class, 'actionSaveClassContents', [
                        'classroom' => (string) $minorId,
                        'month' => $month1,
                        'year' => $year,
                        'discipline' => '',
                        'classContents' => [[
                            'day' => ClassDiaryDatasetBuilder::DAY_ONE,
                            'diary' => 'Diario geral salvo por A',
                            'contents' => [$cc['a_minor_mat_3']],
                            'students' => [],
                        ]],
                    ]);
                },
            ],
            'write_default_save_has_new_string_false_empty_plan' => [
                'entry' => 'DefaultController::actionSaveClassContents',
                'input' => [
                    'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'date' => $dateBr1,
                    'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                    'classroomFk' => $minorId,
                    'classContent' => [$cc['a_minor_mat_2']],
                    'hasNewClassContent' => 'false',
                    'coursePlanId' => '',
                    'content' => '',
                    'methodology' => '',
                ],
                'exec' => fn (): CapturedAction => $this->runner->run(DefaultController::class, 'actionSaveClassContents', [
                    'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'date' => $dateBr1,
                    'disciplineFk' => $discMat,
                    'classroomFk' => (string) $minorId,
                    'classContent' => [$cc['a_minor_mat_2']],
                    'hasNewClassContent' => 'false',
                    'coursePlanId' => '',
                    'content' => '',
                    'methodology' => '',
                ]),
            ],
            'write_default_save_has_new_string_false_valid_plan' => [
                'entry' => 'DefaultController::actionSaveClassContents',
                'input' => [
                    'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'date' => $dateBr1,
                    'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                    'classroomFk' => $minorId,
                    'classContent' => [$cc['a_minor_mat_2']],
                    'hasNewClassContent' => 'false',
                    'coursePlanId' => $plans['a_minor_mat'],
                    'content' => '',
                    'methodology' => '',
                ],
                'exec' => fn (): CapturedAction => $this->runner->run(DefaultController::class, 'actionSaveClassContents', [
                    'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'date' => $dateBr1,
                    'disciplineFk' => $discMat,
                    'classroomFk' => (string) $minorId,
                    'classContent' => [$cc['a_minor_mat_2']],
                    'hasNewClassContent' => 'false',
                    'coursePlanId' => (string) $plans['a_minor_mat'],
                    'content' => '',
                    'methodology' => '',
                ]),
            ],
            'write_default_save_has_new_string_true_valid' => [
                'entry' => 'DefaultController::actionSaveClassContents',
                'input' => [
                    'stageFk' => ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
                    'date' => $dateBr1,
                    'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                    'classroomFk' => $majorId,
                    'classContent' => [$cc['a_major_mat_1']],
                    'hasNewClassContent' => 'true',
                    'coursePlanId' => $plans['a_major_mat'],
                    'content' => 'Nova aula criada pelo diario',
                    'methodology' => 'Exposicao dialogada',
                    'abilities' => [$ab['ab_major_1'], $ab['ab_major_2']],
                ],
                'exec' => fn (): CapturedAction => $this->runner->run(DefaultController::class, 'actionSaveClassContents', [
                    'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
                    'date' => $dateBr1,
                    'disciplineFk' => $discMat,
                    'classroomFk' => (string) $majorId,
                    'classContent' => [$cc['a_major_mat_1']],
                    'hasNewClassContent' => 'true',
                    'coursePlanId' => (string) $plans['a_major_mat'],
                    'content' => 'Nova aula criada pelo diario',
                    'methodology' => 'Exposicao dialogada',
                    'abilities' => [$ab['ab_major_1'], $ab['ab_major_2']],
                ]),
            ],
            'write_default_save_has_new_absent_minor' => [
                'entry' => 'DefaultController::actionSaveClassContents',
                'input' => [
                    'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'date' => $dateBr1,
                    'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                    'classroomFk' => $minorId,
                    'classContent' => [$cc['a_minor_mat_2'], $cc['a_minor_mat_3']],
                ],
                'exec' => fn (): CapturedAction => $this->runner->run(DefaultController::class, 'actionSaveClassContents', [
                    'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'date' => $dateBr1,
                    'disciplineFk' => $discMat,
                    'classroomFk' => (string) $minorId,
                    'classContent' => [$cc['a_minor_mat_2'], $cc['a_minor_mat_3']],
                ]),
            ],
            'write_default_save_has_new_absent_major' => [
                'entry' => 'DefaultController::actionSaveClassContents',
                'input' => [
                    'stageFk' => ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
                    'date' => $dateBr1,
                    'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                    'classroomFk' => $majorId,
                    'classContent' => [$cc['a_major_mat_2']],
                ],
                'exec' => fn (): CapturedAction => $this->runner->run(DefaultController::class, 'actionSaveClassContents', [
                    'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
                    'date' => $dateBr1,
                    'disciplineFk' => $discMat,
                    'classroomFk' => (string) $majorId,
                    'classContent' => [$cc['a_major_mat_2']],
                ]),
            ],
            'write_default_save_null_class_content' => [
                'entry' => 'DefaultController::actionSaveClassContents',
                'input' => [
                    'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'date' => $dateBr1,
                    'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                    'classroomFk' => $minorId,
                    'classContent' => null,
                ],
                'exec' => fn (): CapturedAction => $this->runner->run(DefaultController::class, 'actionSaveClassContents', [
                    'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'date' => $dateBr1,
                    'disciplineFk' => $discMat,
                    'classroomFk' => (string) $minorId,
                ]),
            ],
            'write_default_save_invalid_date' => [
                'entry' => 'DefaultController::actionSaveClassContents',
                'input' => [
                    'stageFk' => ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'date' => '2020-03-10',
                    'disciplineFk' => ClassDiaryDatasetBuilder::DISCIPLINE_MATEMATICA,
                    'classroomFk' => $minorId,
                    'classContent' => [$cc['a_minor_mat_2']],
                ],
                'exec' => fn (): CapturedAction => $this->runner->run(DefaultController::class, 'actionSaveClassContents', [
                    'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                    'date' => '2020-03-10',
                    'disciplineFk' => $discMat,
                    'classroomFk' => (string) $minorId,
                    'classContent' => [$cc['a_minor_mat_2']],
                ]),
            ],
        ];
    }

    private function runRenderAccordion(int $coursePlanId, string $planName): CapturedAction
    {
        $module = Yii::app()->getModule('classdiary');
        if (!$module instanceof CWebModule) {
            throw new RuntimeException('Modulo classdiary nao registrado.');
        }

        $controller = new DefaultController('default', $module);
        $controller->setAction(new CInlineAction($controller, 'renderAccordion'));
        Yii::app()->setController($controller);

        $previousPost = $_POST;
        $_POST = ['id' => (string) $coursePlanId, 'plan_name' => $planName];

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
            $controller->actionRenderAccordion();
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

        return new CapturedAction($output, $outcome, $warnings, $exceptionClass);
    }

    /**
     * actionRenderAccordion imprime primeiro o JSON de GetCourseClasses e logo depois o HTML de _accordion.php.
     *
     * @return array{json_is_list: bool, json_payload: mixed, has_accordion_header: bool}
     */
    private function splitAccordionOutput(string $raw): array
    {
        $htmlPos = strpos($raw, '<div');
        $jsonPart = $htmlPos !== false ? substr($raw, 0, $htmlPos) : $raw;
        $htmlPart = $htmlPos !== false ? substr($raw, $htmlPos) : '';

        $decoded = json_decode($jsonPart, true);
        $data = is_array($decoded) && isset($decoded['data']) && is_array($decoded['data']) ? $decoded['data'] : null;

        return [
            'json_is_list' => $data !== null && array_is_list($data),
            'json_payload' => $decoded,
            'has_accordion_header' => str_contains($htmlPart, 'ui-accordion-header'),
        ];
    }

    /**
     * @param callable(): string $fn
     */
    private function captureCallable(callable $fn): CapturedAction
    {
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
        try {
            $output = $fn();
        } catch (Throwable $e) {
            $outcome = CapturedAction::OUTCOME_INTERNAL_ERROR;
            $exceptionClass = $e::class;
        } finally {
            restore_error_handler();
        }

        return new CapturedAction($output, $outcome, $warnings, $exceptionClass);
    }

    private function decodeOutput(string $output): mixed
    {
        if ($output === '') {
            return '';
        }

        $decoded = json_decode($output, true);

        return $decoded ?? $output;
    }

    private function lastLogId(): int
    {
        return (int) $this->db()->createCommand('SELECT COALESCE(MAX(id), 0) FROM log')->queryScalar();
    }

    /**
     * @return list<array{classroom: string, day: int, month: int, year: int, schedule: int, plan_name: string, order: int, content: ?string}>
     */
    private function snapshotClassContents(): array
    {
        $base = $this->dataset['base'];
        $scheduleIds = $this->allScheduleIds();
        [$in, $params] = $this->inClause($scheduleIds, 'cc');
        $classroomTokens = $this->classroomIdMap();

        $sql = sprintf(
            'SELECT s.classroom_fk, s.day, s.month, s.year, s.schedule, cp.name AS plan_name, cc.`order`, cc.content
             FROM class_contents cnt
             JOIN schedule s ON s.id = cnt.schedule_fk
             JOIN course_class cc ON cc.id = cnt.course_class_fk
             JOIN course_plan cp ON cp.id = cc.course_plan_fk
             WHERE cnt.schedule_fk IN (%s)
             ORDER BY s.classroom_fk ASC, s.year ASC, s.month ASC, s.day ASC, s.schedule ASC, cp.name ASC, cc.`order` ASC, cnt.id ASC',
            $in,
        );

        /** @var list<array{classroom_fk: string|int, day: string|int, month: string|int, year: string|int, schedule: string|int, plan_name: string, order: string|int, content: ?string}> $rows */
        $rows = $this->db()->createCommand($sql)->queryAll(true, $params);

        return array_map(
            static fn (array $r): array => [
                'classroom' => $classroomTokens[(int) $r['classroom_fk']] ?? sprintf('<classroom:%d>', (int) $r['classroom_fk']),
                'day' => (int) $r['day'],
                'month' => (int) $r['month'],
                'year' => (int) $r['year'],
                'schedule' => (int) $r['schedule'],
                'plan_name' => (string) $r['plan_name'],
                'order' => (int) $r['order'],
                'content' => $r['content'],
            ],
            $rows,
        );
    }

    /**
     * @return list<array{classroom: string, day: int, month: int, year: int, schedule: int, student_name: string, diary: string}>
     */
    private function snapshotClassDiaries(): array
    {
        $scheduleIds = $this->allScheduleIds();
        [$in, $params] = $this->inClause($scheduleIds, 'cd');
        $classroomTokens = $this->classroomIdMap();

        $sql = sprintf(
            'SELECT s.classroom_fk, s.day, s.month, s.year, s.schedule, st.name AS student_name, cd.diary
             FROM class_diaries cd
             JOIN schedule s ON s.id = cd.schedule_fk
             JOIN student_identification st ON st.id = cd.student_fk
             WHERE cd.schedule_fk IN (%s)
             ORDER BY s.classroom_fk ASC, s.year ASC, s.month ASC, s.day ASC, s.schedule ASC, st.name ASC, cd.id ASC',
            $in,
        );

        /** @var list<array{classroom_fk: string|int, day: string|int, month: string|int, year: string|int, schedule: string|int, student_name: string, diary: string}> $rows */
        $rows = $this->db()->createCommand($sql)->queryAll(true, $params);

        return array_map(
            static fn (array $r): array => [
                'classroom' => $classroomTokens[(int) $r['classroom_fk']] ?? sprintf('<classroom:%d>', (int) $r['classroom_fk']),
                'day' => (int) $r['day'],
                'month' => (int) $r['month'],
                'year' => (int) $r['year'],
                'schedule' => (int) $r['schedule'],
                'student_name' => (string) $r['student_name'],
                'diary' => (string) $r['diary'],
            ],
            $rows,
        );
    }

    /**
     * @return list<array{classroom: string, day: int, month: int, year: int, schedule: int, diary: ?string}>
     */
    private function snapshotScheduleDiaries(): array
    {
        $scheduleIds = $this->allScheduleIds();
        [$in, $params] = $this->inClause($scheduleIds, 'sd');
        $classroomTokens = $this->classroomIdMap();

        $sql = sprintf(
            'SELECT classroom_fk, day, month, year, schedule, diary
             FROM schedule
             WHERE id IN (%s) AND diary IS NOT NULL
             ORDER BY classroom_fk ASC, year ASC, month ASC, day ASC, schedule ASC',
            $in,
        );

        /** @var list<array{classroom_fk: string|int, day: string|int, month: string|int, year: string|int, schedule: string|int, diary: ?string}> $rows */
        $rows = $this->db()->createCommand($sql)->queryAll(true, $params);

        return array_map(
            static fn (array $r): array => [
                'classroom' => $classroomTokens[(int) $r['classroom_fk']] ?? sprintf('<classroom:%d>', (int) $r['classroom_fk']),
                'day' => (int) $r['day'],
                'month' => (int) $r['month'],
                'year' => (int) $r['year'],
                'schedule' => (int) $r['schedule'],
                'diary' => $r['diary'],
            ],
            $rows,
        );
    }

    /**
     * @return list<array{plan_name: string, order: int, content: ?string, methodology: ?string}>
     */
    private function snapshotCourseClasses(): array
    {
        $planIds = array_values($this->dataset['plans']);
        [$in, $params] = $this->inClause($planIds, 'cp');

        $sql = sprintf(
            'SELECT cp.name AS plan_name, cc.`order`, cc.content, cc.methodology
             FROM course_class cc
             JOIN course_plan cp ON cp.id = cc.course_plan_fk
             WHERE cc.course_plan_fk IN (%s)
             ORDER BY cp.name ASC, cc.`order` ASC, cc.id ASC',
            $in,
        );

        /** @var list<array{plan_name: string, order: string|int, content: ?string, methodology: ?string}> $rows */
        $rows = $this->db()->createCommand($sql)->queryAll(true, $params);

        return array_map(
            static fn (array $r): array => [
                'plan_name' => (string) $r['plan_name'],
                'order' => (int) $r['order'],
                'content' => $r['content'],
                'methodology' => $r['methodology'],
            ],
            $rows,
        );
    }

    /**
     * @return list<array{plan_name: string, order: int, ability_code: ?string}>
     */
    private function snapshotCourseClassAbilities(): array
    {
        $planIds = array_values($this->dataset['plans']);
        [$in, $params] = $this->inClause($planIds, 'ab');

        $sql = sprintf(
            'SELECT cp.name AS plan_name, cc.`order`, cca.code AS ability_code
             FROM course_class_has_class_ability link
             JOIN course_class cc ON cc.id = link.course_class_fk
             JOIN course_plan cp ON cp.id = cc.course_plan_fk
             JOIN course_class_abilities cca ON cca.id = link.course_class_ability_fk
             WHERE cc.course_plan_fk IN (%s)
             ORDER BY cp.name ASC, cc.`order` ASC, cca.code ASC',
            $in,
        );

        /** @var list<array{plan_name: string, order: string|int, ability_code: ?string}> $rows */
        $rows = $this->db()->createCommand($sql)->queryAll(true, $params);

        return array_map(
            static fn (array $r): array => [
                'plan_name' => (string) $r['plan_name'],
                'order' => (int) $r['order'],
                'ability_code' => $r['ability_code'],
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
            static fn (array $r): array => [
                'reference' => (string) $r['reference'],
                'crud' => (string) $r['crud'],
                'additional_info' => $r['additional_info'],
            ],
            $rows,
        );
    }

    /**
     * @return list<int>
     */
    private function allScheduleIds(): array
    {
        return array_values(array_merge(
            array_values($this->dataset['base']['schedules']),
            array_values($this->dataset['futureSchedules']),
        ));
    }

    /**
     * @param list<int> $ids
     * @return array{0: string, 1: array<string, int>}
     */
    private function inClause(array $ids, string $prefix): array
    {
        $placeholders = [];
        $params = [];
        foreach ($ids as $idx => $id) {
            $key = ':' . $prefix . $idx;
            $placeholders[] = $key;
            $params[$key] = $id;
        }

        return [implode(', ', $placeholders), $params];
    }

    /**
     * @return array<int, string>
     */
    private function classroomIdMap(): array
    {
        $base = $this->dataset['base'];

        return [
            $base['minorClassroomId'] => '<minorClassroom>',
            $base['majorClassroomId'] => '<majorClassroom>',
            $base['otherSchoolClassroomId'] => '<otherSchoolClassroom>',
        ];
    }

    private function normalizeTokens(mixed $value): mixed
    {
        $base = $this->dataset['base'];
        $idTokens = [
            'classroom' => [
                (string) $base['minorClassroomId'] => '<minorClassroom>',
                (string) $base['majorClassroomId'] => '<majorClassroom>',
                (string) $base['otherSchoolClassroomId'] => '<otherSchoolClassroom>',
            ],
            'student' => [],
            'plan' => [],
            'courseClass' => [],
            'ability' => [],
        ];

        foreach ($base['students'] as $k => $s) {
            $idTokens['student'][(string) $s['id']] = sprintf('<student:%s>', $k);
        }
        foreach ($this->dataset['plans'] as $k => $id) {
            $idTokens['plan'][(string) $id] = sprintf('<plan:%s>', $k);
        }
        foreach ($this->dataset['courseClasses'] as $k => $id) {
            $idTokens['courseClass'][(string) $id] = sprintf('<cc:%s>', $k);
        }
        foreach ($this->dataset['abilities'] as $k => $id) {
            $idTokens['ability'][(string) $id] = sprintf('<ability:%s>', $k);
        }

        return $this->walkNormalize($value, $idTokens);
    }

    /**
     * @param array<string, array<string, string>> $idTokens
     */
    private function walkNormalize(mixed $value, array $idTokens, ?string $parentKey = null): mixed
    {
        if (is_array($value)) {
            if (array_is_list($value)) {
                return array_map(
                    fn (mixed $item): mixed => $this->walkNormalize($item, $idTokens, $parentKey),
                    $value,
                );
            }

            $out = [];
            $isStudentRow = isset($value['name']) && (isset($value['diary']) || array_key_exists('diary', $value));
            $isCourseClassRow = isset($value['cpname']) || isset($value['order']);
            foreach ($value as $k => $v) {
                $effectiveKey = (string) $k;
                if ($effectiveKey === 'id') {
                    if ($isStudentRow) {
                        $effectiveKey = 'student_id';
                    } elseif ($isCourseClassRow) {
                        $effectiveKey = 'courseClassId';
                    }
                }
                $out[$k] = $this->walkNormalize($v, $idTokens, $effectiveKey);
            }

            return $out;
        }

        if ($parentKey !== null && $value !== null && $value !== '') {
            $s = (string) $value;
            if (($parentKey === 'classroom' || $parentKey === 'classroomFk') && isset($idTokens['classroom'][$s])) {
                return $idTokens['classroom'][$s];
            }
            if (($parentKey === 'cpid' || $parentKey === 'coursePlanId') && isset($idTokens['plan'][$s])) {
                return $idTokens['plan'][$s];
            }
            if (($parentKey === 'courseClassId' || $parentKey === 'contents' || $parentKey === 'classContents' || $parentKey === 'classContent') && isset($idTokens['courseClass'][$s])) {
                return $idTokens['courseClass'][$s];
            }
            if ($parentKey === 'student_id' && isset($idTokens['student'][$s])) {
                return $idTokens['student'][$s];
            }
            if ($parentKey === 'abilities' && isset($idTokens['ability'][$s])) {
                return $idTokens['ability'][$s];
            }
            if ($parentKey === 'id') {
                if (isset($idTokens['student'][$s])) {
                    return $idTokens['student'][$s];
                }
                if (isset($idTokens['courseClass'][$s])) {
                    return $idTokens['courseClass'][$s];
                }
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
