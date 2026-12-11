<?php

class StudentIMCController extends Controller
{
    /**
     * @return array action filters
     */
    public function filters()
    {
        return [
            'accessControl', // perform access control for CRUD operations
            'postOnly + delete', // we only allow deletion via POST request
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
                'actions' => ['index', 'studentIndex', 'renderStudentTable', 'studentIMCReport'],
                'users' => ['@'],
                'expression' => 'TagUtils::checkAccess([TRole::SUPERUSER, TRole::ADMIN, TRole::MANAGER, TRole::READER, TRole::NUTRITIONIST, TRole::FOOD_SERVICE_WORKER])',
            ],
            [
                'allow',
                'actions' => ['create', 'update', 'delete'],
                'users' => ['@'],
                'expression' => 'TagUtils::checkAccess([TRole::SUPERUSER, TRole::ADMIN, TRole::MANAGER, TRole::NUTRITIONIST, TRole::FOOD_SERVICE_WORKER])',
            ],
            [
                'deny',
                'users' => ['*'],
            ],
        ];
    }

    /**
     * Carrega o estudante validando o id e o escopo da escola da sessao
     * (exceto para admin e superuser).
     *
     * @param mixed $studentId
     * @return StudentIdentification
     * @throws CHttpException 400 se o id e invalido; 404 se nao existe ou pertence a outra escola
     */
    private function loadScopedStudent($studentId)
    {
        $parsedId = filter_var($studentId, FILTER_VALIDATE_INT);
        if ($parsedId === false || $parsedId <= 0) {
            throw new CHttpException(400, 'Estudante inválido.');
        }

        $student = StudentIdentification::model()->findByPk($parsedId);
        if ($student === null) {
            throw new CHttpException(404, 'Estudante não encontrado.');
        }

        if (!TagUtils::isAdmin() && !TagUtils::isSuperuser()) {
            $userSchool = (string) Yii::app()->user->school;
            if ((string) $student->school_inep_id_fk !== $userSchool) {
                throw new CHttpException(404, 'Estudante não encontrado.');
            }
        }

        return $student;
    }

    /**
     * Creates a new model.
     * If creation is successful, the browser will be redirected to the 'index' page.
     */
    public function actionCreate($studentId)
    {
        $modelStudentIdentification = $this->loadScopedStudent($studentId);
        $studentId = $modelStudentIdentification->id;

        $model = new StudentIMC();
        $modelStudentDisorder = StudentDisorder::model()->findByAttributes(['student_fk' => $studentId]);

        if (!$modelStudentDisorder) {
            $modelStudentDisorder = new StudentDisorder();
            $modelStudentDisorder->student_fk = $studentId;
        }

        if (isset($_POST['StudentImc'], $_POST['StudentDisorder'], $_POST['StudentIdentification'])) {
            $model->attributes = $_POST['StudentImc'];
            $model->student_fk = $studentId;

            $classification = $this->getclassification($model, $modelStudentIdentification);

            $model->student_imc_classification_fk = $classification;

            $modelStudentDisorder->attributes = $_POST['StudentDisorder'];
            $modelStudentIdentification->attributes = $_POST['StudentIdentification'];

            if ($_POST['StudentIdentification']['deficiency_type_autism'] == 1) {
                $modelStudentIdentification->deficiency = 1;
            }
            $disorderHistory = new StudentDisorderHistory();
            $disorderHistory->student_fk = $studentId;
            $disorderHistory->student_disorder_fk = $modelStudentDisorder->id;
            $disorderHistory->attributes = $_POST['StudentDisorder'];

            $isValid = $model->validate();
            $isValid = $modelStudentDisorder->validate() && $isValid;
            $isValid = $modelStudentIdentification->validate() && $isValid;
            $isValid = $disorderHistory->validate() && $isValid;

            if ($isValid) {
                $transaction = Yii::app()->db->beginTransaction();
                try {
                    $model->save(false);
                    $modelStudentDisorder->save(false);
                    $modelStudentIdentification->save(false);
                    $disorderHistory->student_imc_fk = $model->id;
                    $disorderHistory->save(false);
                    $this->syncFoodAllergies($studentId, $modelStudentDisorder->food_allergies);

                    $transaction->commit();
                    Yii::app()->user->setFlash('success', Yii::t('default', 'Student IMC successfully created.'));
                    $this->redirect(['index', 'studentId' => $studentId]);
                } catch (Exception $e) {
                    $transaction->rollback();
                    Yii::log('Erro ao salvar IMC: ' . $e->getMessage(), CLogger::LEVEL_ERROR);
                    Yii::app()->user->setFlash('error', Yii::t('default', 'An error occurred while saving the data.'));
                }
            }
        }

        $this->render('create', [
            'model' => $model,
            'disorder' => $modelStudentDisorder,
            'studentIdentification' => $modelStudentIdentification,
            'foodAllergies' => $this->getFoodAllergies($studentId),
        ]);
    }

    private function getclassification($model, $studentIdentification)
    {
        Yii::import('ext.imc.IMC');
        $imc = new IMC();
        $birthDate = DateTime::createFromFormat('d/m/Y', $studentIdentification->birthday)
            ?: DateTime::createFromFormat('Y-m-d', $studentIdentification->birthday);
        $today = new DateTime();
        $age = $today->diff($birthDate)->y;
        $gender = $studentIdentification->sex == 1 ? 'masculino' : 'feminino';
        if ($age <= 18 && $age >= 5) {
            $classification = $imc->classificarIMCInfantil($model->IMC, $age, $gender);
        } else {
            $classification = $imc->imcSituation($model->IMC);
        }

        return $classification;
    }

    /**
     * Updates a particular model.
     * If update is successful, the browser will be redirected to the 'view' page.
     * @param integer $id the ID of the model to be updated
     */
    public function actionUpdate($id)
    {
        $model = $this->loadModel($id);
        $modelStudentIdentification = $this->loadScopedStudent($model->student_fk);
        $studentId = $modelStudentIdentification->id;

        $model->height = (int) $model->height;
        $model->weight = number_format((float) $model->weight, 2, '.', '');
        $model->IMC = number_format((float) $model->IMC, 2, '.', '');

        // Buscar ou criar os modelos relacionados
        $modelStudentDisorderHistory = StudentDisorderHistory::model()->findByAttributes(['student_fk' => $studentId, 'student_imc_fk' => $model->id]);
        if ($modelStudentDisorderHistory === null) {
            $modelStudentDisorderHistory = new StudentDisorderHistory();
            $modelStudentDisorderHistory->student_fk = $studentId;
            $modelStudentDisorderHistory->student_imc_fk = $model->id;
        }

        if (isset($_POST['StudentImc'])) {
            $createAt = $model->created_at;
            $model->attributes = $_POST['StudentImc'];
            $model->created_at = $createAt;

            $classification = $this->getclassification($model, $modelStudentIdentification);
            $model->student_imc_classification_fk = $classification;

            if (isset($_POST['StudentDisorderHistory'])) {
                $modelStudentDisorderHistory->attributes = $_POST['StudentDisorderHistory'];
            }

            if (isset($_POST['StudentIdentification'])) {
                $modelStudentIdentification->attributes = $_POST['StudentIdentification'];
                if ($_POST['StudentIdentification']['deficiency_type_autism'] == 1) {
                    $modelStudentIdentification->deficiency = 1;
                }
            }

            if ($model->save() && $modelStudentDisorderHistory->save() && $modelStudentIdentification->save()) {
                $this->syncFoodAllergies($studentId, $modelStudentDisorderHistory->food_allergies);
                $this->redirect(['index', 'studentId' => $studentId]);
            }
        }

        if ($model->created_at) {
            $model->created_at = date('d/m/Y', strtotime($model->created_at));
        }

        $this->render('update', [
            'model' => $model,
            'disorder' => $modelStudentDisorderHistory,
            'studentIdentification' => $modelStudentIdentification,
            'foodAllergies' => $this->getFoodAllergies($studentId),
        ]);
    }

    /**
     * Loads the current food allergy detail for a student.
     *
     * @param int $studentId
     * @return array{types: string[], other: string} selected allergy_type codes and the free-text "Outras" description.
     */
    private function getFoodAllergies($studentId): array
    {
        $allergies = StudentFoodAllergy::model()->findAllByAttributes(['student_fk' => $studentId]);

        $types = [];
        $other = '';
        foreach ($allergies as $allergy) {
            $types[] = $allergy->allergy_type;
            if ($allergy->allergy_type === StudentFoodAllergy::TYPE_OTHER) {
                $other = (string) $allergy->description;
            }
        }

        return ['types' => $types, 'other' => $other];
    }

    /**
     * Replaces the student's food allergy detail rows with the ones just submitted.
     *
     * @param int $studentId
     * @param bool $foodAllergiesEnabled whether the "Alergias Alimentares" checkbox was checked.
     */
    private function syncFoodAllergies($studentId, $foodAllergiesEnabled): void
    {
        StudentFoodAllergy::model()->deleteAll('student_fk = :student_fk', [':student_fk' => $studentId]);

        if (!$foodAllergiesEnabled) {
            return;
        }

        $postedTypes = Yii::app()->request->getPost('food_allergy_types', []);
        $otherDescription = trim((string) Yii::app()->request->getPost('food_allergy_other', ''));
        $validTypes = array_keys(StudentFoodAllergy::typeLabels());

        foreach (array_intersect($postedTypes, $validTypes) as $type) {
            if ($type === StudentFoodAllergy::TYPE_OTHER && $otherDescription === '') {
                continue;
            }

            $allergy = new StudentFoodAllergy();
            $allergy->student_fk = $studentId;
            $allergy->allergy_type = $type;
            $allergy->description = $type === StudentFoodAllergy::TYPE_OTHER ? $otherDescription : null;
            $allergy->save(false);
        }
    }

    /**
     * Deletes a particular model.
     * If deletion is successful, the browser will be redirected to the 'admin' page.
     * @param integer $id the ID of the model to be deleted
     */
    public function actionDelete($id)
    {
        $model = $this->loadModel($id);
        $student = $this->loadScopedStudent($model->student_fk);
        $studentId = $student->id;
        $model->delete();

        // if AJAX request (triggered by deletion via admin grid view), we should not redirect the browser
        if (!isset($_GET['ajax'])) {
            $this->redirect(['index', 'studentId' => $studentId]);
        }
    }

    /**
     * Lists all models.
     */
    public function actionIndex($studentId)
    {
        $student = $this->loadScopedStudent($studentId);
        $studentId = $student->id;

        $dataProvider = new CActiveDataProvider('StudentIMC', [
            'criteria' => [
                'condition' => 'student_fk = :student_fk',
                'params' => [':student_fk' => $studentId],
            ],
        ]);

        $highest = StudentIMC::model()->find([
            'condition' => 'student_fk = :student_fk',
            'params' => [':student_fk' => $studentId],
            'order' => 'imc DESC',
            'limit' => 1,
        ]);
        $lowest = StudentIMC::model()->find([
            'condition' => 'student_fk = :student_fk',
            'params' => [':student_fk' => $studentId],
            'order' => 'imc ASC',
            'limit' => 1,
        ]);
        $variationRate = null;
        if ($lowest != null && $highest != null && $lowest->IMC != 0) {
            $variationRate = number_format((($highest->IMC - $lowest->IMC) / $lowest->IMC) * 100, 2);
        }

        $this->render('index', [
            'dataProvider' => $dataProvider,
            'student' => $student,
            'highest' => $highest->IMC,
            'lowest' => $lowest->IMC,
            'variationRate' => $variationRate,
        ]);
    }

    public function actionStudentIndex()
    {
        $year = Yii::app()->user->year;
        $school = Yii::app()->user->school;

        $classrooms = Classroom::model()->findAll('school_year = :school_year and school_inep_fk = :school_inep_fk order by name', ['school_year' => $year, 'school_inep_fk' => $school]);

        $dataProvider = new CActiveDataProvider('StudentIdentification', [
            'criteria' => [
                'condition' => 'school_inep_id_fk = :school',
                'params' => [':school' => $school],
            ],
            'pagination' => false
        ]);
        $this->render('studentIndex', [
            'dataProvider' => $dataProvider,
            'classrooms' => $classrooms
        ]);
    }

    public function actionRenderStudentTable($classroomId = '')
    {
        $school = Yii::app()->user->school;
        if ($classroomId !== '' && $classroomId !== null) {
            $parsedClassroomId = filter_var($classroomId, FILTER_VALIDATE_INT);
            if ($parsedClassroomId === false || $parsedClassroomId <= 0) {
                throw new CHttpException(400, 'Turma inválida.');
            }
            $criteria = new CDbCriteria();
            $criteria->alias = 'si';
            $criteria->with = [
                'lastEnrollment.classroomFk'
            ];
            $criteria->together = true;
            $criteria->condition = 'classroomFk.id = :classroomId and si.school_inep_id_fk = :school';
            $criteria->params = [':classroomId' => $parsedClassroomId, ':school' => $school];

            $dataProvider = new CActiveDataProvider('StudentIdentification', [
                'criteria' => $criteria,
                'pagination' => false
            ]);
        } else {
            $dataProvider = new CActiveDataProvider('StudentIdentification', [
                'criteria' => [
                    'condition' => 'school_inep_id_fk = :school',
                    'params' => [':school' => $school],
                ],
                'pagination' => false
            ]);
        }

        $this->renderPartial('_studentTable', [
            'dataProvider' => $dataProvider,
        ]);
    }

    public function actionStudentIMCReport($studentId)
    {
        $student = $this->loadScopedStudent($studentId);
        $studentICM = StudentIMC::model()->findAllByAttributes(['student_fk' => $student->id]);

        $this->render('studentIMCReport', [
            'studentICM' => $studentICM,
        ]);
    }

    /**
     * Returns the data model based on the primary key given in the GET variable.
     * If the data model is not found, an HTTP exception will be raised.
     * @param mixed $id the ID of the model to be loaded
     * @return StudentIMC the loaded model
     * @throws CHttpException
     */
    public function loadModel($id)
    {
        $parsedId = filter_var($id, FILTER_VALIDATE_INT);
        if ($parsedId === false || $parsedId <= 0) {
            throw new CHttpException(400, 'Registro inválido.');
        }

        $model = StudentIMC::model()->findByPk($parsedId);
        if ($model === null) {
            throw new CHttpException(404, 'The requested page does not exist.');
        }
        return $model;
    }

    /**
     * Performs the AJAX validation.
     * @param StudentIMC $model the model to be validated
     */
    protected function performAjaxValidation($model)
    {
        if (isset($_POST['ajax']) && $_POST['ajax'] === 'student-imc-form') {
            echo CActiveForm::validate($model);
            Yii::app()->end();
        }
    }
}
