<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Grades\GoldenMaster;

use CalculateFinalMediaUsecase;
use CalculateGradeResultsUsecase;
use CDbCriteria;
use ChageStudentStatusByGradeUsecase;
use CHtml;
use CHttpException;
use Classroom;
use GetGradeUnitiesByDisciplineUsecase;
use GetStudentGradesResultUsecase;
use GradeResults;
use GradeRules;
use RuntimeException;
use StudentEnrollment;
use TagUtils;
use Throwable;
use TLog;
use Yii;

use function array_push;
use function count;
use function get_class;
use function is_numeric;
use function ksort;
use function restore_error_handler;
use function round;
use function set_error_handler;
use function sprintf;

use const E_DEPRECATED;
use const E_USER_DEPRECATED;
use const E_WARNING;

/**
 * Copia literal e comentada da orquestracao dos tres fluxos do
 * `app/modules/grades/controllers/DefaultController.php`:
 *   - `actionCalculateFinalMedia` (L764-825) + `saveGradeResults` (L827-845)
 *   - `actionClassClosure` (L684-746)
 *   - `actionSaveGradesRelease` (L307-415)
 *
 * Nenhuma logica de negocio nova: apenas executa os usecases legados atuais e
 * serializa os campos deterministicos de `grade_results`, o `status` da matricula
 * e eventuais excecoes (`{"exception": "...", "message": "..."}`).
 */
final class LegacyGradesRunner
{
    /**
     * @param array<int, string> $conceptAcronymsById
     */
    public function __construct(
        private readonly string $schoolInepId,
        private readonly int $schoolYear,
        private readonly array $conceptAcronymsById
    ) {
    }

    /**
     * @param list<array<string, mixed>> $scenarios
     * @return array<string, array<string, mixed>>
     */
    public function runAll(array $scenarios): array
    {
        $output = [];
        foreach ($scenarios as $scenario) {
            /** @var string $key */
            $key = $scenario['key'];
            $output[$key] = $this->runScenario($scenario);
        }

        ksort($output);

        return $output;
    }

    /**
     * @param array<string, mixed> $scenario
     * @return array<string, mixed>
     */
    private function runScenario(array $scenario): array
    {
        /** @var string $flow */
        $flow = $scenario['flow'];

        return match ($flow) {
            'calculate_final_media' => $this->runCalculateFinalMediaFlow($scenario),
            'calculate_concept_only' => $this->runCalculateConceptOnlyFlow($scenario),
            'explicit_frequencies' => $this->runExplicitFrequenciesFlow($scenario),
            'statuses_and_incomplete' => $this->runStatusesAndIncompleteFlow($scenario),
            'class_closure' => $this->runClassClosureFlow($scenario),
            'save_grades_release' => $this->runSaveGradesReleaseFlow($scenario),
            default => throw new RuntimeException(sprintf('Fluxo desconhecido no golden master: %s', $flow)),
        };
    }

