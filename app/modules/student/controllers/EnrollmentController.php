<?php

class EnrollmentController extends Controller
{
    /**
     * @var string the default layout for the views. Defaults to '//layouts/column2', meaning
     * using two-column layout. See 'protected/views/layouts/column2.php'.
     */
    public $layout = 'fullmenu';

    /**
     * @return array action filters
     */
    public function filters()
    {
        return [
            'accessControl',
            'postOnly + delete',
        ];
    }

    /**
     * Specifies the access control rules.
     * This method is used by the 'accessControl' filter.
     * @return array access control rules
     */
    public function accessRules()
    {
        return [
            [
                'allow',
                'actions' => [
                    'index',
                    'updatedependencies',
                    'getmodalities',
                    'CheckEnrollmentDelete',
                ],
                'users' => ['@'],
                'expression' => 'TagUtils::checkAccess([TRole::SUPERUSER, TRole::ADMIN, TRole::MANAGER, TRole::READER])',
            ],
            [
                'allow',
                'actions' => [
                    'create',
                    'update',
                    'delete',
                ],
                'users' => ['@'],
                'expression' => 'TagUtils::checkAccess([TRole::SUPERUSER, TRole::ADMIN, TRole::MANAGER])',
            ],
            [
                'deny',
                'users' => ['*'],
            ],
        ];
    }

    /**
     * Carrega a turma validando o id e, para perfis fora de admin/superuser,
     * garante que pertence a escola e ao ano letivo da sessao.
     *
     * @param mixed $classroomId
     * @return Classroom
     * @throws CHttpException 400 se o id e invalido; 404 se nao existe ou fora do escopo
     */
    private function loadScopedClassroom($classroomId)
    {
        $parsedId = filter_var($classroomId, FILTER_VALIDATE_INT);
        if ($parsedId === false || $parsedId <= 0) {
            throw new CHttpException(400, 'Turma inválida.');
        }

        $classroom = Classroom::model()->findByPk($parsedId);
        if ($classroom === null) {
            throw new CHttpException(404, 'Turma não encontrada.');
        }

        if (!TagUtils::isAdmin() && !TagUtils::isSuperuser()) {
            $userSchool = (string) Yii::app()->user->school;
            $userYear = (int) Yii::app()->user->year;
            if ((string) $classroom->getAttribute('school_inep_fk') !== $userSchool || (int) $classroom->getAttribute('school_year') !== $userYear) {
                throw new CHttpException(404, 'Turma não encontrada.');
            }
        }

        return $classroom;
    }

    public function actionCheckEnrollmentDelete($enrollmentId)
    {
        $enrollment = $this->loadModel($enrollmentId);
        $enrollmentId = $enrollment->id;

        $frequency = ClassFaults::model()->findAllByAttributes(['student_fk' => $enrollmentId]);
        $grades = Grade::model()->findAllByAttributes(['enrollment_fk' => $enrollmentId]);
        $gradeResults = GradeResults::model()->findAllByAttributes(['enrollment_fk' => $enrollmentId]);

        if ($frequency || $grades || $gradeResults) {
            echo json_encode(['block' => true, 'message' => 'Essa matrícula não pode ser excluída porque existe frequência ou notas associadas a ela!']);
        } else {
            echo json_encode(['block' => false, 'message' => 'Tem certeza que deseja excluir a matrícula? Essa ação não pode ser desfeita!']);
        }
    }

    public function actionUpdateDependencies()
    {
        $classrooms = Classroom::model()->findAllByAttributes(['school_year' => Yii::app()->user->year, 'school_inep_fk' => Yii::app()->user->school]);
        $class = new Classroom();
        $result['Classrooms'] = CHtml::tag('option', ['value' => 0], 'Selecione uma Turma', true);
        foreach ($classrooms as $class) {
            if (strpos($class->edcensoStageVsModalityFk->name, 'Multi') !== false) {
                $multi = 1;
            } else {
                $multi = 0;
            }
            $result['Classrooms'] .= CHtml::tag('option', ['value' => $class->id, 'id' => $multi], CHtml::encode($class->name), true);
        }

        echo json_encode($result);
    }

