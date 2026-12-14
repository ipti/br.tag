<?php

use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;
use Tag\Shared\Infrastructure\Yii\YiiTransactionManager;
use Tag\Student\Application\Health\DeleteStudentImcInput;
use Tag\Student\Application\Health\DeleteStudentImcService;
use Tag\Student\Application\Health\GetStudentImcSummaryInput;
use Tag\Student\Application\Health\GetStudentImcSummaryService;
use Tag\Student\Application\Health\RecordStudentImcInput;
use Tag\Student\Application\Health\RecordStudentImcService;
use Tag\Student\Application\Health\UpdateStudentImcInput;
use Tag\Student\Application\Health\UpdateStudentImcService;
use Tag\Student\Infrastructure\Yii\Health\StudentHealthRepository;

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

        Yii::import('application.modules.student.models.StudentIMC', true);
        $model = new StudentImc();
        $modelStudentDisorder = StudentDisorder::model()->findByAttributes(['student_fk' => $studentId]);

        if (!$modelStudentDisorder) {
            $modelStudentDisorder = new StudentDisorder();
            $modelStudentDisorder->student_fk = $studentId;
        }

        if (
            isset($_POST['StudentImc'], $_POST['StudentDisorder'], $_POST['StudentIdentification'])
            && is_array($_POST['StudentImc'])
            && is_array($_POST['StudentDisorder'])
            && is_array($_POST['StudentIdentification'])
        ) {
            $rawAllergyTypes = Yii::app()->request->getPost('food_allergy_types', []);
            $allergyTypes = is_array($rawAllergyTypes) ? $rawAllergyTypes : [];
            $allergyOther = (string) Yii::app()->request->getPost('food_allergy_other', '');

            try {
                $input = RecordStudentImcInput::fromRaw(
                    rawStudentId: $studentId,
                    imcAttributes: $_POST['StudentImc'],
                    disorderAttributes: $_POST['StudentDisorder'],
                    identificationAttributes: $_POST['StudentIdentification'],
                    rawAllergyTypes: $allergyTypes,
                    foodAllergyOther: $allergyOther,
                    today: date('Y-m-d'),
                );
                $service = $this->resolveService(
                    RecordStudentImcService::class,
                    static fn (): RecordStudentImcService => new RecordStudentImcService(
                        new StudentHealthRepository(),
                        new YiiTransactionManager()
                    )
                );
                $result = $service->handle($input, $this->resolveUserContext());
            } catch (ValidationFailedException $e) {
                throw new CHttpException(400, $e->getMessage());
            } catch (NotFoundException $e) {
                throw new CHttpException(404, $e->getMessage());
            }

            if ($result->created) {
                if ($result->flashType !== null && $result->flashMessage !== null) {
                    Yii::app()->user->setFlash($result->flashType, Yii::t('default', $result->flashMessage));
                }
                $this->redirect(['index', 'studentId' => $result->studentId]);
            }

            if ($result->logError !== null) {
                Yii::log($result->logError, CLogger::LEVEL_ERROR);
            }
            if ($result->flashType !== null && $result->flashMessage !== null) {
                Yii::app()->user->setFlash($result->flashType, Yii::t('default', $result->flashMessage));
            }

            $model->attributes = $input->imcAttributes;
            $modelStudentDisorder->attributes = $input->disorderAttributes;
            $modelStudentIdentification->attributes = $input->identificationAttributes;
            $model->addErrors($result->errors->imc);
            $modelStudentDisorder->addErrors($result->errors->disorder);
            $modelStudentIdentification->addErrors($result->errors->identification);
        }

        $this->render('create', [
            'model' => $model,
            'disorder' => $modelStudentDisorder,
            'studentIdentification' => $modelStudentIdentification,
            'foodAllergies' => $this->getFoodAllergies($studentId),
        ]);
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

        $modelStudentDisorderHistory = StudentDisorderHistory::model()->findByAttributes(['student_fk' => $studentId, 'student_imc_fk' => $model->id]);
        if ($modelStudentDisorderHistory === null) {
            $modelStudentDisorderHistory = new StudentDisorderHistory();
            $modelStudentDisorderHistory->student_fk = $studentId;
            $modelStudentDisorderHistory->student_imc_fk = $model->id;
        }

        if (isset($_POST['StudentImc']) && is_array($_POST['StudentImc'])) {
            $disorderHistoryPayload = isset($_POST['StudentDisorderHistory']) && is_array($_POST['StudentDisorderHistory'])
                ? $_POST['StudentDisorderHistory']
                : null;
            $identificationPayload = isset($_POST['StudentIdentification']) && is_array($_POST['StudentIdentification'])
                ? $_POST['StudentIdentification']
                : null;
            $rawAllergyTypes = Yii::app()->request->getPost('food_allergy_types', []);
            $allergyTypes = is_array($rawAllergyTypes) ? $rawAllergyTypes : [];
            $allergyOther = (string) Yii::app()->request->getPost('food_allergy_other', '');

            try {
                $input = UpdateStudentImcInput::fromRaw(
                    rawImcId: $id,
                    imcAttributes: $_POST['StudentImc'],
                    disorderHistoryAttributes: $disorderHistoryPayload,
                    identificationAttributes: $identificationPayload,
                    rawAllergyTypes: $allergyTypes,
                    foodAllergyOther: $allergyOther,
                    today: date('Y-m-d'),
                );
                $service = $this->resolveService(
                    UpdateStudentImcService::class,
                    static fn (): UpdateStudentImcService => new UpdateStudentImcService(
                        new StudentHealthRepository(),
                        new YiiTransactionManager()
                    )
                );
                $result = $service->handle($input, $this->resolveUserContext());
            } catch (ValidationFailedException $e) {
                throw new CHttpException(400, $e->getMessage());
            } catch (NotFoundException $e) {
                throw new CHttpException(404, $e->getMessage());
            }

            if ($result->updated) {
                $this->redirect(['index', 'studentId' => $result->studentId]);
            }

            $model->attributes = $input->imcAttributes;
            if ($disorderHistoryPayload !== null) {
                $modelStudentDisorderHistory->attributes = $disorderHistoryPayload;
            }
            if ($identificationPayload !== null) {
                $modelStudentIdentification->attributes = $identificationPayload;
            }
            $model->addErrors($result->errors->imc);
            $modelStudentDisorderHistory->addErrors($result->errors->disorderHistory);
            $modelStudentIdentification->addErrors($result->errors->identification);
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
     * Deletes a particular model.
     * If deletion is successful, the browser will be redirected to the 'admin' page.
     * @param integer $id the ID of the model to be deleted
     */
    public function actionDelete($id)
    {
        try {
            $input = DeleteStudentImcInput::fromRaw($id);
            $service = $this->resolveService(
                DeleteStudentImcService::class,
                static fn (): DeleteStudentImcService => new DeleteStudentImcService(
                    new StudentHealthRepository()
                )
            );
            $result = $service->handle($input, $this->resolveUserContext());
        } catch (ValidationFailedException $e) {
            throw new CHttpException(400, $e->getMessage());
        } catch (NotFoundException $e) {
            throw new CHttpException(404, $e->getMessage());
        }

        // if AJAX request (triggered by deletion via admin grid view), we should not redirect the browser
        if (!isset($_GET['ajax'])) {
            $this->redirect(['index', 'studentId' => $result->studentId]);
        }
    }

    /**
     * Lists all models.
     */
    public function actionIndex($studentId)
    {
        $student = $this->loadScopedStudent($studentId);
        $studentId = $student->id;

        Yii::import('application.modules.student.models.StudentIMC', true);
        $dataProvider = new CActiveDataProvider('StudentIMC', [
            'criteria' => [
                'condition' => 'student_fk = :student_fk',
                'params' => [':student_fk' => $studentId],
            ],
        ]);

        try {
            $service = $this->resolveService(
                GetStudentImcSummaryService::class,
                static fn (): GetStudentImcSummaryService => new GetStudentImcSummaryService(
                    new StudentHealthRepository()
                )
            );
            $summaryResult = $service->handle(
                GetStudentImcSummaryInput::fromRaw($studentId),
                $this->resolveUserContext()
            );
        } catch (ValidationFailedException $e) {
            throw new CHttpException(400, $e->getMessage());
        } catch (NotFoundException $e) {
            throw new CHttpException(404, $e->getMessage());
        }

        $this->render('index', [
            'dataProvider' => $dataProvider,
            'student' => $student,
            'highest' => $summaryResult->summary->highest,
            'lowest' => $summaryResult->summary->lowest,
            'variationRate' => $summaryResult->summary->variationRate,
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

    /**
     * @template T of object
     * @param class-string<T> $class
     * @param callable(): T   $fallback
     * @return T
     */
    private function resolveService(string $class, callable $fallback): object
    {
        if (Yii::app()->getComponent('container') instanceof ContainerComponent) {
            return $this->service($class);
        }

        return $fallback();
    }

    private function resolveUserContext(): UserContext
    {
        if (Yii::app()->getComponent('container') instanceof ContainerComponent) {
            return $this->userContext();
        }

        $roles = [];
        if (TagUtils::isAdmin()) {
            $roles[] = 'admin';
        }
        if (TagUtils::isSuperuser()) {
            $roles[] = 'superuser';
        }

        $userId = isset(Yii::app()->user->loginInfos->id) ? (int) Yii::app()->user->loginInfos->id : 0;
        $school = isset(Yii::app()->user->school) ? (string) Yii::app()->user->school : null;
        $year = isset(Yii::app()->user->year) ? (int) Yii::app()->user->year : null;

        return new UserContext(
            userId: $userId,
            isMachine: false,
            school: $school,
            year: $year,
            roles: $roles,
            scopes: []
        );
    }
}