    /**
     * Copia literal de DefaultController::saveGradeResults (L827-845) seguida de
     * DefaultController::actionCalculateFinalMedia (L764-825).
     *
     * Nota de transacao: nao chama beginTransaction()/commit() aninhados porque o
     * IntegrationTestCase ja mantem a transacao de isolamento do teste.
     *
     * @param array<string, mixed> $scenario
     * @return array<string, mixed>
     */
    private function runCalculateFinalMediaFlow(array $scenario): array
    {
        /** @var int $classroomId */
        $classroomId = $scenario['classroomId'];
        /** @var int $stageId */
        $stageId = $scenario['stageId'];
        /** @var array<string, int> $disciplines */
        $disciplines = $scenario['disciplines'];
        /** @var array<string, int> $students */
        $students = $scenario['students'];

        $exceptionRecord = null;

        try {
            $this->runWithLegacyErrorSuppression(function () use ($classroomId, $stageId, $disciplines): void {
                foreach ($disciplines as $disciplineId) {
                    // Origem: DefaultController::saveGradeResults (L827-845)
                    TLog::info('Executando: SaveGradeResults.', [
                        'Classroom' => $classroomId,
                        'Discipline' => $disciplineId,
                        'Stage' => $stageId,
                    ]);
                    $usecase = new CalculateGradeResultsUsecase(
                        $classroomId,
                        $disciplineId,
                        $stageId
                    );
                    $usecase->exec();

                    // Origem: DefaultController::actionCalculateFinalMedia (L773-819)
                    $stage = $stageId;
                    $isClassroomStage = 1;
                    $classroom = Classroom::model()->with('activeStudentEnrollments.studentFk')->findByPk($classroomId);

                    if ($stage === '') {
                        $stage = $classroom->edcenso_stage_vs_modality_fk;
                    }

                    $criteria = new CDbCriteria();
                    $criteria->alias = 'gr';
                    $criteria->join = 'INNER JOIN grade_rules_vs_edcenso_stage_vs_modality grvesvm ON grvesvm.grade_rules_fk = gr.id ';
                    $criteria->join .= 'INNER JOIN classroom_vs_grade_rules cvgr ON cvgr.grade_rules_fk = gr.id';
                    $criteria->condition = 'cvgr.classroom_fk = :classroomId and grvesvm.edcenso_stage_vs_modality_fk = :stageId';
                    $criteria->params = [':classroomId' => $classroom->id, ':stageId' => $stage];
                    $gradeRules = GradeRules::model()->find($criteria);

                    TLog::info('Começado processo de calcular média final.', ['Classroom' => $classroom->id, 'GradeRules' => $gradeRules->id]);
                    $totalEnrollments = $classroom->activeStudentEnrollments;
                    $studentEnrollments = [];
                    if (TagUtils::isMultiStage($classroom->edcenso_stage_vs_modality_fk) && $isClassroomStage == 0) {
                        foreach ($totalEnrollments as $enrollment) {
                            if ($enrollment->edcenso_stage_vs_modality_fk == $stage) {
                                array_push($studentEnrollments, $enrollment);
                            }
                        }
                    } else {
                        $studentEnrollments = $classroom->activeStudentEnrollments;
                    }

                    foreach ($studentEnrollments as $enrollment) {
                        $gradeUnities = new GetGradeUnitiesByDisciplineUsecase($classroom->id, $stage);
                        $gradesStudent = $gradeUnities->exec();
                        $countUnities = $gradeUnities->execCount();

                        TLog::info('Unidades por disciplina', ['GradeUnities' => CHtml::listData($gradesStudent, 'id', 'id')]);

                        $gradeResult = (new GetStudentGradesResultUsecase((int) $enrollment->id, $disciplineId))->exec();

                        $isMinorEducation = TagUtils::isStageMinorEducation($classroom->edcensoStageVsModalityFk->edcenso_associated_stage_id);
                        if (!$isMinorEducation) {
                            $frequency = $enrollment->studentEnrolmentFrequencyPerDiscipline($disciplineId);
                        } else {
                            $frequency = $enrollment->totalStudentEnrolmentFrequency();
                        }

                        (new CalculateFinalMediaUsecase($gradeResult, $gradeRules, $countUnities, $gradesStudent))->exec();
                        if ($gradeRules->rule_type === 'N') {
                            (new ChageStudentStatusByGradeUsecase($gradeResult, $gradeRules, $countUnities, $stage, $frequency))->exec();
                        }
                    }
                }
            });
        } catch (Throwable $e) {
            $exceptionRecord = [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
            ];
        }

        $result = [
            'flow' => 'actionCalculateFinalMedia',
            'students' => $this->captureStudentsState($students, $disciplines),
        ];

        if ($exceptionRecord !== null) {
            $result['exception'] = $exceptionRecord;
        }

        return $result;
    }

