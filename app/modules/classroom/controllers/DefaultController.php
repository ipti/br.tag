<?php

use Tag\Classroom\Application\BatchUpdateEnrollmentsInput;
use Tag\Classroom\Application\BatchUpdateEnrollmentsService;
use Tag\Classroom\Application\CreateClassroomInput;
use Tag\Classroom\Application\CreateClassroomService;
use Tag\Classroom\Application\DeleteClassroomInput;
use Tag\Classroom\Application\DeleteClassroomService;
use Tag\Classroom\Application\GetShiftTimesInput;
use Tag\Classroom\Application\GetShiftTimesService;
use Tag\Classroom\Application\ListClassroomGradeRulesInput;
use Tag\Classroom\Application\ListClassroomGradeRulesService;
use Tag\Classroom\Application\ListComplementaryActivitiesInput;
use Tag\Classroom\Application\ListComplementaryActivitiesService;
use Tag\Classroom\Application\ListStageAndCalendarOptionsInput;
use Tag\Classroom\Application\ListStageAndCalendarOptionsService;
use Tag\Classroom\Application\ReorderEnrollmentsInput;
use Tag\Classroom\Application\ReorderEnrollmentsService;
use Tag\Classroom\Application\ResolveAssistanceTypeInput;
use Tag\Classroom\Application\ResolveAssistanceTypeService;
use Tag\Classroom\Application\TeachingAssignmentInput;
use Tag\Classroom\Application\UpdateClassroomInput;
use Tag\Classroom\Application\UpdateClassroomService;
use Tag\Classroom\Domain\EnrollmentBatchKind;
use Tag\Classroom\Infrastructure\Yii\ClassroomBatchEnrollmentReader;
use Tag\Classroom\Infrastructure\Yii\ClassroomEnrollmentReader;
use Tag\Classroom\Infrastructure\Yii\ClassroomGradeRulesRepository;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;

class DefaultController extends Controller
{
    public $modelClassroom = 'Classroom';
    public $modelTeachingData = 'InstructorTeachingData';
    public $modelStudentEnrollment = 'StudentEnrollment';

    private const INVALID_REQUEST = 'Requisição inválida.';

    public function filters()
    {
        return [
            'accessControl',
            'postOnly + delete', // exclusão só por POST (SEC-3): GET responde 400 e não executa nada
        ];
    }

    public function accessRules()
    {
        return [
            [
                'allow',
                'actions' => [
                    'index',
                    'getGradesRulesClassroom',
                    'getAssistanceType',
                    'updateAssistanceTypeDependencies',
                    'updateComplementaryActivity',
                    'updateTime',
                    'updateDisciplinesAndCalendars',
                ],
                'users' => ['@'],
                'expression' => 'TagUtils::checkAccess([TRole::SUPERUSER, TRole::ADMIN, TRole::MANAGER, TRole::COORDINATOR, TRole::READER])',
            ],
            [
                'allow',
                'actions' => [
                    'create',
                    'update',
                    'delete',
                    'batchupdate',
                    'batchupdatetotal',
                    'batchupdatenrollment',
                    'batchupdatetransport',
                    'updateDailyOrder',
                    'changeenrollments',
                ],
                'users' => ['@'],
                'expression' => 'TagUtils::checkAccess([TRole::SUPERUSER, TRole::ADMIN, TRole::MANAGER, TRole::COORDINATOR])',
            ],
            [
                'deny',
                'users' => ['*'],
            ],
        ];
    }

