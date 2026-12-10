<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\ClassDiary\GoldenMaster;

use ClassesController;
use DefaultController;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;
use Tag\Tests\Support\ClassDiary\CapturedAction;
use Tag\Tests\Support\ClassDiary\ClassDiaryDatasetBuilder;
use Tag\Tests\Support\ClassDiary\ClassDiaryWebHarness;
use Tag\Tests\Support\ClassDiary\LegacyClassDiaryRunner;
use Tag\Tests\Support\IntegrationTestCase;

use function array_keys;
use function array_map;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function getenv;
use function is_dir;
use function json_encode;
use function ksort;
use function mkdir;
use function sprintf;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Golden master do lancamento de frequencia nas tres entradas legadas (R4-CLASSDIARY-06):
 * - ClassesController::actionSaveFrequency
 * - ClassesController::actionSaveFrequencies
 * - DefaultController::actionSaveFresquency
 *
 * Regravar snapshots exige `GM_UPDATE=1` e aprovacao humana registrada no card.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class FrequencySaveGoldenMasterTest extends IntegrationTestCase
{
    private const string BEHAVIOR_SNAPSHOT_PATH = 'tests/_data/classdiary-golden-master/frequency-save.json';
    private const string DIAGNOSTICS_SNAPSHOT_PATH = 'tests/_data/classdiary-golden-master/frequency-save-diagnostics.json';
    private const int NONEXISTENT_CLASSROOM_ID = 999999999;

    private ?ClassDiaryWebHarness $harness = null;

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

        $builder = new ClassDiaryDatasetBuilder($this->db());
        $this->dataset = $builder->build();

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

    public function testFrequencySaveBehaviorMatchesGoldenMasterSnapshot(): void
    {
        ['behavior' => $behavior] = $this->executeAllScenarios();
        $this->assertMatchesSnapshot(
            self::BEHAVIOR_SNAPSHOT_PATH,
            $behavior,
            'Divergencia no golden master de comportamento de frequencia! Nao regrave sem aprovacao humana.',
        );
    }

    public function testFrequencySaveDiagnosticsMatchGoldenMasterSnapshot(): void
    {
        ['diagnostics' => $diagnostics] = $this->executeAllScenarios();
        $this->assertMatchesSnapshot(
            self::DIAGNOSTICS_SNAPSHOT_PATH,
            $diagnostics,
            'Divergencia no golden master de diagnosticos de frequencia! Registre a decisao antes de atualizar.',
        );
    }

    /**
     * @return array{behavior: array<string, array<string, mixed>>, diagnostics: array<string, array<string, mixed>>}
     */
    private function executeAllScenarios(): array
    {
        $behavior = [];
        $diagnostics = [];

        foreach ($this->scenarioDefinitions() as $name => $definition) {
            $this->db()->createCommand('SAVEPOINT gm_scenario')->execute();
            try {
                if (isset($definition['setup']) && is_callable($definition['setup'])) {
                    ($definition['setup'])();
                }

                $logIdBefore = $this->lastLogId();

                /** @var list<array{controller: class-string, action: string, post: array<string, mixed>}> $calls */
                $calls = $definition['calls'];
                $captured = null;
                $allWarnings = [];
                foreach ($calls as $call) {
                    $captured = $this->runner->run($call['controller'], $call['action'], $call['post']);
                    foreach ($captured->warnings as $warning) {
                        $allWarnings[] = $warning;
                    }
                }

                if (!$captured instanceof CapturedAction) {
                    throw new RuntimeException(sprintf('Cenario "%s" sem chamadas configuradas.', $name));
                }

                $lastCall = $calls[count($calls) - 1];
                $behavior[$name] = [
                    'entry' => sprintf('%s::%s', $lastCall['controller'], $lastCall['action']),
                    'post' => $this->normalizePost($lastCall['post']),
                    'output' => $captured->output,
                    'outcome' => $captured->outcome,
                    'class_faults' => $this->snapshotClassFaults(),
                    'logs' => $this->snapshotLogsSince($logIdBefore),
                ];

                $diagnostics[$name] = [
                    'warnings' => $allWarnings,
                    'exception_class' => $captured->exceptionClass,
                ];
            } finally {
                $this->db()->createCommand('ROLLBACK TO SAVEPOINT gm_scenario')->execute();
                $this->db()->createCommand('RELEASE SAVEPOINT gm_scenario')->execute();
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
     *     setup?: callable(): void,
     *     calls: list<array{controller: class-string, action: string, post: array<string, mixed>}>
     * }>
     */
    private function scenarioDefinitions(): array
    {
        $minorId = $this->dataset['minorClassroomId'];
        $majorId = $this->dataset['majorClassroomId'];
        $otherId = $this->dataset['otherSchoolClassroomId'];
        $studentEligible = $this->dataset['students']['matriculado_antes']['id'];
        $day = (string) ClassDiaryDatasetBuilder::DAY_ONE;
        $month = (string) ClassDiaryDatasetBuilder::MONTH_ONE;
        $year = (string) ClassDiaryDatasetBuilder::SCHOOL_YEAR;
        $dateBr = sprintf('%02d/%02d/%04d', ClassDiaryDatasetBuilder::DAY_ONE, ClassDiaryDatasetBuilder::MONTH_ONE, ClassDiaryDatasetBuilder::SCHOOL_YEAR);

        return [
            // --- ClassesController::actionSaveFrequency ---
            'classes_save_frequency_minor_individual_fault_1' => [
                'calls' => [[
                    'controller' => ClassesController::class,
                    'action' => 'actionSaveFrequency',
                    'post' => [
                        'classroomId' => (string) $minorId,
                        'day' => $day,
                        'month' => $month,
                        'year' => $year,
                        'schedule' => '1',
                        'studentId' => (string) $studentEligible,
                        'fault' => '1',
                    ],
                ]],
            ],
            'classes_save_frequency_minor_individual_fault_0' => [
                'setup' => function () use ($studentEligible): void {
                    $this->insertFault($this->dataset['schedules']['minor_d1_s1'], $studentEligible);
                    $this->insertFault($this->dataset['schedules']['minor_d1_s2'], $studentEligible);
                },
                'calls' => [[
                    'controller' => ClassesController::class,
                    'action' => 'actionSaveFrequency',
                    'post' => [
                        'classroomId' => (string) $minorId,
                        'day' => $day,
                        'month' => $month,
                        'year' => $year,
                        'schedule' => '1',
                        'studentId' => (string) $studentEligible,
                        'fault' => '0',
                    ],
                ]],
            ],
            'classes_save_frequency_minor_all_empty_student_fault_1' => [
                'setup' => function () use ($studentEligible): void {
                    // Aluno ja tinha falta na aula 1: turma inteira nao deve duplicar
                    $this->insertFault($this->dataset['schedules']['minor_d1_s1'], $studentEligible);
                },
                'calls' => [[
                    'controller' => ClassesController::class,
                    'action' => 'actionSaveFrequency',
                    'post' => [
                        'classroomId' => (string) $minorId,
                        'day' => $day,
                        'month' => $month,
                        'year' => $year,
                        'schedule' => '1',
                        'studentId' => '',
                        'fault' => '1',
                    ],
                ]],
            ],
            'classes_save_frequency_minor_all_missing_student_fault_1' => [
                'calls' => [[
                    'controller' => ClassesController::class,
                    'action' => 'actionSaveFrequency',
                    'post' => [
                        'classroomId' => (string) $minorId,
                        'day' => $day,
                        'month' => $month,
                        'year' => $year,
                        'schedule' => '1',
                        'fault' => '1',
                    ],
                ]],
            ],
            'classes_save_frequency_minor_all_fault_0' => [
                'setup' => function (): void {
                    foreach ($this->dataset['students'] as $student) {
                        $this->insertFault($this->dataset['schedules']['minor_d1_s1'], $student['id']);
                        $this->insertFault($this->dataset['schedules']['minor_d1_s2'], $student['id']);
                    }
                },
                'calls' => [[
                    'controller' => ClassesController::class,
                    'action' => 'actionSaveFrequency',
                    'post' => [
                        'classroomId' => (string) $minorId,
                        'day' => $day,
                        'month' => $month,
                        'year' => $year,
                        'schedule' => '1',
                        'studentId' => '',
                        'fault' => '0',
                    ],
                ]],
            ],
            'classes_save_frequency_major_individual_schedule_2_fault_1' => [
                'calls' => [[
                    'controller' => ClassesController::class,
                    'action' => 'actionSaveFrequency',
                    'post' => [
                        'classroomId' => (string) $majorId,
                        'day' => $day,
                        'month' => $month,
                        'year' => $year,
                        'schedule' => '2',
                        'studentId' => (string) $studentEligible,
                        'fault' => '1',
                    ],
                ]],
            ],
            'classes_save_frequency_major_all_schedule_2_fault_1' => [
                'calls' => [[
                    'controller' => ClassesController::class,
                    'action' => 'actionSaveFrequency',
                    'post' => [
                        'classroomId' => (string) $majorId,
                        'day' => $day,
                        'month' => $month,
                        'year' => $year,
                        'schedule' => '2',
                        'studentId' => '',
                        'fault' => '1',
                    ],
                ]],
            ],
            'classes_save_frequency_duplicate_fault_twice' => [
                'calls' => [
                    [
                        'controller' => ClassesController::class,
                        'action' => 'actionSaveFrequency',
                        'post' => [
                            'classroomId' => (string) $majorId,
                            'day' => $day,
                            'month' => $month,
                            'year' => $year,
                            'schedule' => '1',
                            'studentId' => (string) $studentEligible,
                            'fault' => '1',
                        ],
                    ],
                    [
                        'controller' => ClassesController::class,
                        'action' => 'actionSaveFrequency',
                        'post' => [
                            'classroomId' => (string) $majorId,
                            'day' => $day,
                            'month' => $month,
                            'year' => $year,
                            'schedule' => '1',
                            'studentId' => (string) $studentEligible,
                            'fault' => '1',
                        ],
                    ],
                ],
            ],
            'classes_save_frequency_major_missing_schedule' => [
                'calls' => [[
                    'controller' => ClassesController::class,
                    'action' => 'actionSaveFrequency',
                    'post' => [
                        'classroomId' => (string) $majorId,
                        'day' => $day,
                        'month' => $month,
                        'year' => $year,
                        'schedule' => '99',
                        'studentId' => (string) $studentEligible,
                        'fault' => '1',
                    ],
                ]],
            ],
            'classes_save_frequency_other_school_403' => [
                'calls' => [[
                    'controller' => ClassesController::class,
                    'action' => 'actionSaveFrequency',
                    'post' => [
                        'classroomId' => (string) $otherId,
                        'day' => $day,
                        'month' => $month,
                        'year' => $year,
                        'schedule' => '1',
                        'studentId' => (string) $studentEligible,
                        'fault' => '1',
                    ],
                ]],
            ],
            'classes_save_frequency_nonexistent_classroom_404' => [
                'calls' => [[
                    'controller' => ClassesController::class,
                    'action' => 'actionSaveFrequency',
                    'post' => [
                        'classroomId' => (string) self::NONEXISTENT_CLASSROOM_ID,
                        'day' => $day,
                        'month' => $month,
                        'year' => $year,
                        'schedule' => '1',
                        'studentId' => (string) $studentEligible,
                        'fault' => '1',
                    ],
                ]],
            ],

            // --- ClassesController::actionSaveFrequencies ---
            'classes_save_frequencies_minor_individual_fault_1' => [
                'calls' => [[
                    'controller' => ClassesController::class,
                    'action' => 'actionSaveFrequencies',
                    'post' => [
                        'classroomId' => (string) $minorId,
                        'day' => $day,
                        'month' => $month,
                        'year' => $year,
                        'studentId' => (string) $studentEligible,
                        'fault' => '1',
                    ],
                ]],
            ],
            'classes_save_frequencies_minor_individual_fault_0' => [
                'setup' => function () use ($studentEligible): void {
                    $this->insertFault($this->dataset['schedules']['minor_d1_s1'], $studentEligible);
                    $this->insertFault($this->dataset['schedules']['minor_d1_s2'], $studentEligible);
                },
                'calls' => [[
                    'controller' => ClassesController::class,
                    'action' => 'actionSaveFrequencies',
                    'post' => [
                        'classroomId' => (string) $minorId,
                        'day' => $day,
                        'month' => $month,
                        'year' => $year,
                        'studentId' => (string) $studentEligible,
                        'fault' => '0',
                    ],
                ]],
            ],
            'classes_save_frequencies_minor_all_empty_student_fault_1' => [
                'setup' => function () use ($studentEligible): void {
                    $this->insertFault($this->dataset['schedules']['minor_d1_s1'], $studentEligible);
                },
                'calls' => [[
                    'controller' => ClassesController::class,
                    'action' => 'actionSaveFrequencies',
                    'post' => [
                        'classroomId' => (string) $minorId,
                        'day' => $day,
                        'month' => $month,
                        'year' => $year,
                        'studentId' => '',
                        'fault' => '1',
                    ],
                ]],
            ],
            'classes_save_frequencies_minor_all_missing_student_fault_1' => [
                'calls' => [[
                    'controller' => ClassesController::class,
                    'action' => 'actionSaveFrequencies',
                    'post' => [
                        'classroomId' => (string) $minorId,
                        'day' => $day,
                        'month' => $month,
                        'year' => $year,
                        'fault' => '1',
                    ],
                ]],
            ],
            'classes_save_frequencies_minor_all_fault_0' => [
                'setup' => function (): void {
                    foreach ($this->dataset['students'] as $student) {
                        $this->insertFault($this->dataset['schedules']['minor_d1_s1'], $student['id']);
                        $this->insertFault($this->dataset['schedules']['minor_d1_s2'], $student['id']);
                    }
                },
                'calls' => [[
                    'controller' => ClassesController::class,
                    'action' => 'actionSaveFrequencies',
                    'post' => [
                        'classroomId' => (string) $minorId,
                        'day' => $day,
                        'month' => $month,
                        'year' => $year,
                        'studentId' => '',
                        'fault' => '0',
                    ],
                ]],
            ],
            'classes_save_frequencies_major_all_day_fault_1' => [
                'calls' => [[
                    'controller' => ClassesController::class,
                    'action' => 'actionSaveFrequencies',
                    'post' => [
                        'classroomId' => (string) $majorId,
                        'day' => $day,
                        'month' => $month,
                        'year' => $year,
                        'studentId' => '',
                        'fault' => '1',
                    ],
                ]],
            ],
            'classes_save_frequencies_other_school_403' => [
                'calls' => [[
                    'controller' => ClassesController::class,
                    'action' => 'actionSaveFrequencies',
                    'post' => [
                        'classroomId' => (string) $otherId,
                        'day' => $day,
                        'month' => $month,
                        'year' => $year,
                        'studentId' => (string) $studentEligible,
                        'fault' => '1',
                    ],
                ]],
            ],
            'classes_save_frequencies_nonexistent_classroom_404' => [
                'calls' => [[
                    'controller' => ClassesController::class,
                    'action' => 'actionSaveFrequencies',
                    'post' => [
                        'classroomId' => (string) self::NONEXISTENT_CLASSROOM_ID,
                        'day' => $day,
                        'month' => $month,
                        'year' => $year,
                        'studentId' => (string) $studentEligible,
                        'fault' => '1',
                    ],
                ]],
            ],

            // --- DefaultController::actionSaveFresquency ---
            'default_save_fresquency_minor_individual_fault_1' => [
                'calls' => [[
                    'controller' => DefaultController::class,
                    'action' => 'actionSaveFresquency',
                    'post' => [
                        'classroom_id' => (string) $minorId,
                        'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                        'date' => $dateBr,
                        'schedule' => '1',
                        'studentId' => (string) $studentEligible,
                        'fault' => '1',
                    ],
                ]],
            ],
            'default_save_fresquency_minor_individual_fault_0' => [
                'setup' => function () use ($studentEligible): void {
                    $this->insertFault($this->dataset['schedules']['minor_d1_s1'], $studentEligible);
                    $this->insertFault($this->dataset['schedules']['minor_d1_s2'], $studentEligible);
                },
                'calls' => [[
                    'controller' => DefaultController::class,
                    'action' => 'actionSaveFresquency',
                    'post' => [
                        'classroom_id' => (string) $minorId,
                        'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                        'date' => $dateBr,
                        'schedule' => '1',
                        'studentId' => (string) $studentEligible,
                        'fault' => '0',
                    ],
                ]],
            ],
            'default_save_fresquency_minor_empty_student_fault_1' => [
                'calls' => [[
                    'controller' => DefaultController::class,
                    'action' => 'actionSaveFresquency',
                    'post' => [
                        'classroom_id' => (string) $minorId,
                        'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                        'date' => $dateBr,
                        'schedule' => '1',
                        'studentId' => '',
                        'fault' => '1',
                    ],
                ]],
            ],
            'default_save_fresquency_minor_missing_student_fault_1' => [
                'calls' => [[
                    'controller' => DefaultController::class,
                    'action' => 'actionSaveFresquency',
                    'post' => [
                        'classroom_id' => (string) $minorId,
                        'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                        'date' => $dateBr,
                        'schedule' => '1',
                        'fault' => '1',
                    ],
                ]],
            ],
            'default_save_fresquency_major_individual_schedule_2_fault_1' => [
                'calls' => [[
                    'controller' => DefaultController::class,
                    'action' => 'actionSaveFresquency',
                    'post' => [
                        'classroom_id' => (string) $majorId,
                        'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
                        'date' => $dateBr,
                        'schedule' => '2',
                        'studentId' => (string) $studentEligible,
                        'fault' => '1',
                    ],
                ]],
            ],
            'default_save_fresquency_duplicate_fault_twice' => [
                'calls' => [
                    [
                        'controller' => DefaultController::class,
                        'action' => 'actionSaveFresquency',
                        'post' => [
                            'classroom_id' => (string) $majorId,
                            'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
                            'date' => $dateBr,
                            'schedule' => '1',
                            'studentId' => (string) $studentEligible,
                            'fault' => '1',
                        ],
                    ],
                    [
                        'controller' => DefaultController::class,
                        'action' => 'actionSaveFresquency',
                        'post' => [
                            'classroom_id' => (string) $majorId,
                            'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
                            'date' => $dateBr,
                            'schedule' => '1',
                            'studentId' => (string) $studentEligible,
                            'fault' => '1',
                        ],
                    ],
                ],
            ],
            'default_save_fresquency_major_missing_schedule' => [
                'calls' => [[
                    'controller' => DefaultController::class,
                    'action' => 'actionSaveFresquency',
                    'post' => [
                        'classroom_id' => (string) $majorId,
                        'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MAJOR_6_ANO,
                        'date' => $dateBr,
                        'schedule' => '99',
                        'studentId' => (string) $studentEligible,
                        'fault' => '1',
                    ],
                ]],
            ],
            'default_save_fresquency_other_school_403' => [
                'calls' => [[
                    'controller' => DefaultController::class,
                    'action' => 'actionSaveFresquency',
                    'post' => [
                        'classroom_id' => (string) $otherId,
                        'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                        'date' => $dateBr,
                        'schedule' => '1',
                        'studentId' => (string) $studentEligible,
                        'fault' => '1',
                    ],
                ]],
            ],
            'default_save_fresquency_nonexistent_classroom_404' => [
                'calls' => [[
                    'controller' => DefaultController::class,
                    'action' => 'actionSaveFresquency',
                    'post' => [
                        'classroom_id' => (string) self::NONEXISTENT_CLASSROOM_ID,
                        'stageFk' => (string) ClassDiaryDatasetBuilder::STAGE_MINOR_1_ANO,
                        'date' => $dateBr,
                        'schedule' => '1',
                        'studentId' => (string) $studentEligible,
                        'fault' => '1',
                    ],
                ]],
            ],
        ];
    }

    private function insertFault(int $scheduleId, int $studentId, ?string $justification = null): void
    {
        $this->db()->createCommand()->insert('class_faults', [
            'schedule_fk' => $scheduleId,
            'student_fk' => $studentId,
            'justification' => $justification,
        ]);
    }

    private function lastLogId(): int
    {
        return (int) $this->db()->createCommand('SELECT COALESCE(MAX(id), 0) FROM log')->queryScalar();
    }

    /**
     * @return list<array{classroom: string, day: int, month: int, year: int, schedule: int, student_name: string, justification: ?string}>
     */
    private function snapshotClassFaults(): array
    {
        $scheduleIds = array_values($this->dataset['schedules']);
        $placeholders = [];
        $params = [];
        foreach ($scheduleIds as $idx => $id) {
            $key = ':s' . $idx;
            $placeholders[] = $key;
            $params[$key] = $id;
        }

        $classroomTokens = [
            $this->dataset['minorClassroomId'] => '<minorClassroom>',
            $this->dataset['majorClassroomId'] => '<majorClassroom>',
            $this->dataset['otherSchoolClassroomId'] => '<otherSchoolClassroom>',
        ];

        $sql = sprintf(
            'SELECT s.classroom_fk, s.day, s.month, s.year, s.schedule, st.name AS student_name, cf.justification
             FROM class_faults cf
             JOIN schedule s ON s.id = cf.schedule_fk
             JOIN student_identification st ON st.id = cf.student_fk
             WHERE cf.schedule_fk IN (%s)
             ORDER BY s.classroom_fk ASC, s.year ASC, s.month ASC, s.day ASC, s.schedule ASC, st.name ASC, cf.id ASC',
            implode(', ', $placeholders),
        );

        /** @var list<array{classroom_fk: string|int, day: string|int, month: string|int, year: string|int, schedule: string|int, student_name: string, justification: ?string}> $rows */
        $rows = $this->db()->createCommand($sql)->queryAll(true, $params);

        return array_map(
            static fn (array $row): array => [
                'classroom' => $classroomTokens[(int) $row['classroom_fk']] ?? sprintf('<classroom:%d>', (int) $row['classroom_fk']),
                'day' => (int) $row['day'],
                'month' => (int) $row['month'],
                'year' => (int) $row['year'],
                'schedule' => (int) $row['schedule'],
                'student_name' => (string) $row['student_name'],
                'justification' => $row['justification'],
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
     * Substitui IDs auto-increment gerados pelo banco por tokens simbolicos estaveis.
     *
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function normalizePost(array $post): array
    {
        $classroomTokens = [
            (string) $this->dataset['minorClassroomId'] => '<minorClassroom>',
            (string) $this->dataset['majorClassroomId'] => '<majorClassroom>',
            (string) $this->dataset['otherSchoolClassroomId'] => '<otherSchoolClassroom>',
            (string) self::NONEXISTENT_CLASSROOM_ID => '<nonexistentClassroom>',
        ];
        $studentTokens = [];
        foreach ($this->dataset['students'] as $key => $student) {
            $studentTokens[(string) $student['id']] = sprintf('<student:%s>', $key);
        }

        $normalized = [];
        foreach (array_keys($post) as $key) {
            $value = $post[$key];
            if (($key === 'classroomId' || $key === 'classroom_id') && isset($classroomTokens[(string) $value])) {
                $normalized[$key] = $classroomTokens[(string) $value];
            } elseif ($key === 'studentId' && isset($studentTokens[(string) $value])) {
                $normalized[$key] = $studentTokens[(string) $value];
            } else {
                $normalized[$key] = $value;
            }
        }
        ksort($normalized);

        return $normalized;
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