    /**
     * Regra por conceito (rule_type = 'C'): executa DefaultController::saveGradeResults (L827-845),
     * que roteia em CalculateGradeResultsUsecase (L46-54) para CalculateConceptGradeUsecase.
     *
     * @param array<string, mixed> $scenario
     * @return array<string, mixed>
     */
    private function runCalculateConceptOnlyFlow(array $scenario): array
    {
        /** @var int $classroomId */
        $classroomId = $scenario['classroomId'];
        /** @var int $stageId */
        $stageId = $scenario['stageId'];
        /** @var array<string, int> $disciplines */
        $disciplines = $scenario['disciplines'];
        /** @var array<string, int> $students */
        $students = $scenario['students'];

        $this->runWithLegacyErrorSuppression(function () use ($classroomId, $stageId, $disciplines): void {
            foreach ($disciplines as $disciplineId) {
                // Origem: DefaultController::saveGradeResults (L827-845)
                (new CalculateGradeResultsUsecase($classroomId, $disciplineId, $stageId))->exec();
            }
        });

        return [
            'flow' => 'saveGradeResults(rule_type=C)',
            'students' => $this->captureStudentsState($students, $disciplines),
        ];
    }

    /**
     * Casos-limite de tipo de $frequency (null, int 0, float 0.0, string '0', int 100)
     * executados diretamente em ChageStudentStatusByGradeUsecase (L22-124) apos o calculo
     * de unidades e media final.
     *
     * @param array<string, mixed> $scenario
     * @return array<string, mixed>
     */
    private function runExplicitFrequenciesFlow(array $scenario): array
    {
        /** @var int $classroomId */
        $classroomId = $scenario['classroomId'];
        /** @var int $stageId */
        $stageId = $scenario['stageId'];
        /** @var int $ruleId */
        $ruleId = $scenario['ruleId'];
        /** @var int $numUnities */
        $numUnities = $scenario['numUnities'];
        /** @var array<string, int> $disciplines */
        $disciplines = $scenario['disciplines'];
        /** @var array<string, int> $students */
        $students = $scenario['students'];
        /** @var array<string, int|float|string|null> $frequencies */
        $frequencies = $scenario['frequencies'];

        $disciplineId = $disciplines['matematica'];

        $this->runWithLegacyErrorSuppression(function () use (
            $classroomId,
            $stageId,
            $ruleId,
            $numUnities,
            $disciplineId,
            $students,
            $frequencies
        ): void {
            (new CalculateGradeResultsUsecase($classroomId, $disciplineId, $stageId))->exec();
            $gradeRule = GradeRules::model()->findByPk($ruleId);
            $gradeUnities = new GetGradeUnitiesByDisciplineUsecase($classroomId, $stageId);
            $gradesStudent = $gradeUnities->exec();

            foreach ($students as $studentKey => $enrollmentId) {
                $gradeResult = (new GetStudentGradesResultUsecase($enrollmentId, $disciplineId))->exec();
                (new CalculateFinalMediaUsecase($gradeResult, $gradeRule, $numUnities, $gradesStudent))->exec();
                (new ChageStudentStatusByGradeUsecase(
                    $gradeResult,
                    $gradeRule,
                    $numUnities,
                    $stageId,
                    $frequencies[$studentKey]
                ))->exec();
            }
        });

        return [
            'flow' => 'ChageStudentStatusByGradeUsecase(explicit_frequencies)',
            'students' => $this->captureStudentsState($students, $disciplines),
        ];
    }