    /**
     * As consultas AJAX do formulário da turma (R4-CLASSROOM-16) só montam o Input do POST, chamam o service e respondem o
     * texto que o apresentador monta (o contrato com o JS: `JSON.parse` do corpo, sem cabeçalho). Id malformado ou
     * ausente = 400; turma inexistente ou de outra escola = 404 (SEC-1). Sem consulta ao banco nem SQL na action.
     */
    private function lookup(callable $query)
    {
        try {
            return $query();
        } catch (NotFoundException) {
            throw new CHttpException(404, 'The requested page does not exist.');
        } catch (AccessDeniedException) {
            throw new CHttpException(403, 'Acesso negado.');
        } catch (ValidationFailedException) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }
    }

    public function actionGetGradesRulesClassroom()
    {
        $result = $this->lookup(fn () => $this->service(ListClassroomGradeRulesService::class)->handle(
            ListClassroomGradeRulesInput::fromArray($_POST),
            $this->userContext(),
        ));

        // Falso positivo que já existia: resposta JSON das regras de avaliação lidas do banco, com os nomes escapados pelo apresentador.
        // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
        echo ClassroomOptionsPresenter::gradeRules($result);
    }

    public function actionGetAssistanceType()
    {
        $result = $this->lookup(fn () => $this->service(ResolveAssistanceTypeService::class)->handle(
            ResolveAssistanceTypeInput::fromArray(ResolveAssistanceTypeInput::TYPE_OPTIONS, $_POST),
            $this->userContext(),
        ));

        // Anotação que já existia. Atenção: o campo `val` devolve o `assistance_type` postado, sem escape de HTML e sem
        // Content-Type (comportamento do legado, preservado na extração; issue aberta), então aqui o echo reflete a requisição.
        // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
        echo ClassroomOptionsPresenter::assistanceTypes($result);
    }

    public function actionUpdateComplementaryActivity()
    {
        $result = $this->lookup(fn () => $this->service(ListComplementaryActivitiesService::class)->handle(
            ListComplementaryActivitiesInput::fromArray($_POST),
            $this->userContext(),
        ));

        // Falso positivo que já existia: as `<option>` saem do catálogo lido do banco, com os nomes escapados pelo apresentador.
        // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
        echo ClassroomOptionsPresenter::complementaryActivities($result);
    }

    public function actionUpdateAssistanceTypeDependencies()
    {
        $result = $this->lookup(fn () => $this->service(ResolveAssistanceTypeService::class)->handle(
            ResolveAssistanceTypeInput::fromArray(ResolveAssistanceTypeInput::DEPENDENCIES, $_POST),
            $this->userContext(),
        ));

        // Falso positivo que já existia: resposta JSON dos dados da turma lidos do banco; o json_encode escapa o conteúdo.
        // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
        echo ClassroomOptionsPresenter::assistanceTypeDependencies($result);
    }

    /**
     * Grava um lote de matrículas (SEC-4, R4-CLASSROOM-14): o service valida TUDO antes de gravar a primeira linha e
     * grava numa transação. Id de matrícula inexistente = 404; matrícula de outra turma (ou escola) = 403; valor fora
     * das opções da tela = 400. Só roda com POST (abrir a tela não grava).
     */
    private function applyEnrollmentBatch(EnrollmentBatchKind $kind, $modelClassroom)
    {
        if (empty($_POST)) {
            return;
        }

        try {
            $this->service(BatchUpdateEnrollmentsService::class)->handle(
                BatchUpdateEnrollmentsInput::fromArray($kind, (int) $modelClassroom->id, $_POST),
                $this->userContext(),
            );
        } catch (NotFoundException) {
            throw new CHttpException(404, 'The requested page does not exist.');
        } catch (AccessDeniedException) {
            throw new CHttpException(403, 'Acesso negado.');
        } catch (ValidationFailedException) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }
    }

    public function actionBatchupdate($id)
    {
        $modelClassroom = $this->loadModel($id, $this->modelClassroom);
        $this->applyEnrollmentBatch(EnrollmentBatchKind::Admission, $modelClassroom);

        $this->render('batchupdate', [
            'modelClassroom' => $modelClassroom,
            'enrollments' => $this->service(ClassroomBatchEnrollmentReader::class)->enrollmentsOf((int) $modelClassroom->id),
        ]);
    }

    public function actionBatchUpdateTotal($id)
    {
        $modelClassroom = $this->loadModel($id, $this->modelClassroom);
        $this->applyEnrollmentBatch(EnrollmentBatchKind::StageAndStatus, $modelClassroom);

        $reader = $this->service(ClassroomBatchEnrollmentReader::class);
        $this->render('batchupdatetotal', [
            'modelClassroom' => $modelClassroom,
            'enrollments' => $reader->enrollmentsOf((int) $modelClassroom->id),
            'optionsStage' => $reader->stageOptions(),
        ]);
    }

    public function actionBatchUpdateTransport($id)
    {
        $modelClassroom = $this->loadModel($id, $this->modelClassroom);
        $this->applyEnrollmentBatch(EnrollmentBatchKind::Transport, $modelClassroom);

        $this->render('batchupdatetransport', [
            'modelClassroom' => $modelClassroom,
            'enrollments' => $this->service(ClassroomBatchEnrollmentReader::class)->enrollmentsOf((int) $modelClassroom->id),
        ]);
    }

    public function actionBatchupdatEnrollment($id)
    {
        if (!ctype_digit((string) $id)) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }

        $modelClassroom = $this->loadModel($id, $this->modelClassroom);
        $this->applyEnrollmentBatch(EnrollmentBatchKind::Reenrollment, $modelClassroom);

        $this->render('batchupdatenrollment', [
            'modelClassroom' => $modelClassroom,
            'enrollments' => $this->service(ClassroomBatchEnrollmentReader::class)->enrollmentsOf((int) $id),
        ]);
    }

    public function actionCreate()
    {
        $modelClassroom = new Classroom();
        $modelTeachingData = [];

        $edcensoStageVsModalities = $this->getSchoolStagesModels();

        if (CreateClassroomInput::isSubmission($_POST)) {
            try {
                $input = CreateClassroomInput::fromArray($_POST);
            } catch (ValidationFailedException) {
                throw new CHttpException(400, 'Dados da turma inválidos.');
            }

            $result = $this->service(CreateClassroomService::class)->handle($input, $this->userContext());

            if ($result->wasCreated()) {
                Yii::app()->user->setFlash((string) $result->flash, (string) $result->message);
                $this->redirect(['index']);
            }

            // Turma recusada (nada foi gravado): o formulário volta com o que foi postado e os erros.
            $modelClassroom->setAttributes($result->formAttributes);
            foreach ($result->computedAttributes as $name => $value) {
                $modelClassroom->setAttribute($name, $value);
            }
            $modelClassroom->addErrors($result->errors);
            $modelTeachingData = $this->teachingDataOfRejectedClassroom(
                $input->teachingData,
                $result->teachingDataErrors,
                $result->computedAttributes['school_inep_fk'] ?? null,
            );
        }

        $stages = $this->getAllModalitys($modelClassroom->id);
        $gradeRulesStages = $this->selectedGradeRulesByStage($stages, $modelClassroom->id);

        $gradeRules = GradeRules::model()->findAllByAttributes(['school_year' => Yii::app()->user->year]);

        $this->render('create', [
            'stages' => $stages,
            'gradeRules' => $gradeRules,
            'gradeRulesStages' => $gradeRulesStages,
            'modelClassroom' => $modelClassroom,
            'modelTeachingData' => $modelTeachingData,
            'edcensoStageVsModalities' => $edcensoStageVsModalities,
            'calendars' => [],
            'modelEnrollments' => []
        ]);
    }

    /**
     * Vínculos de professor para o formulário reaparecer quando a turma foi recusada, com os erros de cada um.
     *
     * @param list<TeachingAssignmentInput>     $assignments os vínculos postados
     * @param list<array<string, list<string>>> $errors      os erros de cada vínculo, na ordem postada
     */
    private function teachingDataOfRejectedClassroom(array $assignments, array $errors, $school)
    {
        $models = [];
        if ($errors === []) {
            return $models;
        }

        foreach ($assignments as $key => $assignment) {
            $model = new InstructorTeachingData();
            $model->setAttribute('school_inep_id_fk', $school);
            $model->setAttribute('instructor_fk', $assignment->instructor);
            $model->setAttribute('role', $assignment->role);
            $model->setAttribute('contract_type', $assignment->contractType);
            $model->setAttribute('regent', $assignment->regent);
            $model->disciplines = $assignment->disciplines;
            $model->addErrors($errors[$key] ?? []);
            $models[$key] = $model;
        }

        return $models;
    }

    /**
     * Regra de avaliação escolhida em cada etapa, no formato que o `_form.php` espera: o id da regra, ou '' sem vínculo.
     */
    private function selectedGradeRulesByStage($stages, $classroomId)
    {
        $stageIds = [];
        foreach ($stages as $stage) {
            $stageIds[] = (int) $stage->id;
        }
        $selected = $this->service(ClassroomGradeRulesRepository::class)
            ->selectedRuleByStage($classroomId === null ? null : (int) $classroomId, $stageIds);

        $gradeRulesStages = [];
        foreach ($stages as $stage) {
            $gradeRulesStages[$stage->id] = $selected[(int) $stage->id] ?? '';
        }

        return $gradeRulesStages;
    }

    public function actionUpdate($id)
    {
        $modelClassroom = $this->loadModel($id, $this->modelClassroom);
        $modelTeachingData = $this->loadModel($id, $this->modelTeachingData);
        $modelEnrollments = $this->service(ClassroomEnrollmentReader::class)->read((int) $id);

        $edcensoStageVsModalities = $this->getSchoolStagesModels();

        if (UpdateClassroomInput::isSubmission($_POST)) {
            try {
                $input = UpdateClassroomInput::fromArray((int) $id, $_POST);
            } catch (ValidationFailedException) {
                throw new CHttpException(400, 'Dados da turma inválidos.');
            }

            try {
                $result = $this->service(UpdateClassroomService::class)->handle($input, $this->userContext());
            } catch (NotFoundException) {
                throw new CHttpException(404, 'The requested page does not exist.');
            }

            if ($result->wasUpdated()) {
                Yii::app()->user->setFlash((string) $result->flash, (string) $result->message);
                $this->redirect(['index']);
            }

            // Turma recusada (nada foi gravado): o formulário volta com o que foi postado e os erros.
            $modelClassroom->setAttributes($result->formAttributes);
            foreach ($result->computedAttributes as $name => $value) {
                $modelClassroom->setAttribute($name, $value);
            }
            $modelClassroom->addErrors($result->errors);
            if ($result->teachingDataErrors !== []) {
                $modelTeachingData = $this->teachingDataOfRejectedClassroom(
                    $input->teachingData,
                    $result->teachingDataErrors,
                    $modelClassroom->school_inep_fk,
                );
            }
        }

        $stages = $this->getAllModalitys($modelClassroom->id);
        $gradeRulesStages = $this->selectedGradeRulesByStage($stages, $modelClassroom->id);

        $gradeRules = GradeRules::model()->findAllByAttributes(['school_year' => Yii::app()->user->year]);

        $this->render('update', [
            'stages' => $stages,
            'gradeRules' => $gradeRules,
            'gradeRulesStages' => $gradeRulesStages,
            'modelClassroom' => $modelClassroom,
            'modelTeachingData' => $modelTeachingData,
            'modelEnrollments' => $modelEnrollments,
            'edcensoStageVsModalities' => $edcensoStageVsModalities,
        ]);
    }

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

    public function actionDelete($id)
    {
        // Só para o 400 (id malformado) e o 404 (turma inexistente ou de outra escola); o service confere a escola de novo.
        $this->loadClassroomOfSession($id);

        try {
            $result = $this->service(DeleteClassroomService::class)->handle(
                new DeleteClassroomInput((int) $id),
                $this->userContext(),
            );
        } catch (NotFoundException) {
            throw new CHttpException(404, 'The requested page does not exist.');
        }

        if (!$result->valid) {
            $logMessage = $result->errorDetail ?? $result->message;
            Yii::log("Exception: {$logMessage}", CLogger::LEVEL_ERROR, 'system.controllers.ClassroomController');
        }
        echo json_encode(['valid' => $result->valid, 'message' => $result->message]);
    }

    public function actionIndex()
    {
        $dataProvider = Classroom::model()->with('activeEnrollmentsCount')->search();

        $this->render('index', [
            'dataProvider' => $dataProvider,
        ]);
    }

    public function loadModel($id, $model)
    {
        if (!is_scalar($id) || !ctype_digit((string) $id)) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }

        $return = null;

        switch ($model) {
            case $this->modelClassroom:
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
            case $this->modelTeachingData:
                $this->loadClassroomOfSession($id);
                $return = InstructorTeachingData::model()->findAllByAttributes(['classroom_id_fk' => (int) $id]);
                break;
            case $this->modelStudentEnrollment:
                $this->loadClassroomOfSession($id);
                $return = StudentEnrollment::model()->findAllByAttributes(['classroom_fk' => (int) $id]);
                break;
        }

        if ($return === null) {
            throw new CHttpException(404, 'The requested page does not exist.');
        }
        return $return;
    }

    /**
     * Turma da escola da sessão. Id malformado vira 400; id inexistente ou de outra escola vira 404
     * (a resposta não revela que a turma de outra escola existe).
     */
    private function loadClassroomOfSession($id)
    {
        if (!is_scalar($id) || !ctype_digit((string) $id)) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }

        $classroom = Classroom::model()->findByPk((int) $id);
        if ($classroom === null || (string) $classroom->school_inep_fk !== (string) Yii::app()->user->school) {
            throw new CHttpException(404, 'The requested page does not exist.');
        }

        return $classroom;
    }

    protected function performAjaxValidation($model)
    {
        if (isset($_POST['ajax']) && $_POST['ajax'] === 'classroom-form') {
            echo CActiveForm::validate($model);
            Yii::app()->end();
        }
    }

    public function actionUpdateTime()
    {
        $result = $this->lookup(fn () => $this->service(GetShiftTimesService::class)->handle(
            GetShiftTimesInput::fromArray($_POST),
            $this->userContext(),
        ));

        // Resposta JSON dos horários da escola lidos do banco; o json_encode escapa o conteúdo.
        // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
        echo ClassroomOptionsPresenter::shiftTimes($result);
    }

    public function actionUpdateDisciplinesAndCalendars()
    {
        $result = $this->lookup(fn () => $this->service(ListStageAndCalendarOptionsService::class)->handle(
            ListStageAndCalendarOptionsInput::fromArray($_POST),
            $this->userContext(),
        ));

        // Falso positivo que já existia: resposta JSON de consultas com bind; o json_encode escapa o conteúdo.
        // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
        echo ClassroomOptionsPresenter::stageOptions($result);
    }

    /**
     * Ordem diária das matrículas (SEC-4, R4-CLASSROOM-15): o service valida a lista e a turma ANTES de gravar e grava
     * numa transação. `list` ausente ou fora do formato = 400; id inexistente = 404; matrículas de mais de uma turma = 403;
     * turma de outra escola = 404. Responde `[{id, name, daily_order}]` como o JS da aba lê (`JSON.parse`, sem cabeçalho).
     */
    private function reorderEnrollments(string $mode)
    {
        try {
            $result = $this->service(ReorderEnrollmentsService::class)->handle(
                ReorderEnrollmentsInput::fromArray($mode, Yii::app()->request->getPost('list')),
                $this->userContext(),
            );
        } catch (NotFoundException) {
            throw new CHttpException(404, 'The requested page does not exist.');
        } catch (AccessDeniedException) {
            throw new CHttpException(403, 'Acesso negado.');
        } catch (ValidationFailedException) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }

        // Falso positivo que já existia: resposta JSON dos dados da turma lidos do banco; o json_encode escapa o conteúdo.
        // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
        echo json_encode($result->toArray());
    }

    /** Ordem alfabética (pt-BR) pelo nome do aluno. */
    public function actionUpdateDailyOrder()
    {
        $this->reorderEnrollments(ReorderEnrollmentsInput::ALPHABETICAL);
    }

    /** Ordem escolhida na tela: a da lista postada. */
    public function actionChangeEnrollments()
    {
        $this->reorderEnrollments(ReorderEnrollmentsInput::EXPLICIT);
    }

    public function getSchoolStagesModels()
    {
        $criteriaStages = new CDbCriteria();
        $criteriaStages->alias = 'esvm';
        $criteriaStages->condition = 'ss.school_fk = :school_fk';
        $criteriaStages->params = [
            ':school_fk' => Yii::app()->user->school,
        ];
        $criteriaStages->join = 'join school_stages ss on ss.edcenso_stage_vs_modality_fk = esvm.id';
        $criteriaStages->order = 'esvm.name';
        return EdcensoStageVsModality::model()->findAll($criteriaStages);
    }
}
