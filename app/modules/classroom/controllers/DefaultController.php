<?php

use Tag\Classroom\Application\CreateClassroomInput;
use Tag\Classroom\Application\CreateClassroomService;
use Tag\Classroom\Application\TeachingAssignmentInput;
use Tag\Classroom\Application\UpdateClassroomInput;
use Tag\Classroom\Application\UpdateClassroomService;
use Tag\Classroom\Infrastructure\Yii\ClassroomEnrollmentReader;
use Tag\Classroom\Infrastructure\Yii\ClassroomGradeRulesRepository;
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

    public function actionGetGradesRulesClassroom()
    {
        $classroomId = Yii::app()->request->getPost('classroom_id');
        if ($classroomId !== null && $classroomId !== '') {
            $this->loadClassroomOfSession($classroomId);
        }

        $criteria = new CDbCriteria();
        $criteria->alias = 'gr';
        $criteria->join = '
        join classroom_vs_grade_rules cvgr on cvgr.grade_rules_fk = gr.id
        join classroom c on c.id = cvgr.classroom_fk';
        $criteria->condition = 'c.id = :classroomId';
        $criteria->params = [':classroomId' => $classroomId];
        $selectedOptions = GradeRules::model()->findAll($criteria);

        $allOptions = GradeRules::model()->findAllByAttributes(['school_year' => Yii::app()->user->year]);

        $response = [
            'selected' => [],
            'available' => [],
        ];

        foreach ($selectedOptions as $option) {
            $response['selected'][] = [
                'id' => $option->id,
                'name' => CHtml::encode($option->name),
            ];
        }

        foreach ($allOptions as $option) {
            if (!in_array($option->id, array_column($response['selected'], 'id'))) {
                $response['available'][] = [
                    'id' => $option->id,
                    'name' => CHtml::encode($option->name),
                ];
            }
        }

        echo CJSON::encode($response);
    }

    public function actionGetAssistanceType()
    {
        $classroom = new Classroom();
        $classroom->attributes = $_POST['Classroom'];
        $schoolStructure = SchoolStructure::model()->findByPk(Yii::app()->user->school);
        $result = ['html' => '', 'val' => ''];

        $result['html'] = CHtml::tag('option', ['value' => ''], CHtml::encode('Selecione o Tipo de Atendimento'), true);
        if ($schoolStructure != null) {
            $encode = [
                0 => CHtml::encode('Não se Aplica'),
                1 => CHtml::encode('Classe Hospitalar'),
                2 => CHtml::encode('Unidade de Internação Socioeducativa'),
                3 => CHtml::encode('Unidade Prisional'),
                4 => CHtml::encode('Atividade Complementar'),
                5 => CHtml::encode('Atendimento Educacional Especializado (AEE)')
            ];

            $selected = [
                0 => $classroom->assistance_type == 0 ? 'selected' : 'deselected',
                1 => $classroom->assistance_type == 1 ? 'selected' : 'deselected',
                2 => $classroom->assistance_type == 2 ? 'selected' : 'deselected',
                3 => $classroom->assistance_type == 3 ? 'selected' : 'deselected',
                4 => $classroom->assistance_type == 4 ? 'selected' : 'deselected',
                5 => $classroom->assistance_type == 5 ? 'selected' : 'deselected'
            ];

            for ($i = 0; $i <= 3; $i++) {
                $result['html'] .= CHtml::tag('option', ['value' => "$i", $selected[$i] => $selected[$i]], $encode[$i], true);
            }
            if ($schoolStructure->complementary_activities == 1 || $schoolStructure->complementary_activities == 2) {
                $result['html'] .= CHtml::tag('option', ['value' => '4', $selected[4] => $selected[4]], $encode[4], true);
            }
            if ($schoolStructure->aee == 1 || $schoolStructure->aee == 2) {
                $result['html'] .= CHtml::tag('option', ['value' => '5', $selected[5] => $selected[5]], $encode[5], true);
            }
        }
        $result['val'] = $classroom->assistance_type;
        // Falso positivo que já existia: resposta JSON dos dados da turma lidos do banco; o json_encode escapa o conteúdo.
        // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
        echo json_encode($result);
    }

    public function actionUpdateComplementaryActivity()
    {
        $classroom = new Classroom();
        $classroom->attributes = $_POST['Classroom'];
        $id1 = $classroom->complementary_activity_type_1;
        $id2 = $classroom->complementary_activity_type_2;
        $id3 = $classroom->complementary_activity_type_3;
        $id4 = $classroom->complementary_activity_type_4;
        $id5 = $classroom->complementary_activity_type_5;
        $id6 = $classroom->complementary_activity_type_6;

        $selectedIds = [];
        foreach ([$id1, $id2, $id3, $id4, $id5, $id6] as $selectedId) {
            if (is_scalar($selectedId) && ctype_digit((string) $selectedId)) {
                $selectedIds[] = (int) $selectedId;
            }
        }
        $criteria = new CDbCriteria();
        $criteria->addNotInCondition('id', $selectedIds);

        $data = EdcensoComplementaryActivityType::model()->findAll($criteria);
        $data = CHtml::listData($data, 'id', 'name');

        echo CHtml::tag('option', ['value' => ''], CHtml::encode('Selecione a atividade complementar'), true);
        foreach ($data as $value => $name) {
            echo CHtml::tag('option', ['value' => $value], CHtml::encode($name), true);
        }
    }

    public function actionUpdateAssistanceTypeDependencies()
    {
        $classroom = new Classroom();
        $classroom->attributes = $_POST['Classroom'];

        $result = ['Stage' => '', 'MaisEdu' => '', 'Modality' => '', 'AeeActivity' => ''];

        $at = $classroom->assistance_type;

        $result['MaisEdu'] = $at == 1 || $at == 5;
        $result['AeeActivity'] = $at != 5;
        $modality = $at != 4 || $at != 5;

        $where = '';
        $result['Modality'] = CHtml::tag('option', ['value' => ''], CHtml::encode('Selecione a Modalidade'), true);

        if ($result['MaisEdu']) {
            $where = '(id<4 || id>38) && id!=38 && id!=41 && id!=56';
        }

        if ($modality) {
            $result['Modality'] .= CHtml::tag('option', ['value' => '1', $classroom->modality == 1 ? 'selected' : 'deselected' => $classroom->modality == 1 ? 'selected' : 'deselected'], CHtml::encode('Ensino Regular'), true);
            $result['Modality'] .= CHtml::tag('option', ['value' => '2', $classroom->modality == 2 ? 'selected' : 'deselected' => $classroom->modality == 2 ? 'selected' : 'deselected'], CHtml::encode('Educação Especial - Modalidade Substitutiva'), true);
            $result['Modality'] .= CHtml::tag('option', ['value' => '3', $classroom->modality == 3 ? 'selected' : 'deselected' => $classroom->modality == 3 ? 'selected' : 'deselected'], CHtml::encode('Educação de Jovens e Adultos (EJA)'), true);
        }

        $result['StageEmpty'] = false;
        if ($at == 0 || $at == 1) {
            $data = EdcensoStageVsModality::model()->findAll($where);
        } elseif ($at == 2 || $at == 3) {
            $data = EdcensoStageVsModality::model()->findAll('id!=1 && id!=2 && id!=3 && id!=56 ' . strval($where));
        } else {
            $data = [];
            $result['StageEmpty'] = true;
        }

        $data = CHtml::listData($data, 'id', 'name');

        $result['Stage'] = CHtml::tag('option', ['value' => ''], 'Selecione a Etapa de Ensino', true);

        foreach ($data as $value => $name) {
            $result['Stage'] .= CHtml::tag('option', ['value' => $value, $classroom->edcenso_stage_vs_modality_fk == $value ? 'selected' : 'deselected' => $classroom->edcenso_stage_vs_modality_fk == $value ? 'selected' : 'deselected'], CHtml::encode($name), true);
        }

        // Falso positivo que já existia: resposta JSON dos dados da turma lidos do banco; o json_encode escapa o conteúdo.
        // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
        echo json_encode($result);
    }

    /**
     * Entrada dos lotes (SEC-4): monta o mapa {id => ['enrollment' => matrícula, 'fields' => campos]} só com as chaves
     * inteiras positivas do POST cujo valor é array (descarta YII_CSRF_TOKEN e o resto) e valida TUDO antes de a
     * action gravar a primeira linha. Id inexistente = 404; matrícula de outra turma (ou escola) = 403; valor fora das
     * opções da tela = 400. Em $fieldOptions, a lista são os valores aceitos; null é só marca (presença), sem lista.
     */
    private function collectBatchEnrollments($modelClassroom, array $fieldOptions)
    {
        $classroomId = (int) $modelClassroom->id;
        $posted = array_filter($_POST, static fn ($value) => is_array($value));
        $map = [];
        foreach ($posted as $key => $fields) {
            if (is_int($key) && $key > 0) {
                $map[$key] = $fields;
            }
        }
        if ($map === []) {
            return [];
        }

        $byId = [];
        foreach (StudentEnrollment::model()->findAllByPk(array_keys($map)) as $found) {
            $byId[(int) $found->id] = $found;
        }
        foreach (array_keys($map) as $enrollmentId) {
            if (!isset($byId[$enrollmentId])) {
                throw new CHttpException(404, 'The requested page does not exist.');
            }
        }
        foreach ($byId as $found) {
            if ((int) $found->classroom_fk !== $classroomId) {
                throw new CHttpException(403, 'Acesso negado.');
            }
        }
        foreach ($map as $fields) {
            foreach ($fieldOptions as $name => $options) {
                if ($options === null) {
                    continue;
                }
                $value = $fields[$name] ?? null;
                if (!is_scalar($value) || !in_array((string) $value, array_map('strval', $options), true)) {
                    throw new CHttpException(400, self::INVALID_REQUEST);
                }
            }
        }

        $result = [];
        foreach ($map as $enrollmentId => $fields) {
            $result[$enrollmentId] = ['enrollment' => $byId[$enrollmentId], 'fields' => $fields];
        }

        return $result;
    }

    public function actionBatchupdate($id)
    {
        $modelClassroom = $this->loadModel($id, $this->modelClassroom);

        if (!empty($_POST)) {
            $batch = $this->collectBatchEnrollments($modelClassroom, [
                'admission_type' => ['0', '1', '3', '4'],
                'current_stage_situation' => ['0', '1', '2'],
            ]);
            foreach ($batch as $item) {
                $enro = $item['enrollment'];
                $enro->admission_type = $item['fields']['admission_type'];
                $enro->current_stage_situation = $item['fields']['current_stage_situation'];
                $enro->update(['admission_type', 'current_stage_situation']);
            }
        }

        $this->render('batchupdate', [
            'modelClassroom' => $modelClassroom,
        ]);
    }

    public function actionBatchUpdateTotal($id)
    {
        $modelClassroom = $this->loadModel($id, $this->modelClassroom);

        if (!empty($_POST)) {
            $batch = $this->collectBatchEnrollments($modelClassroom, [
                'edcenso_stage_vs_modality_fk' => [1, 2, 14, 15, 16, 17, 18, 19, 20, 21, 41, 39, 40, 69, 70],
                'status' => array_keys(StudentEnrollment::getListStatus()),
            ]);
            foreach ($batch as $item) {
                $enro = $item['enrollment'];
                $enro->edcenso_stage_vs_modality_fk = $item['fields']['edcenso_stage_vs_modality_fk'];
                $enro->status = $item['fields']['status'];
                $enro->update(['edcenso_stage_vs_modality_fk', 'status']);
            }
        }

        $sql1 = 'SELECT id,name FROM edcenso_stage_vs_modality where id in(1, 2, 14, 15, 16, 17, 18, 19, 20, 21,41,39,40,69,70)';
        $stages = Yii::app()->db->createCommand($sql1)->queryAll();
        $optionsStage = [];
        foreach ($stages as $stage) {
            $optionsStage[$stage['id']] = $stage['name'];
        }
        $this->render('batchupdatetotal', [
            'modelClassroom' => $modelClassroom,
            'optionsStage' => $optionsStage
        ]);
    }

    public function actionBatchUpdateTransport($id)
    {
        $modelClassroom = $this->loadModel($id, $this->modelClassroom);

        if (!empty($_POST)) {
            $batch = $this->collectBatchEnrollments($modelClassroom, ['public_transport' => null]);
            foreach ($batch as $item) {
                $enro = $item['enrollment'];
                if (!empty($item['fields']['public_transport'])) {
                    $enro->public_transport = '1';
                    $enro->transport_responsable_government = '2';
                    $enro->vehicle_type_bus = '1';
                } else {
                    $enro->public_transport = '0';
                    $enro->transport_responsable_government = '';
                    $enro->vehicle_type_bus = '';
                }
                $enro->update(['public_transport', 'transport_responsable_government', 'vehicle_type_bus']);
            }
        }

        $this->render('batchupdatetransport', [
            'modelClassroom' => $modelClassroom,
        ]);
    }

    public function actionBatchupdatEnrollment($id)
    {
        if (!ctype_digit((string) $id)) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }

        $modelClassroom = $this->loadModel($id, $this->modelClassroom);
        if (!empty($_POST)) {
            $batch = $this->collectBatchEnrollments($modelClassroom, ['reenrollment' => null]);
            foreach ($batch as $item) {
                $enro = $item['enrollment'];
                $enro->reenrollment = !empty($item['fields']['reenrollment']) ? '1' : '0';
                $enro->update(['reenrollment']);
            }
        }

        $classroom = (int) $id;
        $criteria = new CDbCriteria();
        $criteria->alias = 'e';
        $criteria->select = '*';
        $criteria->join = 'JOIN student_identification s ON s.id = e.student_fk';
        $criteria->condition = 'classroom_fk = :classroom_fk';
        $criteria->params = [':classroom_fk' => $classroom];
        $criteria->order = 's.name';
        $enrollments = StudentEnrollment::model()->findAll($criteria);

        $this->render('batchupdatenrollment', [
            'modelClassroom' => $modelClassroom,
            'enrollments' => $enrollments,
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
            'complementary_activities' => [],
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
        $classroom = $this->loadModel($id, $this->modelClassroom);
        $teachingDatas = $this->loadModel($id, $this->modelTeachingData);
        $transaction = Yii::app()->db->beginTransaction();
        try {
            $enrollments = StudentEnrollment::model()->findAllByAttributes(['classroom_fk' => $classroom->id]);

            if (count($enrollments) > 0) {
                throw new Exception('Não foi possível excluir a turma porque existem alunos matriculados.');
            }

            if (count($teachingDatas) > 0) {
                throw new Exception('Não se pode remover turma com professores vinculados.');
            }

            StudentAeeRecord::model()->deleteAllByAttributes(['classroom_fk' => $classroom->id]);

            if ($classroom->delete()) {
                Log::model()->saveAction('classroom', $id, 'D', $classroom->name);
                $transaction->commit();
                echo json_encode(['valid' => true, 'message' => 'Turma excluída com sucesso!']);
            } else {
                throw new Exception('Falha ao excluir a turma.');
            }
        } catch (Exception $e) {
            if (isset($transaction)) {
                $transaction->rollback();
            }
            Yii::log("Exception: {$e->getMessage()}", CLogger::LEVEL_ERROR, 'system.controllers.ClassroomController');
            echo json_encode(['valid' => false, 'message' => $e->getMessage()]);
        }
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
        $return = ['first' => ':', 'last' => ':'];
        if (isset($_POST['Classroom']['turn'])) {
            $turn = $_POST['Classroom']['turn'];
            $config = SchoolConfiguration::model()->findByAttributes(['school_inep_id_fk' => Yii::app()->user->school]);
            if ($turn == 'M') {
                $return['first'] = $config->morning_initial;
                $return['last'] = $config->morning_final;
            } elseif ($turn == 'T') {
                $return['first'] = $config->afternoom_initial;
                $return['last'] = $config->afternoom_final;
            } elseif ($turn == 'N') {
                $return['first'] = $config->night_initial;
                $return['last'] = $config->night_final;
            } elseif ($turn == 'I') {
                $return['first'] = $config->allday_initial;
                $return['last'] = $config->allday_final;
            }
        }
        echo json_encode($return);
    }

    public function actionUpdateDisciplinesAndCalendars()
    {
        $stageId = $_POST['id'] ?? null;
        if (!is_scalar($stageId) || !ctype_digit((string) $stageId)) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }
        $stageId = (int) $stageId;

        $disciplines = Yii::app()->db->createCommand('
                select ed.id, ed.name from curricular_matrix cm
                join edcenso_discipline ed on ed.id = cm.discipline_fk
                where cm.stage_fk = :id and cm.school_year = :year')
            ->bindParam(':id', $stageId)->bindParam(':year', Yii::app()->user->year)->queryAll();

        $calendars = Yii::app()->db->createCommand('
                select c.id, c.title from calendar c
                join calendar_stages cs on (c.id = cs.calendar_fk)
                where cs.stage_fk = :id and c.school_year = :year')
            ->bindParam(':id', $stageId)->bindParam(':year', Yii::app()->user->year)->queryAll();

        // Falso positivo que já existia: resposta JSON de consultas com bind; o json_encode escapa o conteúdo.
        // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
        echo json_encode(['disciplines' => $disciplines, 'calendars' => $calendars]);
    }

    /**
     * Lista `list` do POST (ordem diária): array de inteiros positivos; ausente ou fora do formato = 400.
     */
    private function readEnrollmentIdList()
    {
        $posted = Yii::app()->request->getPost('list');
        if (!is_array($posted)) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }
        $ids = [];
        foreach ($posted as $item) {
            if (!is_scalar($item) || !ctype_digit((string) $item) || (int) $item < 1) {
                throw new CHttpException(400, self::INVALID_REQUEST);
            }
            $ids[] = (int) $item;
        }

        return $ids;
    }

    /**
     * Matrículas da lista, todas de UMA única turma da escola da sessão. Id inexistente = 404; matrículas de mais de
     * uma turma = 403; turma de outra escola = 404 (loadClassroomOfSession). Nada é gravado aqui.
     */
    private function loadEnrollmentsOfOneClassroom(array $ids)
    {
        if ($ids === []) {
            return [];
        }

        $enrollments = StudentEnrollment::model()->findAllByPk($ids);
        if (count($enrollments) !== count(array_unique($ids))) {
            throw new CHttpException(404, 'The requested page does not exist.');
        }

        $classrooms = array_values(array_unique(array_map(static fn ($enrollment) => (int) $enrollment->classroom_fk, $enrollments)));
        if (count($classrooms) !== 1) {
            throw new CHttpException(403, 'Acesso negado.');
        }
        $this->loadClassroomOfSession($classrooms[0]);

        return $enrollments;
    }

    public function actionUpdateDailyOrder()
    {
        $ids = $this->readEnrollmentIdList();
        $enrollments = $this->loadEnrollmentsOfOneClassroom($ids);
        $studentsNames = [];

        foreach ($enrollments as $enrollment) {
            $studentsNames[] = $enrollment->studentFk->name;
        }

        sort($studentsNames);

        foreach ($enrollments as $enrollment) {
            $currentName = $enrollment->studentFk->name;
            $position = array_search($currentName, $studentsNames);
            $enrollment->daily_order = $position + 1;
            $enrollment->save();
        }

        $result = array_map(function ($enrollment) {
            return [
                'id' => $enrollment->id,
                'name' => $enrollment->studentFk->name,
                'daily_order' => $enrollment->daily_order
            ];
        }, $enrollments);

        usort($result, function ($a, $b) {
            return $a['daily_order'] - $b['daily_order'];
        });

        // Falso positivo que já existia: resposta JSON dos dados da turma lidos do banco; o json_encode escapa o conteúdo.
        // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
        echo json_encode($result);
    }

    public function actionChangeEnrollments()
    {
        $ids = $this->readEnrollmentIdList();
        $enrollments = $this->loadEnrollmentsOfOneClassroom($ids);

        usort($enrollments, function ($a, $b) use ($ids) {
            $posA = array_search($a->id, $ids);
            $posB = array_search($b->id, $ids);
            return $posA - $posB;
        });

        foreach ($enrollments as $i => $enrollment) {
            $enrollment->daily_order = $i + 1;
            $enrollment->save();
        }

        $result = array_map(function ($enrollment) {
            return [
                'id' => $enrollment->id,
                'name' => $enrollment->studentFk->name,
                'daily_order' => $enrollment->daily_order
            ];
        }, $enrollments);

        // Falso positivo que já existia: resposta JSON dos dados da turma lidos do banco; o json_encode escapa o conteúdo.
        // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
        echo json_encode($result);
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