    /**
     * Casos-limite: transferido (fluxo normal) + inativo/cancelado e unidades incompletas
     * (chamada direta a ChageStudentStatusByGradeUsecase L37-47).
     *
     * @param array<string, mixed> $scenario
     * @return array<string, mixed>
     */
    private function runStatusesAndIncompleteFlow(array $scenario): array
    {
        /** @var int $classroomId */
        $classroomId = $scenario['classroomId'];
        /** @var int $stageId */
        $stageId = $scenario['stageId'];
        /** @var int $ruleId */
        $ruleId = $scenario['ruleId'];
        /** @var int $numUnities */
        $numUnities = $scenario['numUnities'];
        /** @var array<string, int> $disciplines */
        $disciplines = $scenario['disciplines'];
        /** @var array{key: string, enrollmentId: int} $transferred */
        $transferred = $scenario['transferredStudent'];
        /** @var array<string, int> $directStudents */
        $directStudents = $scenario['directStatusStudents'];

        $disciplineId = $disciplines['matematica'];

        $this->runWithLegacyErrorSuppression(function () use (
            $classroomId,
            $stageId,
            $ruleId,
            $numUnities,
            $disciplineId,
            $transferred,
            $directStudents
        ): void {
            $gradeRule = GradeRules::model()->findByPk($ruleId);
            $gradeUnities = new GetGradeUnitiesByDisciplineUsecase($classroomId, $stageId);
            $gradesStudent = $gradeUnities->exec();

            // Aluno transferido passa pelo calculo normal (entra em activeStudentEnrollments)
            (new CalculateGradeResultsUsecase($classroomId, $disciplineId, $stageId))->exec();
            $transferredResult = (new GetStudentGradesResultUsecase($transferred['enrollmentId'], $disciplineId))->exec();
            (new CalculateFinalMediaUsecase($transferredResult, $gradeRule, $numUnities, $gradesStudent))->exec();
            (new ChageStudentStatusByGradeUsecase($transferredResult, $gradeRule, $numUnities, $stageId, 100.0))->exec();

            // Inativo/cancelado e unidades incompletas exercitam ChageStudentStatusByGradeUsecase L37-47
            foreach ($directStudents as $enrollmentId) {
                $gradeResult = (new GetStudentGradesResultUsecase($enrollmentId, $disciplineId))->exec();
                (new ChageStudentStatusByGradeUsecase($gradeResult, $gradeRule, $numUnities, $stageId, 100.0))->exec();
            }
        });

        $allStudents = $directStudents;
        $allStudents[$transferred['key']] = $transferred['enrollmentId'];

        return [
            'flow' => 'ChageStudentStatusByGradeUsecase(statuses_and_incomplete)',
            'students' => $this->captureStudentsState($allStudents, $disciplines),
        ];
    }

    /**
     * Copia literal de DefaultController::actionClassClosure (L684-746).
     *
     * @param array<string, mixed> $scenario
     * @return array<string, mixed>
     */
    private function runClassClosureFlow(array $scenario): array
    {
        /** @var int $classroomId */
        $classroomId = $scenario['classroomId'];
        /** @var array<string, int> $disciplines */
        $disciplines = $scenario['disciplines'];
        /** @var array<string, int> $students */
        $students = $scenario['students'];

        $this->runWithLegacyErrorSuppression(function () use ($classroomId): void {
            // Origem: DefaultController::actionClassClosure (L686-743)
            $year = $this->schoolYear;
            $schoolfk = $this->schoolInepId;
            $classrooms = Classroom::model()->findAllByAttributes([
                'school_inep_fk' => $schoolfk,
                'id' => $classroomId,
            ]);

            foreach ($classrooms as $classroom) {
                if (TagUtils::isMultiStage($classroom->edcenso_stage_vs_modality_fk) === false) {
                    $matrixDisciplines = Yii::app()->db->createCommand(
                        'select curricular_matrix.discipline_fk
                        from curricular_matrix
                            join edcenso_discipline ed on ed.id = curricular_matrix.discipline_fk
                        where stage_fk = :stage_fk and school_year = :year and ed.id < 100 order by ed.name '
                    )->bindParam(':stage_fk', $classroom->edcenso_stage_vs_modality_fk)
                        ->bindParam(':year', $year)
                        ->queryAll();

                    foreach ($matrixDisciplines as $discipline) {
                        $disciplineId = (int) $discipline['discipline_fk'];
                        // Origem: self::saveGradeResults (L706)
                        (new CalculateGradeResultsUsecase(
                            $classroom->id,
                            $disciplineId,
                            $classroom->edcenso_stage_vs_modality_fk
                        ))->exec();

                        $stage = $classroom->edcenso_stage_vs_modality_fk;

                        $criteria = new CDbCriteria();
                        $criteria->alias = 'gr';
                        $criteria->join = 'INNER JOIN grade_rules_vs_edcenso_stage_vs_modality grvesvm ON grvesvm.grade_rules_fk = gr.id ';
                        $criteria->join .= 'INNER JOIN classroom_vs_grade_rules cvgr ON cvgr.grade_rules_fk = gr.id';
                        $criteria->condition = 'cvgr.classroom_fk = :classroomId and grvesvm.edcenso_stage_vs_modality_fk = :stageId';
                        $criteria->params = [':classroomId' => $classroom->id, ':stageId' => $stage];
                        $gradeRules = GradeRules::model()->find($criteria);

                        $studentEnrollments = $classroom->activeStudentEnrollments;
                        foreach ($studentEnrollments as $enrollment) {
                            $gradeUnities = new GetGradeUnitiesByDisciplineUsecase($classroom->id, $stage);
                            $gradesStudent = $gradeUnities->exec();
                            $countUnities = $gradeUnities->execCount();

                            $gradeResult = (new GetStudentGradesResultUsecase((int) $enrollment->id, $disciplineId))->exec();

                            $isMinorEducation = TagUtils::isStageMinorEducation($classroom->edcensoStageVsModalityFk->edcenso_associated_stage_id);
                            if (!$isMinorEducation) {
                                $frequency = $enrollment->studentEnrolmentFrequencyPerDiscipline($disciplineId);
                            } else {
                                $frequency = $enrollment->totalStudentEnrolmentFrequency();
                            }

                            (new CalculateFinalMediaUsecase($gradeResult, $gradeRules, $countUnities, $gradesStudent))->exec();
                            if ($gradeRules->rule_type === 'N') {
                                (new ChageStudentStatusByGradeUsecase($gradeResult, $gradeRules, $countUnities, $stage, $frequency))->exec();
                            }
                        }
                    }

                    $classroom->is_closed = 1;
                    $classroom->save();
                }
            }
        });

        $reloadedClassroom = Classroom::model()->findByPk($classroomId);

        return [
            'classroom_is_closed' => $reloadedClassroom !== null ? (int) $reloadedClassroom->is_closed : null,
            'flow' => 'actionClassClosure',
            'students' => $this->captureStudentsState($students, $disciplines),
        ];
    }

