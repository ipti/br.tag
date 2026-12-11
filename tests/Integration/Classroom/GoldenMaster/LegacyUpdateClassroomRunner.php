<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\GoldenMaster;

use CDbCriteria;
use CHttpException;
use Classroom;
use ClassroomVsGradeRules;
use CurricularMatrix;
use EdcensoStageVsModality;
use InstructorTeachingData;
use Log;
use RuntimeException;
use TagUtils;
use TeachingMatrixes;
use Throwable;
use Yii;

use function array_key_exists;
use function array_push;
use function ctype_digit;
use function get_class;
use function implode;
use function is_array;
use function is_scalar;
use function json_decode;
use function ksort;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;

use const E_DEPRECATED;
use const E_USER_DEPRECATED;

/**
 * Copia literal e comentada da orquestracao de gravacao de `actionUpdate` em
 * `app/modules/classroom/controllers/DefaultController.php` (L555-673 no estado atual, ja com o SEC-2: o
 * `school_inep_fk` do POST e descartado e o JSON de `disciplines`/`teachingData` e validado com 400 ANTES de apagar os
 * vinculos de professor), mais os auxiliares que ela chama: `loadModel`/`loadClassroomOfSession` (L786-850),
 * `defineAssistanceType` (L61-76), `setDisciplines` (L241-273), `verifyDiscipline` (L275-281),
 * `saveClassroomVsGradeRules` (L706-728) e `getAllModalitys` (L730-741).
 *
 * Fica de fora so o que nao grava: `getSchoolStagesModels()` (L572, lista para o render) e tudo depois do fim do bloco
 * de gravacao (`getAllModalitys` para `$gradeRulesStages`, `GradeRules::findAll` e o `render`, L677-703). O `redirect`
 * vira o registro `redirect => 'index'` (em producao ele encerra a requisicao).
 *
 * Nenhuma logica de negocio nova: executa o fluxo atual e serializa o que ele gravou e devolveu, trocando ids do
 * banco por rotulos e omitindo timestamps (`created_at`, `updated_at` e `log.date`).
 */
final class LegacyUpdateClassroomRunner
{
    /** @var list<string> colunas discipline_* de `classroom`, na ordem de `setDisciplines`. */
    private const array DISCIPLINE_COLUMNS = [
        'discipline_chemistry',
        'discipline_physics',
        'discipline_mathematics',
        'discipline_biology',
        'discipline_science',
        'discipline_language_portuguese_literature',
        'discipline_foreign_language_english',
        'discipline_foreign_language_spanish',
        'discipline_foreign_language_other',
        'discipline_arts',
        'discipline_physical_education',
        'discipline_history',
        'discipline_geography',
        'discipline_philosophy',
        'discipline_informatics',
        'discipline_professional_disciplines',
        'discipline_special_education_and_inclusive_practices',
        'discipline_sociocultural_diversity',
        'discipline_libras',
        'discipline_pedagogical',
        'discipline_religious',
        'discipline_native_language',
        'discipline_social_study',
        'discipline_sociology',
        'discipline_foreign_language_franch',
        'discipline_others',
    ];

    /**
     * @param array<string, array<int, string>> $labels rotulos por tipo (instructor, gradeRule, calendar, user, student, enrollment)
     */
    public function __construct(
        private readonly string $schoolInepId,
        private readonly array $labels
    ) {
    }

    /**
     * @param list<array<string, mixed>> $scenarios cada um com `key`, `rule`, `classroomId` e `post`
     * @return array<string, array<string, mixed>>
     */
    public function runAll(array $scenarios): array
    {
        $output = [];
        foreach ($scenarios as $index => $scenario) {
            /** @var string $key */
            $key = $scenario['key'];
            $output[$key] = $this->runScenario($scenario, sprintf('turma-%d', $index + 1));
        }

        ksort($output);

        return $output;
    }