    public function actionGetModalities()
    {
        $stage = filter_var($_POST['Stage'] ?? null, FILTER_VALIDATE_INT);
        if ($stage === false) {
            throw new CHttpException(400, 'Etapa inválida.');
        }

        $criteria = new CDbCriteria();
        if ($stage !== 0) {
            $criteria->addCondition('stage = :stage');
            $criteria->params[':stage'] = $stage;
        }
        $data = EdcensoStageVsModality::model()->findAll($criteria);

        foreach ($data as $stageVsModality) {
            echo htmlspecialchars(CHtml::tag(
                'option',
                [
                    'value' => $stageVsModality->id,
                    'data-associated-stage' => $stageVsModality->edcenso_associated_stage_id,
                ],
                CHtml::encode($stageVsModality->name),
                true
            ));
        }
    }

    /**
     * Creates a new model.
     * If creation is successful, the browser will be redirected to the 'view' page.
     */
    public function actionCreate()
    {
        $model = new StudentEnrollment();

        $classrooms = Classroom::model()->findAll(
            'school_year = :year AND school_inep_fk = :school order by name',
            [
                ':year' => Yii::app()->user->year,
                ':school' => Yii::app()->user->school,
            ]
        );

        if (isset($_POST['StudentEnrollment'])) {
            $model->attributes = $_POST['StudentEnrollment'];
            if ($model->validate()) {
                $classroom = $this->loadScopedClassroom($model->classroom_fk);
                $student = StudentIdentification::model()->findByPk($model->student_fk);
                if ($student === null) {
                    throw new CHttpException(404, 'Estudante não encontrado.');
                }
                $model->school_inep_id_fk = $classroom->getAttribute('school_inep_fk');
                $model->classroom_inep_id = $classroom->inep_id;
                $model->student_inep_id = $student->inep_id;
                try {
                    if ($model->save()) {
                        Log::model()->saveAction('enrollment', $model->id, 'C', $model->studentFk->name . '|' . $model->classroomFk->name);
                        Yii::app()->user->setFlash('success', Yii::t('default', 'Aluno matriculado com sucesso!'));
                        $this->redirect(['index']);
                    }
                } catch (Exception $exc) {
                    $model->addError('student_fk', Yii::t('default', 'Student Fk') . ' ' . Yii::t('default', 'already enrolled in this classroom.'));
                    $model->addError('classroom_fk', Yii::t('default', 'Classroom') . ' ' . Yii::t('default', 'already have in this student enrolled.'));
                }
            } else {
                unset($model->s);
            }
        }

        $this->render(
            'create',
            [
                'model' => $model,
                'classrooms' => $classrooms,
            ]
        );
    }

    /**
     * Updates a particular model.
     * If update is successful, the browser will be redirected to the 'view' page.
     * @param integer $id the ID of the model to be updated
     */
    public function actionUpdate($id)
    {
        $model = $this->loadModel($id);

        $rawDate = $model->enrollment_date ?? '';

        $date = (!empty($rawDate) && $rawDate !== '0000-00-00')
            ? DateTime::createFromFormat('Y-m-d', $rawDate) ?: new DateTime()
            : new DateTime();

        $model->enrollment_date = $date->format('d/m/Y');

        $modelStudentIdentification = StudentIdentification::model()->findByAttributes(['inep_id' => $model->student_inep_id]);
        if ($model->student_fk == null && $model->classroom_fk == null) {
            if ($modelStudentIdentification !== null) {
                $model->student_fk = $modelStudentIdentification->id;
            }
            $classroomByInep = Classroom::model()->findByAttributes(['inep_id' => $model->classroom_inep_id]);
            if ($classroomByInep !== null) {
                $model->classroom_fk = $classroomByInep->id;
            }
        }

        $isAdmin = TagUtils::isAdmin() || TagUtils::isSuperuser();

        if ($isAdmin) {
            $classrooms = Classroom::model()->findAll(
                'school_year = :year order by name',
                [
                    ':year' => Yii::app()->user->year,
                ]
            );
        } else {
            $classrooms = Classroom::model()->findAll(
                'school_year = :year AND school_inep_fk = :school order by name',
                [
                    ':year' => Yii::app()->user->year,
                    ':school' => $model->school_inep_id_fk,
                ]
            );
        }

        if (isset($_POST['StudentEnrollment']) && $model->validate()) {
            $classroom = $this->loadScopedClassroom($_POST['StudentEnrollment']['classroom_fk'] ?? null);
            $model->attributes = $_POST['StudentEnrollment'];
            $model->enrollment_date = DateTime::createFromFormat('d/m/Y', $model->enrollment_date);
            $model->enrollment_date = $model->enrollment_date->format('Y-m-d');
            $model->school_inep_id_fk = $classroom->school_inep_fk;
            if ($model->validate()) {
                if ($model->status != $_POST['StudentEnrollment']['status']) {
                    $studentEnrollmentHistory = new StudentEnrollmentHistory();
                    $studentEnrollmentHistory->student_enrollment_fk = $model->id;
                    $studentEnrollmentHistory->status = $model->status;
                    $studentEnrollmentHistory->enrollment_date = $model->enrollment_date;
                    $studentEnrollmentHistory->transfer_date = $model->transfer_date;
                    $studentEnrollmentHistory->class_transfer_date = $model->class_transfer_date;
                    $studentEnrollmentHistory->school_readmission_date = $model->school_readmission_date;
                    $studentEnrollmentHistory->save();
                }

                if ($model->save()) {
                    $model->enrollment_date = DateTime::createFromFormat('Y-m-d', $model->enrollment_date);
                    $model->enrollment_date = $model->enrollment_date->format('d/m/Y');
                    $message = '';
                    $flash = 'success';
                    $message .= 'Matrícula alterada com sucesso!';
                    Log::model()->saveAction('enrollment', $model->id, 'U', $model->studentFk->name . '|' . $model->classroomFk->name);
                    Yii::app()->user->setFlash($flash, $message);
                }
            }
        }

        $this->render(
            'update',
            [
                'model' => $model,
                'modelStudentIdentification' => $modelStudentIdentification,
                'classrooms' => $classrooms
            ]
        );
    }