    /**
     * Copia literal de DefaultController::actionSaveGradesRelease (L307-415),
     * preservando integralmente:
     *   - busca da regra por `grade_rules.edcenso_stage_vs_modality_fk` (L322-324);
     *   - bug de chamar `ChageStudentStatusByGradeUsecase` com `$frequency` na 4a posicao (`$stage`) (L386-391).
     *
     * Nota: omite `Log::saveAction()` (depende de sessao HTTP) e `echo CJSON::encode(...)`.
     *
     * @param array<string, mixed> $scenario
     * @return array<string, mixed>
     */
    private function runSaveGradesReleaseFlow(array $scenario): array
    {
        /** @var array{classroom: int, discipline: int, rule: string, students: list<array<string, mixed>>} $payload */
        $payload = $scenario['payload'];
        /** @var array<string, int> $disciplines */
        $disciplines = $scenario['disciplines'];
        /** @var array<string, int> $studentsMap */
        $studentsMap = $scenario['students'];

        $this->runWithLegacyErrorSuppression(function () use ($payload): void {
            // Origem: DefaultController::actionSaveGradesRelease (L309-407)
            $discipline = $payload['discipline'];
            $classroomId = $payload['classroom'];
            $students = $payload['students'];
            $rule = $payload['rule'];

            TLog::info('Executando: SaveGradesRelease', [
                'Discipline' => $discipline,
                'Classroom' => $classroomId,
                'Rule' => $rule,
            ]);

            $classroom = Classroom::model()->findByPk($classroomId);

            // L322-324: usa coluna direta grade_rules.edcenso_stage_vs_modality_fk
            $gradeRules = GradeRules::model()->findByAttributes([
                'edcenso_stage_vs_modality_fk' => $classroom->edcenso_stage_vs_modality_fk,
            ]);

            foreach ($students as $std) {
                $gradeResult = (new GetStudentGradesResultUsecase((int) $std['enrollmentId'], $discipline))->exec();
                $gradeResult->enrollment_fk = $std['enrollmentId'];
                $gradeResult->discipline_fk = $discipline;
                $gradeResult->rec_final = $std['recFinal'];
                $gradeResult->final_concept = $std['finalConcept'];

                $hasAllValues = true;
                $totalFaults = 0;
                $givenClasses = 0;

                foreach ($std['grades'] as $key => $value) {
                    $index = $key + 1;
                    if ($rule == 'C') {
                        $gradeResult->{'grade_concept_' . $index} = $std['grades'][$key]['value'];
                        $hasAllValues = $hasAllValues && (isset($gradeResult['grade_concept_' . $index]) && $gradeResult['grade_concept_' . $index] != '');
                    } else {
                        $gradeResult->{'grade_' . $index} = $std['grades'][$key]['value'];
                        $hasAllValues = $hasAllValues && (isset($gradeResult['grade_' . $index]) && $gradeResult['grade_' . $index] != '');
                    }
                    $gradeResult->{'grade_faults_' . $index} = $std['grades'][$key]['faults'];
                    $totalFaults += (int) $std['grades'][$key]['faults'];
                    $gradeResult->{'given_classes_' . $index} = $std['grades'][$key]['givenClasses'];
                    $givenClasses += (int) $std['grades'][$key]['givenClasses'];
                }

                if (!$gradeResult->validate()) {
                    throw new CHttpException(
                        400,
                        'Não foi possível validar as notas adicionadas'
                    );
                }

                if ($gradeResult->save()) {
                    TLog::info('Executando SaveGradesRelease: GradeResult salvo com sucesso.', [
                        'GradeResult' => $gradeResult->id,
                    ]);
                }

                if ($givenClasses != 0) {
                    $frequency = round((($givenClasses - $totalFaults) / $givenClasses ?: 1) * 100);
                } else {
                    $frequency = null;
                }

                if ($hasAllValues) {
                    TLog::info('Executando: CalculateFinalMediaUsecase', [
                        'GradesResult' => $gradeResult->id,
                        'GradeRules' => $gradeRules->id,
                        'CountUnities' => count($std['grades']),
                    ]);
                    $usecaseFinalMedia = new CalculateFinalMediaUsecase(
                        $gradeResult,
                        $gradeRules,
                        count($std['grades'])
                    );
                    $usecaseFinalMedia->exec();

                    if ($gradeResult->enrollmentFk->isActive()) {
                        // L386-391: passa $frequency na 4a posicao ($stage), deixando 5a ($frequency) null
                        $usecase = new ChageStudentStatusByGradeUsecase(
                            $gradeResult,
                            $gradeRules,
                            count($std['grades']),
                            $frequency
                        );
                        $usecase->exec();
                    }
                } else {
                    $gradeResult->situation = 'MATRICULADO';
                    $gradeResult->final_media = null;
                }

                if ($hasAllValues && (isset($std['finalConcept']) && $std['finalConcept'] != '')) {
                    $gradeResult->situation = 'APROVADO';
                }

                if ($gradeResult->save()) {
                    TLog::info('Executado: saveGradesReportCard.', [
                        'GradeResult' => $gradeResult->id,
                    ]);
                }
            }
        });

        return [
            'flow' => 'actionSaveGradesRelease',
            'students' => $this->captureStudentsState($studentsMap, $disciplines),
        ];
    }

