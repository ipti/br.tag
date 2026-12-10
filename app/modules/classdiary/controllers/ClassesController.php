<?php

set_time_limit(0);
Yii::import('application.modules.timesheet.models.TimesheetCurricularMatrix', true);
Yii::import('application.modules.timesheet.models.TimesheetInstructor', true);
Yii::import('application.modules.timesheet.models.InstructorSchool', true);
Yii::import('application.modules.timesheet.models.Unavailability', true);

use Tag\ClassDiary\Application\AuthorizeClassroomAccessInput;
use Tag\ClassDiary\Application\AuthorizeClassroomAccessService;
use Tag\ClassDiary\Application\GetFrequencyInput;
use Tag\ClassDiary\Application\GetFrequencyService;
use Tag\ClassDiary\Application\GetMonthClassContentsInput;
use Tag\ClassDiary\Application\GetMonthClassContentsService;
use Tag\ClassDiary\Application\LegacyClassContentsPresenter;
use Tag\ClassDiary\Application\LegacyFrequencyPresenter;
use Tag\ClassDiary\Application\SaveClassContentsInput;
use Tag\ClassDiary\Application\SaveClassContentsService;
use Tag\ClassDiary\Application\SaveFrequencyInput;
use Tag\ClassDiary\Application\SaveFrequencyService;
use Tag\ClassDiary\Application\SaveJustificationInput;
use Tag\ClassDiary\Application\SaveJustificationService;
use Tag\ClassDiary\Domain\EnrollmentWindow;
use Tag\ClassDiary\Domain\FaultEligibilityPolicy;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Shared\Http\ExceptionMapper;

define('SCHOOL_YEAR_FILTER', 'school_year = :school_year and school_inep_fk = :school_inep_fk order by name');
define('INSTRUCTOR_TEACHING_JOIN', ' join instructor_teaching_data on instructor_teaching_data.classroom_id_fk = c.id ');
define('INSTRUCTOR_IDENTIFICATION_JOIN', ' join instructor_identification on instructor_teaching_data.instructor_fk = instructor_identification.id ');
define('INSTRUCTOR_FILTER', 'c.school_year = :school_year and c.school_inep_fk = :school_inep_fk and instructor_identification.users_fk = :users_fk');
define('SCHOOL_YEAR', ':school_year');
define('SCHOOL_INEP_FK', ':school_inep_fk');
define('MODALITY_FK', ':modality_fk');
define('DISCIPLINE_FK', ':discipline_fk');
define('USERS_FK', ':users_fk');
define('YEAR', ':year');
define('CLASSROOM', ':classroom');
define('MONTH', ':month');
define('GROUP_ORDER_BY_DAY', ' group by day order by day, schedule');
define('SCHEDULE_STUDENT_FILTER', 'schedule_fk = :schedule_fk and student_fk = :student_fk');