    /**
     * @param array<string, mixed> $scenario
     * @return array<string, mixed>
     */
    private function runScenario(array $scenario, string $classroomLabel): array
    {
        /** @var array<string, mixed> $post */
        $post = $scenario['post'];
        /** @var int $classroomId */
        $classroomId = $scenario['classroomId'];

        $before = [
            'teaching_data' => $this->teachingDataRows($classroomId, $classroomLabel),
            'classroom_vs_grade_rules' => $this->gradeRuleRows($classroomId, $classroomLabel),
        ];

        $previousPost = $_POST;
        $_POST = $post;
        $user = Yii::app()->user;
        $user->recordedFlashes = [];

        $modelClassroom = null;
        $modelEnrollments = [];
        $redirect = null;
        $exception = null;
        $warnings = [];

        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            if (($severity & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0) {
                return true;
            }
            $warnings[] = $message;

            return true;
        });

        try {
            $this->update($classroomId, $modelClassroom, $modelEnrollments, $redirect);
        } catch (Throwable $e) {
            $exception = ['class' => get_class($e), 'message' => $e->getMessage()];
            if ($e instanceof CHttpException) {
                $exception['status'] = $e->statusCode;
            }
        } finally {
            restore_error_handler();
            $_POST = $previousPost;
        }

        $classroomErrors = [];
        if ($modelClassroom instanceof Classroom) {
            $classroomErrors = $modelClassroom->getErrors();
            ksort($classroomErrors);
        }

        $classroomRow = $this->classroomRow($classroomId);