    /**
     * Captura estado deterministico (sem IDs, datas ou timestamps) ordenado por aluno e disciplina.
     *
     * @param array<string, int> $students
     * @param array<string, int> $disciplines
     * @return array<string, array<string, mixed>>
     */
    private function captureStudentsState(array $students, array $disciplines): array
    {
        ksort($students);
        ksort($disciplines);

        $captured = [];
        foreach ($students as $studentKey => $enrollmentId) {
            /** @var StudentEnrollment|null $enrollment */
            $enrollment = StudentEnrollment::model()->findByPk($enrollmentId);
            $disciplineSnapshots = [];

            foreach ($disciplines as $disciplineKey => $disciplineId) {
                /** @var GradeResults|null $gr */
                $gr = GradeResults::model()->find(
                    'enrollment_fk = :enrollment_fk AND discipline_fk = :discipline_fk',
                    [
                        ':enrollment_fk' => $enrollmentId,
                        ':discipline_fk' => $disciplineId,
                    ]
                );

                $disciplineSnapshots[$disciplineKey] = $gr !== null
                    ? $this->normalizeGradeResult($gr)
                    : null;
            }

            $captured[$studentKey] = [
                'disciplines' => $disciplineSnapshots,
                'enrollment_status' => $enrollment !== null && $enrollment->status !== null
                    ? (int) $enrollment->status
                    : null,
                'enrollment_status_label' => $enrollment !== null ? $enrollment->getCurrentStatus() : null,
            ];
        }

        return $captured;
    }