    /**
     * Deletes a particular model.
     * If deletion is successful, the browser will be redirected to the 'admin' page.
     * @param integer $id the ID of the model to be deleted
     */
    public function actionDelete($id)
    {
        $model = $this->loadModel($id);
        if ($model->delete()) {
            Log::model()->saveAction('enrollment', $model->id, 'D', $model->studentFk->name . '|' . $model->classroomFk->name);
            Yii::app()->user->setFlash('success', Yii::t('default', 'A Matrícula de ' . $model->studentFk->name . ' foi excluída com sucesso!'));
            $this->redirect(['/student/student/index']);
        } else {
            throw new CHttpException(404, 'The requested page does not exist.');
        }
    }

    /**
     * Lists all models.
     */
    public function actionIndex()
    {
        $query = StudentEnrollment::model()->findAll();
        $model = new StudentEnrollment('search');
        $model->unsetAttributes();
        if (isset($_GET['StudentEnrollment'])) {
            $model->attributes = $_GET['StudentEnrollment'];
        }

        $school = Yii::app()->user->school;

        $criteria = new CDbCriteria();
        $criteria->compare('school_inep_id_fk', $school);
        $dataProvider = new CActiveDataProvider(
            'StudentEnrollment',
            [
                'criteria' => $criteria,
                'pagination' => [
                    'pageSize' => count($query),
                ],
            ]
        );

        $this->render(
            'index',
            [
                'dataProvider' => $dataProvider,
                'model' => $model
            ]
        );
    }

    /**
     * Returns the data model based on the primary key given in the GET variable.
     * If the data model is not found, an HTTP exception will be raised.
     * @param mixed $id the ID of the model to be loaded
     * @throws CHttpException
     */
    public function loadModel($id)
    {
        $parsedId = filter_var($id, FILTER_VALIDATE_INT);
        if ($parsedId === false || $parsedId <= 0) {
            throw new CHttpException(400, 'Matrícula inválida.');
        }

        $model = StudentEnrollment::model()->with('studentFk')->findByPk($parsedId);
        if ($model === null) {
            throw new CHttpException(404, 'The requested page does not exist.');
        }

        if (!TagUtils::isAdmin() && !TagUtils::isSuperuser()) {
            $userSchool = (string) Yii::app()->user->school;
            if ((string) $model->school_inep_id_fk !== $userSchool) {
                throw new CHttpException(404, 'The requested page does not exist.');
            }
        }

        return $model;
    }

    /**
     * Performs the AJAX validation.
     * @param CModel $model the model to be validated
     */
    protected function performAjaxValidation($model)
    {
        if (isset($_POST['ajax']) && $_POST['ajax'] === 'student-enrollment-form') {
            echo CActiveForm::validate($model);
            Yii::app()->end();
        }
    }
}