        return [
            'rule' => $scenario['rule'],
            'result' => [
                'exception' => $exception,
                'flash' => $user->recordedFlashes,
                'redirect' => $redirect,
                'rendered_without_redirect' => $redirect === null,
                'warnings' => $warnings,
            ],
            'model_enrollments' => $this->serializeEnrollments($modelEnrollments),
            'before' => $before,
            'classroom' => $classroomRow === null ? null : $this->maskClassroom($classroomRow, $classroomLabel),
            'classroom_errors' => $classroomErrors,
            'instructor_teaching_data' => $this->teachingDataRows($classroomId, $classroomLabel),
            'teaching_matrixes' => $this->teachingMatrixRows($classroomId),
            'classroom_vs_grade_rules' => $this->gradeRuleRows($classroomId, $classroomLabel),
            'log' => $this->logRows($classroomId, $classroomLabel),
        ];
    }

    /**
     * Copia literal de DefaultController::actionUpdate (L555-673), sem `getSchoolStagesModels` (L572), sem o que vem
     * depois do bloco de gravacao (L677-703, so monta o render) e com `redirect` registrado em `$redirect`.
     *
     * @param array<int, array<string, mixed>> $modelEnrollments
     */
    private function update(int $id, ?Classroom &$classroomOut, array &$modelEnrollments, ?string &$redirect): void
    {
        $modelClassroom = $this->loadModel($id, 'Classroom');
        $classroomOut = $modelClassroom;
        $modelTeachingData = $this->loadModel($id, 'InstructorTeachingData');
        $studentsEnrollments = $modelClassroom->studentEnrollments;
        $modelEnrollments = [];
        foreach ($studentsEnrollments as $studentEnrollment) {
            $array = [];
            $array['enrollmentId'] = $studentEnrollment->id;
            $array['studentId'] = $studentEnrollment->studentFk->id;
            $array['studentName'] = $studentEnrollment->studentFk->name;
            $array['dailyOrder'] = $studentEnrollment->daily_order;
            $array['status'] = $studentEnrollment->getCurrentStatus();

            array_push($modelEnrollments, $array);
        }

        if (isset($_POST['Classroom']) && isset($_POST['teachingData']) && isset($_POST['disciplines'])) {
            $disciplines = json_decode($_POST['disciplines'], true);
            $teachingData = json_decode($_POST['teachingData']);
            if (!is_array($disciplines) || !is_array($teachingData)) {
                throw new CHttpException(400, 'Dados da turma inválidos.');
            }

            foreach ($modelTeachingData as $key => $td) {
                $td->delete();
            }

            if (isset($_POST['Classroom']['complementary_activity_type_1'])) {
                $compActs = $_POST['Classroom']['complementary_activity_type_1'];
            }
            $_POST['Classroom']['complementary_activity_type_1'] = isset($compActs[0]) ? $compActs[0] : null;
            $_POST['Classroom']['complementary_activity_type_2'] = isset($compActs[1]) ? $compActs[1] : null;
            $_POST['Classroom']['complementary_activity_type_3'] = isset($compActs[2]) ? $compActs[2] : null;
            $_POST['Classroom']['complementary_activity_type_4'] = isset($compActs[3]) ? $compActs[3] : null;
            $_POST['Classroom']['complementary_activity_type_5'] = isset($compActs[4]) ? $compActs[4] : null;
            $_POST['Classroom']['complementary_activity_type_6'] = isset($compActs[5]) ? $compActs[5] : null;

            $beforeChangeClassroom = new Classroom();
            $beforeChangeClassroom->attributes = $modelClassroom->attributes;
            // A escola gravada da turma não muda pelo POST (SEC-2): o campo é descartado e o valor gravado fica.
            unset($_POST['Classroom']['school_inep_fk']);
            $modelClassroom->attributes = $_POST['Classroom'];
            $modelClassroom->calendar_fk = $_POST['calendar_fk'];
            $modelClassroom->assistance_type = $this->defineAssistanceType($modelClassroom);

            $this->setDisciplines($modelClassroom, $disciplines);
            $hasWeekDaySelected = $modelClassroom->week_days_sunday ||
                $modelClassroom->week_days_monday ||
                $modelClassroom->week_days_tuesday ||
                $modelClassroom->week_days_wednesday ||
                $modelClassroom->week_days_thursday ||
                $modelClassroom->week_days_friday ||
                $modelClassroom->week_days_saturday;

            if (!$hasWeekDaySelected) {
                $modelClassroom->addError('week_days_sunday', Yii::t('default', 'Week Days') . ' ' . Yii::t('default', 'cannot be blank'));
            }

            $oldCalendarFk = $beforeChangeClassroom->calendar_fk;
            $oldGradeRule = ClassroomVsGradeRules::model()->findByAttributes(['classroom_fk' => $modelClassroom->id]);
            $oldGradeRuleFk = $oldGradeRule ? $oldGradeRule->grade_rules_fk : null;

            if ($hasWeekDaySelected && $modelClassroom->validate() && $modelClassroom->save()) {
                $saved = true;
                $this->saveClassroomVsGradeRules($modelClassroom);

                if ($oldCalendarFk != $modelClassroom->calendar_fk) {
                    Log::model()->saveAction('classroom_calendar', $modelClassroom->id, 'U', $modelClassroom->name);
                }
                if ($oldGradeRuleFk != $_POST['grade_rules']) {
                    Log::model()->saveAction('classroom_grade_rules', $modelClassroom->id, 'U', $modelClassroom->name);
                }

                $teachingDataValidated = true;

                foreach ($teachingData as $key => $td) {
                    $modelTeachingData[$key] = new InstructorTeachingData();
                    $modelTeachingData[$key]->classroom_id_fk = $modelClassroom->id;
                    $modelTeachingData[$key]->school_inep_id_fk = $modelClassroom->school_inep_fk;
                    $modelTeachingData[$key]->instructor_fk = $td->Instructor;
                    $modelTeachingData[$key]->instructor_inep_id = $td->Inep;
                    $modelTeachingData[$key]->role = $td->Role;
                    $modelTeachingData[$key]->contract_type = $td->ContractType;
                    $modelTeachingData[$key]->regent = $td->RegentTeacher;
                    $modelTeachingData[$key]->disciplines = $td->Disciplines;
                    $teachingDataValidated = $teachingDataValidated && $modelTeachingData[$key]->validate();
                }

                if ($teachingDataValidated) {
                    foreach ($modelTeachingData as $key => $td) {
                        if ($saved) {
                            $saved = $modelTeachingData[$key]->save();
                            foreach ($td->disciplines as $discipline) {
                                $curricularMatrix = CurricularMatrix::model()->find(
                                    'stage_fk = :stage_fk and discipline_fk = :discipline_fk and school_year = :year',
                                    [
                                        'stage_fk' => $modelClassroom->edcenso_stage_vs_modality_fk,
                                        'discipline_fk' => $discipline,
                                        'year' => Yii::app()->user->year
                                    ]
                                );
                                $teachingMatrixes = new TeachingMatrixes();
                                $teachingMatrixes->curricular_matrix_fk = $curricularMatrix->id;
                                $teachingMatrixes->teaching_data_fk = $modelTeachingData[$key]->id;
                                $teachingMatrixes->save();
                            }
                        }
                    }
                    if ($saved) {
                        $result = ['flash' => 'success', 'message' => 'Turma atualizada com sucesso!'];

                        Log::model()->saveAction('classroom', $modelClassroom->id, 'U', $modelClassroom->name);
                        Yii::app()->user->setFlash($result['flash'], $result['message']);
                        $redirect = 'index'; // $this->redirect(['index']);
                    }
                }
            }
        }
    }

    /** Copia literal de DefaultController::loadModel (L786-832), so os ramos Classroom e InstructorTeachingData. */
    private function loadModel($id, $model)
    {
        if (!is_scalar($id) || !ctype_digit((string) $id)) {
            throw new CHttpException(400, 'Requisição inválida.');
        }

        $return = null;

        switch ($model) {
            case 'Classroom':
                $return = $this->loadClassroomOfSession($id);
                $complementaryActivitiesArray = [];
                if ($return->complementary_activity_type_1 != null) {
                    array_push($complementaryActivitiesArray, $return->complementary_activity_type_1);
                }
                if ($return->complementary_activity_type_2 != null) {
                    array_push($complementaryActivitiesArray, $return->complementary_activity_type_2);
                }
                if ($return->complementary_activity_type_3 != null) {
                    array_push($complementaryActivitiesArray, $return->complementary_activity_type_3);
                }
                if ($return->complementary_activity_type_4 != null) {
                    array_push($complementaryActivitiesArray, $return->complementary_activity_type_4);
                }
                if ($return->complementary_activity_type_5 != null) {
                    array_push($complementaryActivitiesArray, $return->complementary_activity_type_5);
                }
                if ($return->complementary_activity_type_6 != null) {
                    array_push($complementaryActivitiesArray, $return->complementary_activity_type_6);
                }
                $return->complementary_activity_type_1 = $complementaryActivitiesArray;
                break;
            case 'InstructorTeachingData':
                $this->loadClassroomOfSession($id);
                $return = InstructorTeachingData::model()->findAllByAttributes(['classroom_id_fk' => (int) $id]);
                break;
        }

        if ($return === null) {
            throw new CHttpException(404, 'The requested page does not exist.');
        }
        return $return;
    }

    /** Copia literal de DefaultController::loadClassroomOfSession (L838-850). */
    private function loadClassroomOfSession($id)
    {
        if (!is_scalar($id) || !ctype_digit((string) $id)) {
            throw new CHttpException(400, 'Requisição inválida.');
        }

        $classroom = Classroom::model()->findByPk((int) $id);
        if ($classroom === null || (string) $classroom->school_inep_fk !== (string) Yii::app()->user->school) {
            throw new CHttpException(404, 'The requested page does not exist.');
        }

        return $classroom;
    }

    /** Copia literal de DefaultController::defineAssistanceType (L61-76). */
    private function defineAssistanceType($classroom)
    {
        $isAee = $classroom['aee'];
        $isComplementaryAct = $classroom['complementary_activity'];
        $isSchooling = $classroom['schooling'];

        if (isset($isAee) && $isAee) {
            return 5;
        }
        if (isset($isComplementaryAct) && $isComplementaryAct) {
            return 4;
        }
        if (isset($isSchooling) && $isSchooling) {
            return 0;
        }
    }

    /** Copia literal de DefaultController::setDisciplines (L241-273). */
    private function setDisciplines($modelClassroom, $discipline)
    {
        $type = $modelClassroom->assistance_type;
        $stage = $modelClassroom->edcenso_stage_vs_modality_fk;
        $putNull = ($type == 4 || $type == 5) || ($stage == 1 || $stage == 2 || $stage == 3 || $stage == 65);

        $modelClassroom->discipline_chemistry = $this->verifyDiscipline($putNull, $discipline[1]);
        $modelClassroom->discipline_physics = $this->verifyDiscipline($putNull, $discipline[2]);
        $modelClassroom->discipline_mathematics = $this->verifyDiscipline($putNull, $discipline[3]);
        $modelClassroom->discipline_biology = $this->verifyDiscipline($putNull, $discipline[4]);
        $modelClassroom->discipline_science = $this->verifyDiscipline($putNull, $discipline[5]);
        $modelClassroom->discipline_language_portuguese_literature = $this->verifyDiscipline($putNull, $discipline[6]);
        $modelClassroom->discipline_foreign_language_english = $this->verifyDiscipline($putNull, $discipline[7]);
        $modelClassroom->discipline_foreign_language_spanish = $this->verifyDiscipline($putNull, $discipline[8]);
        $modelClassroom->discipline_foreign_language_other = $this->verifyDiscipline($putNull, $discipline[9]);
        $modelClassroom->discipline_arts = $this->verifyDiscipline($putNull, $discipline[10]);
        $modelClassroom->discipline_physical_education = $this->verifyDiscipline($putNull, $discipline[11]);
        $modelClassroom->discipline_history = $this->verifyDiscipline($putNull, $discipline[12]);
        $modelClassroom->discipline_geography = $this->verifyDiscipline($putNull, $discipline[13]);
        $modelClassroom->discipline_philosophy = $this->verifyDiscipline($putNull, $discipline[14]);
        $modelClassroom->discipline_informatics = $this->verifyDiscipline($putNull, $discipline[16]);
        $modelClassroom->discipline_professional_disciplines = $this->verifyDiscipline($putNull, $discipline[17]);
        $modelClassroom->discipline_special_education_and_inclusive_practices = $this->verifyDiscipline($putNull, $discipline[20]);
        $modelClassroom->discipline_sociocultural_diversity = $this->verifyDiscipline($putNull, $discipline[21]);
        $modelClassroom->discipline_libras = $this->verifyDiscipline($putNull, $discipline[23]);
        $modelClassroom->discipline_pedagogical = $this->verifyDiscipline($putNull, $discipline[25]);
        $modelClassroom->discipline_religious = $this->verifyDiscipline($putNull, $discipline[26]);
        $modelClassroom->discipline_native_language = $this->verifyDiscipline($putNull, $discipline[27]);
        $modelClassroom->discipline_social_study = $this->verifyDiscipline($putNull, $discipline[28]);
        $modelClassroom->discipline_sociology = $this->verifyDiscipline($putNull, $discipline[29]);
        $modelClassroom->discipline_foreign_language_franch = $this->verifyDiscipline($putNull, $discipline[30]);
        $modelClassroom->discipline_others = $this->verifyDiscipline($putNull, $discipline[99]);
    }

    /** Copia literal de DefaultController::verifyDiscipline (L275-281). */
    private function verifyDiscipline($putNull, $discipline)
    {
        if ($putNull) {
            return null;
        }
        return $discipline ?? 0;
    }

    /** Copia literal de DefaultController::saveClassroomVsGradeRules (L706-728). */
    private function saveClassroomVsGradeRules($classroom)
    {
        $classroomVsGradeRules = ClassroomVsGradeRules::model()->findAllByAttributes(['classroom_fk' => $classroom->id]);
        foreach ($classroomVsGradeRules as $classroomVsGradeRule) {
            $classroomVsGradeRule->delete();
        }

        $gradeRule = $_POST['grade_rules'];
        $classroomVsGradeRule = new ClassroomVsGradeRules();
        $classroomVsGradeRule->setAttribute('classroom_fk', $classroom->id);
        $classroomVsGradeRule->grade_rules_fk = $gradeRule;
        $classroomVsGradeRule->save();
        if (TagUtils::isMultiStage($classroom->edcenso_stage_vs_modality_fk)) {
            $stages = $this->getAllModalitys($classroom->id);
            foreach ($stages as $stage) {
                $gradeRule = $_POST['grade_rules_' . $stage->id];
                $classroomVsGradeRule = new ClassroomVsGradeRules();
                $classroomVsGradeRule->setAttribute('classroom_fk', $classroom->id);
                $classroomVsGradeRule->grade_rules_fk = $gradeRule;
                $classroomVsGradeRule->save();
            }
        }
    }

    /** Copia literal de DefaultController::getAllModalitys (L730-741). */
    private function getAllModalitys($classroomId)
    {
        $criteria = new CDbCriteria();
        $criteria->alias = 'stages';
        $criteria->select = 'stages.*';
        $criteria->join = 'INNER JOIN student_enrollment se ON se.edcenso_stage_vs_modality_fk = stages.id';
        $criteria->join .= ' INNER JOIN classroom c ON c.id = se.classroom_fk';
        $criteria->condition = 'c.id = :classroomId';
        $criteria->group = 'stages.name';
        $criteria->params = [':classroomId' => $classroomId];
        return EdcensoStageVsModality::model()->findAll($criteria);
    }

    // ------------------------------------------------------------------
    // Serializacao do que foi gravado (ids trocados por rotulos, sem timestamps)
    // ------------------------------------------------------------------

    /**
     * @param array<int, array<string, mixed>> $modelEnrollments
     * @return list<array<string, mixed>>
     */
    private function serializeEnrollments(array $modelEnrollments): array
    {
        $out = [];
        foreach ($modelEnrollments as $item) {
            $out[] = [
                'enrollment' => $this->label('enrollment', $item['enrollmentId']),
                'student' => $this->label('student', $item['studentId']),
                'daily_order' => $item['dailyOrder'] === null ? null : (int) $item['dailyOrder'],
                'status' => $item['status'],
            ];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function classroomRow(int $classroomId): ?array
    {
        /** @var array<string, mixed>|false $row */
        $row = Yii::app()->db->createCommand('SELECT * FROM classroom WHERE id = :id')
            ->queryRow(true, [':id' => $classroomId]);

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function maskClassroom(array $row, string $classroomLabel): array
    {
        $out = [
            'label' => $classroomLabel,
            'name' => $row['name'],
            'turn' => $row['turn'],
            'school_inep_fk' => $row['school_inep_fk'],
            'school_year' => $row['school_year'] === null ? null : (int) $row['school_year'],
            'edcenso_stage_vs_modality_fk' => $row['edcenso_stage_vs_modality_fk'],
            'calendar_fk' => $this->label('calendar', $row['calendar_fk']),
            'assistance_type' => $row['assistance_type'] === null ? null : (int) $row['assistance_type'],
            'schooling' => $this->nullableInt($row['schooling']),
            'aee' => $this->nullableInt($row['aee']),
            'complementary_activity' => $this->nullableInt($row['complementary_activity']),
            'initial_time' => $row['initial_hour'] . ':' . $row['initial_minute'],
            'final_time' => $row['final_hour'] . ':' . $row['final_minute'],
            'modality' => $this->nullableInt($row['modality']),
            'pedagogical_mediation_type' => $this->nullableInt($row['pedagogical_mediation_type']),
            'week_days' => implode('', [
                (int) $row['week_days_sunday'],
                (int) $row['week_days_monday'],
                (int) $row['week_days_tuesday'],
                (int) $row['week_days_wednesday'],
                (int) $row['week_days_thursday'],
                (int) $row['week_days_friday'],
                (int) $row['week_days_saturday'],
            ]),
        ];

        for ($i = 1; $i <= 6; $i++) {
            $out['complementary_activity_type_' . $i] = $this->nullableInt($row['complementary_activity_type_' . $i]);
        }
        foreach (self::DISCIPLINE_COLUMNS as $column) {
            $out[$column] = $this->nullableInt($row[$column]);
        }

        ksort($out);

        return $out;
    }

    /**
     * @return list<int>
     */
    private function teachingDataIds(int $classroomId): array
    {
        /** @var list<int|string> $ids */
        $ids = Yii::app()->db->createCommand('SELECT id FROM instructor_teaching_data WHERE classroom_id_fk = :c ORDER BY id')
            ->queryColumn([':c' => $classroomId]);

        $out = [];
        foreach ($ids as $id) {
            $out[] = (int) $id;
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function teachingDataRows(int $classroomId, string $classroomLabel): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = Yii::app()->db->createCommand('SELECT id, school_inep_id_fk, instructor_fk, instructor_inep_id, role, contract_type, regent FROM instructor_teaching_data WHERE classroom_id_fk = :c ORDER BY id')
            ->queryAll(true, [':c' => $classroomId]);

        $out = [];
        foreach ($rows as $index => $row) {
            $out[] = [
                'label' => sprintf('vinculo-%d', $index + 1),
                'classroom' => $classroomLabel,
                'school_inep_id_fk' => $row['school_inep_id_fk'],
                'instructor' => $this->label('instructor', $row['instructor_fk']),
                'instructor_inep_id' => $row['instructor_inep_id'],
                'role' => $this->nullableInt($row['role']),
                'contract_type' => $this->nullableInt($row['contract_type']),
                'regent' => $this->nullableInt($row['regent']),
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function teachingMatrixRows(int $classroomId): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = Yii::app()->db->createCommand(
            'SELECT tm.id, itd.id AS teaching_id, cm.stage_fk, cm.discipline_fk, cm.school_year '
            . 'FROM teaching_matrixes tm '
            . 'JOIN instructor_teaching_data itd ON itd.id = tm.teaching_data_fk '
            . 'JOIN curricular_matrix cm ON cm.id = tm.curricular_matrix_fk '
            . 'WHERE itd.classroom_id_fk = :c ORDER BY tm.id'
        )->queryAll(true, [':c' => $classroomId]);

        $teachingLabels = [];
        foreach ($this->teachingDataIds($classroomId) as $index => $teachingId) {
            $teachingLabels[$teachingId] = sprintf('vinculo-%d', $index + 1);
        }

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'teaching_data' => $teachingLabels[(int) $row['teaching_id']],
                'curricular_matrix' => sprintf('matriz-etapa%d-disciplina%d-%d', (int) $row['stage_fk'], (int) $row['discipline_fk'], (int) $row['school_year']),
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function gradeRuleRows(int $classroomId, string $classroomLabel): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = Yii::app()->db->createCommand('SELECT grade_rules_fk FROM classroom_vs_grade_rules WHERE classroom_fk = :c ORDER BY id')
            ->queryAll(true, [':c' => $classroomId]);

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'classroom' => $classroomLabel,
                'grade_rules' => $this->label('gradeRule', $row['grade_rules_fk']),
            ];
        }

        return $out;
    }

    /**
     * Linhas do log da turma e da escola de teste; `date` e omitido.
     *
     * @return list<array<string, mixed>>
     */
    private function logRows(int $classroomId, string $classroomLabel): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = Yii::app()->db->createCommand('SELECT reference, reference_ids, crud, additional_info, school_fk, user_fk FROM log WHERE reference_ids = :id AND school_fk = :school ORDER BY id')
            ->queryAll(true, [':id' => (string) $classroomId, ':school' => $this->schoolInepId]);

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'reference' => $row['reference'],
                'reference_ids' => $classroomLabel,
                'crud' => $row['crud'],
                'additional_info' => $row['additional_info'],
                'school_fk' => $row['school_fk'],
                'user_fk' => $this->label('user', $row['user_fk']),
            ];
        }

        return $out;
    }

    private function label(string $type, mixed $id): ?string
    {
        if ($id === null) {
            return null;
        }
        $intId = (int) $id;
        if (!array_key_exists($type, $this->labels) || !array_key_exists($intId, $this->labels[$type])) {
            throw new RuntimeException(sprintf('Sem rotulo para %s id %d: o dataset precisa registrar o rotulo.', $type, $intId));
        }

        return $this->labels[$type][$intId];
    }

    private function nullableInt(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