    /**
     * Serializa apenas os campos de negocio relevantes de `grade_results`
     * (sem `id`, `enrollment_fk`, `discipline_fk`, `created_at` ou `updated_at`),
     * omitindo colunas nulas de preenchimento para manter o snapshot enxuto e legivel.
     *
     * @return array<string, mixed>
     */
    private function normalizeGradeResult(GradeResults $gr): array
    {
        $floatFields = [
            'grade_1', 'grade_2', 'grade_3', 'grade_4', 'grade_5', 'grade_6', 'grade_7', 'grade_8',
            'rec_partial_1', 'rec_partial_2', 'rec_partial_3', 'rec_partial_4',
            'rec_partial_5', 'rec_partial_6', 'rec_partial_7', 'rec_partial_8',
            'sem_avarage_1', 'sem_avarage_2',
            'sem_rec_partial_1', 'sem_rec_partial_2', 'sem_rec_partial_3', 'sem_rec_partial_4',
            'rec_final', 'final_media',
        ];

        $stringFields = [
            'grade_concept_1', 'grade_concept_2', 'grade_concept_3', 'grade_concept_4',
            'grade_concept_5', 'grade_concept_6', 'grade_concept_7', 'grade_concept_8',
        ];

        $intFields = [
            'grade_faults_1', 'grade_faults_2', 'grade_faults_3', 'grade_faults_4',
            'given_classes_1', 'given_classes_2', 'given_classes_3', 'given_classes_4',
        ];

        $out = [
            'final_media' => $this->toFloatOrNull($gr->final_media),
            'rec_final' => $this->toFloatOrNull($gr->rec_final),
            'situation' => $gr->situation !== '' ? $gr->situation : null,
        ];

        foreach ($floatFields as $field) {
            if ($field === 'final_media' || $field === 'rec_final') {
                continue;
            }
            $val = $this->toFloatOrNull($gr->getAttribute($field));
            if ($val !== null) {
                $out[$field] = $val;
            }
        }

        foreach ($stringFields as $field) {
            $val = $gr->getAttribute($field);
            if ($val !== null && $val !== '') {
                $out[$field] = (string) $val;
            }
        }

        foreach ($intFields as $field) {
            $val = $gr->getAttribute($field);
            if ($val !== null && $val !== '') {
                $out[$field] = (int) $val;
            }
        }

        if ($gr->final_concept !== null && $gr->final_concept !== '') {
            $conceptId = (int) $gr->final_concept;
            $out['final_concept'] = $this->conceptAcronymsById[$conceptId] ?? sprintf('UNKNOWN_%d', $conceptId);
        }

        ksort($out);

        return $out;
    }

    private function toFloatOrNull(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? round((float) $value, 4) : null;
    }

    /**
     * Executa os usecases legados isolando warnings/deprecations pre-existentes do codigo legado
     * (ex.: propriedade dinamica `$this->$stage` em ChageStudentStatusByGradeUsecase:28,
     * propriedade indefinida `$this->gradeResult->status` em ChangeEnrollmentStatusUsecase:39 e
     * acesso em `null` quando falta unidade RF em CalculateFinalMediaUsecase:75,125) sem impedir
     * que `Throwable` (como `DivisionByZeroError`) chegue ao `catch`.
     */
    private function runWithLegacyErrorSuppression(callable $callback): void
    {
        set_error_handler(
            static function (int $severity): bool {
                return ($severity & (E_DEPRECATED | E_USER_DEPRECATED | E_WARNING)) !== 0;
            }
        );

        try {
            $callback();
        } finally {
            restore_error_handler();
        }
    }
}
