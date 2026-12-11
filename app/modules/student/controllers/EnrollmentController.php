<?php

use Tag\Shared\Auth\UserContext;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Shared\Infrastructure\Yii\ContainerComponent;
use Tag\Student\Application\Enrollment\CheckEnrollmentDeletionInput;
use Tag\Student\Application\Enrollment\CheckEnrollmentDeletionService;
use Tag\Student\Application\Enrollment\DeleteEnrollmentInput;
use Tag\Student\Application\Enrollment\DeleteEnrollmentService;
use Tag\Student\Application\Enrollment\RegisterEnrollmentInput;
use Tag\Student\Application\Enrollment\RegisterEnrollmentService;
use Tag\Student\Domain\Enrollment\EnrollmentDeletionPolicy;
use Tag\Student\Infrastructure\Yii\Enrollment\EnrollmentRepository;
use Tag\Student\Infrastructure\Yii\StudentAuditLog;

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
        try {
            $service = $this->resolveService(
                CheckEnrollmentDeletionService::class,
                static fn (): CheckEnrollmentDeletionService => new CheckEnrollmentDeletionService(
                    new EnrollmentRepository(),
                    new EnrollmentDeletionPolicy()
                )
            );
            $result = $service->handle(
                CheckEnrollmentDeletionInput::fromRaw($enrollmentId),
                $this->resolveUserContext()
            );
            echo json_encode($result->toLegacyPayload());
        } catch (ValidationFailedException $e) {
            throw new CHttpException(400, $e->getMessage());
        } catch (NotFoundException $e) {
            throw new CHttpException(404, $e->getMessage());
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

        if (isset($_POST['StudentEnrollment']) && is_array($_POST['StudentEnrollment'])) {
            $model->attributes = $_POST['StudentEnrollment'];
            try {
                $service = $this->resolveService(
                    RegisterEnrollmentService::class,
                    static fn (): RegisterEnrollmentService => new RegisterEnrollmentService(
                        new EnrollmentRepository(),
                        new StudentAuditLog()
                    )
                );
                $result = $service->handle(
                    RegisterEnrollmentInput::fromArray($_POST['StudentEnrollment']),
                    $this->resolveUserContext()
                );
            } catch (ValidationFailedException $e) {
                throw new CHttpException(400, $e->getMessage());
            } catch (NotFoundException $e) {
                throw new CHttpException(404, $e->getMessage());
            }

            if ($result->created) {
                Yii::app()->user->setFlash('success', Yii::t('default', 'Aluno matriculado com sucesso!'));
                $this->redirect(['index']);
            }

            $model->addErrors($result->errors);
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
        try {
            $service = $this->resolveService(
                DeleteEnrollmentService::class,
                static fn (): DeleteEnrollmentService => new DeleteEnrollmentService(
                    new EnrollmentRepository(),
                    new StudentAuditLog()
                )
            );
            $result = $service->handle(
                DeleteEnrollmentInput::fromRaw($id),
                $this->resolveUserContext()
            );
        } catch (ValidationFailedException $e) {
            throw new CHttpException(400, $e->getMessage());
        } catch (NotFoundException $e) {
            throw new CHttpException(404, $e->getMessage());
        }

        if ($result->deleted) {
            Yii::app()->user->setFlash('success', Yii::t('default', 'A Matrícula de ' . $result->enrollment->studentName . ' foi excluída com sucesso!'));
            $this->redirect(['/student/student/index']);
        } else {
            throw new CHttpException(404, 'The requested page does not exist.');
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