class ClassesController extends Controller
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
            // frequency, classContents, getFrequency: SUPERUSER, ADMIN, MANAGER, INSTRUCTOR, READER
            [
                'allow',
                'actions' => ['frequency', 'classContents', 'getFrequency'],
                'users' => ['@'],
                'expression' => 'TagUtils::checkAccess([TRole::SUPERUSER, TRole::ADMIN, TRole::MANAGER, TRole::INSTRUCTOR, TRole::READER])',
            ],
            // validateClassContents: SUPERUSER, COORDINATOR
            [
                'allow',
                'actions' => ['validateClassContents'],
                'users' => ['@'],
                'expression' => 'TagUtils::checkAccess([TRole::SUPERUSER, TRole::COORDINATOR])',
            ],
            // getClassContents, getMonthsAndDisciplines, getDisciplines: todos os perfis autenticados
            [
                'allow',
                'actions' => ['getClassContents', 'getMonthsAndDisciplines', 'getDisciplines'],
                'users' => ['@'],
                'expression' => 'TagUtils::checkAccess([TRole::SUPERUSER, TRole::ADMIN, TRole::MANAGER, TRole::COORDINATOR, TRole::INSTRUCTOR, TRole::READER])',
            ],
            // saveFrequency, saveFrequencies, saveJustification, saveJustifications, saveClassContents: SUPERUSER, ADMIN, MANAGER, INSTRUCTOR
            [
                'allow',
                'actions' => ['saveFrequency', 'saveFrequencies', 'saveJustification', 'saveJustifications', 'saveClassContents'],
                'users' => ['@'],
                'expression' => 'TagUtils::checkAccess([TRole::SUPERUSER, TRole::ADMIN, TRole::MANAGER, TRole::INSTRUCTOR])',
            ],
            [
                'deny',
                'users' => ['*'],
            ],
        ];
    }

    /**
     * Autoriza o acesso à turma via AuthorizeClassroomAccessService.
     * Lança CHttpException se o usuário não pode acessar a turma.
     *
     * @param mixed $classroomId id da turma (int ou string numérica)
     * @throws CHttpException 400 se o id é inválido, 403 se negado, 404 se não encontrada
     */
    private function authorizeClassroom($classroomId)
    {
        try {
            $service = $this->service(AuthorizeClassroomAccessService::class);
            $input = AuthorizeClassroomAccessInput::fromMixed($classroomId);
            $service->handle($input, $this->userContext());
        } catch (ValidationFailedException $e) {
            throw new CHttpException(400, $e->getMessage());
        } catch (AccessDeniedException $e) {
            throw new CHttpException(403, $e->getMessage());
        } catch (NotFoundException $e) {
            throw new CHttpException(404, $e->getMessage());
        }
    }

    /**
     * Displays the Class Contents
     */
    public function actionClassContents()
    {
        if (Yii::app()->getAuthManager()->checkAccess('instructor', Yii::app()->user->loginInfos->id)) {
            $criteria = new CDbCriteria();
            $criteria->alias = 'c';
            $criteria->join = ''
                . INSTRUCTOR_TEACHING_JOIN
                . INSTRUCTOR_IDENTIFICATION_JOIN;
            $criteria->condition = INSTRUCTOR_FILTER;
            $criteria->order = 'name';
            $criteria->params = [
                SCHOOL_YEAR => Yii::app()->user->year,
                SCHOOL_INEP_FK => Yii::app()->user->school,
                USERS_FK => Yii::app()->user->loginInfos->id
            ];

            $classrooms = Classroom::model()->findAll($criteria);
        } else {
            $classrooms = Classroom::model()->findAll(
                SCHOOL_YEAR_FILTER,
                [
                    'school_year' => Yii::app()->user->year,
                    'school_inep_fk' => Yii::app()->user->school
                ]
            );
        }
        $this->render(
            'classContents',
            [
                'classrooms' => $classrooms
            ]
        );
    }

    public function actionValidateClassContents()
    {
        if (Yii::app()->getAuthManager()->checkAccess('instructor', Yii::app()->user->loginInfos->id)) {
            $criteria = new CDbCriteria();
            $criteria->alias = 'c';
            $criteria->join = ''
                . INSTRUCTOR_TEACHING_JOIN
                . INSTRUCTOR_IDENTIFICATION_JOIN;
            $criteria->condition = INSTRUCTOR_FILTER;
            $criteria->order = 'name';
            $criteria->params = [
                SCHOOL_YEAR => Yii::app()->user->year,
                SCHOOL_INEP_FK => Yii::app()->user->school,
                USERS_FK => Yii::app()->user->loginInfos->id
            ];

            $classrooms = Classroom::model()->findAll($criteria);
        } else {
            $classrooms = Classroom::model()->findAll(
                SCHOOL_YEAR_FILTER,
                [
                    'school_year' => Yii::app()->user->year,
                    'school_inep_fk' => Yii::app()->user->school
                ]
            );
        }
        $this->render(
            'validateClassContents',
            [
                'classrooms' => $classrooms
            ]
        );
    }

    /**
     * Get all classes by classroom, discipline and month
     */
    public function actionGetClassContents()
    {
        $classroomId = Yii::app()->request->getPost('classroom');
        $this->authorizeClassroom($classroomId);
        $result = $this->service(GetMonthClassContentsService::class)->handle(
            GetMonthClassContentsInput::fromArray($_POST),
            $this->userContext(),
        );
        $payload = $this->service(LegacyClassContentsPresenter::class)->toMonthArray($result);
        echo json_encode($payload); // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
    }

    /**
     * Save the contents for each class.
     */
    public function actionSaveClassContents()
    {
        $this->authorizeClassroom($_POST['classroom'] ?? null);
        $this->service(SaveClassContentsService::class)->handle(
            SaveClassContentsInput::fromMonthRequest($_POST),
            $this->userContext(),
        );
    }

    ////////////
    //FREQUÊNCIA
    ////////////

    /**
     * Open the Frequency View.
     */
    public function actionFrequency()
    {
        if (Yii::app()->getAuthManager()->checkAccess('instructor', Yii::app()->user->loginInfos->id)) {
            $criteria = new CDbCriteria();
            $criteria->alias = 'c';
            $criteria->join = ''
                . INSTRUCTOR_TEACHING_JOIN
                . INSTRUCTOR_IDENTIFICATION_JOIN;
            $criteria->condition = INSTRUCTOR_FILTER;
            $criteria->order = 'name';
            $criteria->params = [SCHOOL_YEAR => Yii::app()->user->year, SCHOOL_INEP_FK => Yii::app()->user->school, USERS_FK => Yii::app()->user->loginInfos->id];
            $classrooms = Classroom::model()->findAll($criteria);
            $this->render(
                'frequencyInstructor',
                [
                    'classrooms' => $classrooms
                ]
            );
        } else {
            $classrooms = Classroom::model()->findAll(SCHOOL_YEAR_FILTER, ['school_year' => Yii::app()->user->year, 'school_inep_fk' => Yii::app()->user->school]);
            $this->render(
                'frequency',
                [
                    'classrooms' => $classrooms
                ]
            );
        }
    }

    /**
     * Get all frequency by classroom, discipline and month
     */
    public function actionGetFrequency()
    {
        $this->authorizeClassroom($_POST['classroom'] ?? null);
        try {
            $result = $this->service(GetFrequencyService::class)->handle(
                GetFrequencyInput::forMonth($_POST),
                $this->userContext(),
            );
            $payload = $this->service(LegacyFrequencyPresenter::class)->toMonthArray($result);
            echo json_encode($payload); // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
        } catch (\Throwable $e) {
            $error = $this->service(ExceptionMapper::class)->map($e);
            $this->renderJson($error->body, $error->status);
        }
    }

    public function actionSaveFrequencies()
    {
        $this->authorizeClassroom($_POST['classroomId'] ?? null);
        try {
            $this->service(SaveFrequencyService::class)->handle(
                SaveFrequencyInput::fromClassesRequest($_POST, true),
                $this->userContext(),
            );
        } catch (\Throwable $e) {
            $error = $this->service(ExceptionMapper::class)->map($e);
            $this->renderJson($error->body, $error->status);
        }
    }

    /**
     * Save the frequency for each student and class.
     */
    public function actionSaveFrequency()
    {
        $this->authorizeClassroom($_POST['classroomId'] ?? null);
        try {
            $this->service(SaveFrequencyService::class)->handle(
                SaveFrequencyInput::fromClassesRequest($_POST, false),
                $this->userContext(),
            );
        } catch (\Throwable $e) {
            $error = $this->service(ExceptionMapper::class)->map($e);
            $this->renderJson($error->body, $error->status);
        }
    }

    public function verifyStatusEnrollment($enrollment, $schedule)
    {
        $classDate = (new \DateTimeImmutable())
            ->setDate((int) $schedule->year, (int) $schedule->month, (int) $schedule->day)
            ->setTime(0, 0);

        $window = EnrollmentWindow::fromRaw(
            $enrollment->status,
            $enrollment->enrollment_date,
            $enrollment->transfer_date,
            $enrollment->school_readmission_date,
            $enrollment->class_transfer_date,
        );

        return $this->service(FaultEligibilityPolicy::class)->isEligible($window, $classDate, true);
    }

    public function actionSaveJustifications()
    {
        $this->authorizeClassroom($_POST['classroomId'] ?? null);
        $this->service(SaveJustificationService::class)->handle(
            SaveJustificationInput::fromClassesRequest($_POST, true),
            $this->userContext(),
        );
    }

    public function actionSaveJustification()
    {
        $this->authorizeClassroom($_POST['classroomId'] ?? null);
        $this->service(SaveJustificationService::class)->handle(
            SaveJustificationInput::fromClassesRequest($_POST, false),
            $this->userContext(),
        );
    }

    /**
     * Get all months and disciplines by classroom
     */
    public function actionGetMonthsAndDisciplines()
    {
        $this->authorizeClassroom($_POST['classroom']);
        $result = [];
        $classroom = Classroom::model()->findByPk($_POST['classroom']);
        $isMinor = $classroom->checkIsStageMinorEducation();
        if ($classroom->calendar_fk != null) {
            $result['months'] = [];
            $calendar = $classroom->calendarFk;
            $begin = new Datetime($calendar->start_date);
            $begin->modify('first day of this month');
            $end = new Datetime($calendar->end_date);
            $end->modify('first day of next month');
            $interval = DateInterval::createFromDateString('1 month');
            $period = new DatePeriod($begin, $interval, $end);
            $meses = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
            foreach ($period as $date) {
                array_push($result['months'], ['id' => $date->format('Y') . '-' . $date->format('n'), 'name' => $meses[$date->format('n') - 1] . '/' . $date->format('Y')]);
            }

            $result['disciplines'] = [];
            if ($isMinor === false) {
                if (Yii::app()->getAuthManager()->checkAccess('instructor', Yii::app()->user->loginInfos->id)) {
                    $disciplines = Yii::app()->db->createCommand(
                        'select ed.id, ed.name from teaching_matrixes tm
                join instructor_teaching_data itd on itd.id = tm.teaching_data_fk
                join instructor_identification ii on ii.id = itd.instructor_fk
                join curricular_matrix cm on cm.id = tm.curricular_matrix_fk
                join edcenso_discipline ed on ed.id = cm.discipline_fk
                where ii.users_fk = :userid and itd.classroom_id_fk = :crid order by ed.name'
                    )->bindParam(':userid', Yii::app()->user->loginInfos->id)->bindParam(':crid', $classroom->id)->queryAll();
                } else {
                    $disciplines = Yii::app()->db->createCommand('select ed.id, ed.name from curricular_matrix join edcenso_discipline ed on ed.id = curricular_matrix.discipline_fk where stage_fk = :stage_fk and school_year = :year order by ed.name')->bindParam(':stage_fk', $classroom->edcenso_stage_vs_modality_fk)->bindParam(YEAR, Yii::app()->user->year)->queryAll();
                }
                foreach ($disciplines as $discipline) {
                    array_push($result['disciplines'], ['id' => $discipline['id'], 'name' => $discipline['name']]);
                }
            }

            $result['valid'] = true;
        } else {
            $result = ['valid' => false, 'error' => 'A Turma está sem Calendário Escolar vinculado.'];
        }
        $result['isMinor'] = $isMinor;
        echo json_encode($result); // nosemgrep
    }

    /**
     * Get all disciplines by classroom
     */
    public function actionGetDisciplines()
    {
        $this->authorizeClassroom($_POST['classroom']);
        $classroom = Classroom::model()->findByPk($_POST['classroom']);
        $disciplinesLabels = ClassroomHelper::classroomDisciplineLabelArray();
        if (Yii::app()->getAuthManager()->checkAccess('instructor', Yii::app()->user->loginInfos->id)) {
            $disciplines = Yii::app()->db->createCommand(
                'select ed.id from teaching_matrixes tm
                join instructor_teaching_data itd on itd.id = tm.teaching_data_fk
                join instructor_identification ii on ii.id = itd.instructor_fk
                join curricular_matrix cm on cm.id = tm.curricular_matrix_fk
                join edcenso_discipline ed on ed.id = cm.discipline_fk
                where ii.users_fk = :userid and itd.classroom_id_fk = :crid order by ed.name'
            )
                ->bindParam(':userid', Yii::app()->user->loginInfos->id)->bindParam(':crid', $classroom->id)->queryAll();
            echo CHtml::tag('option', ['value' => ''], CHtml::encode('Selecione o componente curricular/eixo'), true);
            foreach ($disciplines as $discipline) {
                echo htmlspecialchars(CHtml::tag('option', ['value' => $discipline['id']], CHtml::encode($disciplinesLabels[$discipline['id']]), true));
            }
        } else {
            echo CHtml::tag('option', ['value' => ''], CHtml::encode('Selecione o componente curricular/eixo'), true);
            $classr = Yii::app()->db->createCommand('select curricular_matrix.discipline_fk from curricular_matrix join edcenso_discipline ed on ed.id = curricular_matrix.discipline_fk where stage_fk = :stage_fk and school_year = :year order by ed.name')->bindParam(':stage_fk', $classroom->edcenso_stage_vs_modality_fk)->bindParam(YEAR, Yii::app()->user->year)->queryAll();
            foreach ($classr as $discipline) {
                if (isset($discipline['discipline_fk'])) {
                    echo htmlspecialchars(CHtml::tag('option', ['value' => $discipline['discipline_fk']], CHtml::encode($disciplinesLabels[$discipline['discipline_fk']]), true));
                }
            }
        }
    }
}
