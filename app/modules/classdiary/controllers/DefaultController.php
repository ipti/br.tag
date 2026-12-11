<?php

Yii::import('application.modules.classdiary.usecases.*');
Yii::import('application.components.auth.*');

use Tag\ClassDiary\Application\AuthorizeClassroomAccessInput;
use Tag\ClassDiary\Application\AuthorizeClassroomAccessService;
use Tag\ClassDiary\Application\GetCourseClassesService;
use Tag\ClassDiary\Application\GetDayClassContentsInput;
use Tag\ClassDiary\Application\GetDayClassContentsService;
use Tag\ClassDiary\Application\GetStudentDiaryInput;
use Tag\ClassDiary\Application\GetStudentDiaryService;
use Tag\ClassDiary\Application\LegacyClassContentsPresenter;
use Tag\ClassDiary\Application\LegacyNavigationPresenter;
use Tag\ClassDiary\Application\ListCalendarMonthsInput;
use Tag\ClassDiary\Application\ListCalendarMonthsService;
use Tag\ClassDiary\Application\ListClassDaysInput;
use Tag\ClassDiary\Application\ListClassDaysService;
use Tag\ClassDiary\Application\ListCourseAbilitiesService;
use Tag\ClassDiary\Application\ListCoursePlansService;
use Tag\ClassDiary\Application\ListDiaryClassroomsInput;
use Tag\ClassDiary\Application\ListDiaryClassroomsService;
use Tag\ClassDiary\Application\SaveClassContentsInput;
use Tag\ClassDiary\Application\SaveClassContentsService;
use Tag\ClassDiary\Application\SaveFrequencyInput;
use Tag\ClassDiary\Application\SaveFrequencyService;
use Tag\ClassDiary\Application\SaveJustificationInput;
use Tag\ClassDiary\Application\SaveJustificationService;
use Tag\ClassDiary\Application\SaveStudentObservationInput;
use Tag\ClassDiary\Application\SaveStudentObservationService;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;
use Tag\Shared\Http\ExceptionMapper;

class DefaultController extends Controller
{
    public $features = [TTask::TASK_DIARY_RECORD];

    public function filters()
    {
        return [
            'accessControl', // perform access control for CRUD operations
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
                    'getClassrooms',
                    'classDiary',
                    'classDays',
                    'getMonths',
                    'getDates',
                    'getClassesContents',
                    'saveClassContents',
                    'renderAccordion',
                    'renderFrequencyElementMobile',
                    'renderFrequencyElementDesktop',
                    'saveFresquency',
                    'studentClassDiary',
                ],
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
     * Autoriza o acesso ao plano de curso do próprio professor na escola da sessão.
     *
     * @param mixed $coursePlanId id do plano de curso
     * @throws CHttpException 400 se o id é inválido, 404 se não encontrado, 403 se pertence a outro usuário ou outra escola
     */
    private function authorizeCoursePlan($coursePlanId)
    {
        $filteredId = filter_var($coursePlanId, FILTER_VALIDATE_INT);
        if ($filteredId === false || $filteredId <= 0) {
            throw new CHttpException(400, 'Plano de curso inválido.');
        }

        $coursePlan = CoursePlan::model()->findByPk($filteredId);
        if ($coursePlan === null) {
            throw new CHttpException(404, 'Plano de curso não encontrado.');
        }

        $userContext = $this->userContext();
        $isOwner = (int) $coursePlan->users_fk === $userContext->userId;
        $isSameSchool = $userContext->school !== null
            && (string) $coursePlan->school_inep_fk === $userContext->school;
        if (!$isOwner || !$isSameSchool) {
            throw new CHttpException(403, 'Acesso negado ao plano de curso.');
        }
    }

    public function actionIndex()
    {
        $this->render('index');
    }

    public function actionGetClassrooms()
    {
        $discipline = $_POST['discipline'] ?? null;
        $classrooms = $this->service(ListDiaryClassroomsService::class)
            ->handle(
                ListDiaryClassroomsInput::forHome(is_string($discipline) ? $discipline : null),
                $this->userContext(),
            )
            ->toHomeArray();
        echo json_encode($classrooms, JSON_OBJECT_AS_ARRAY | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
    }

    public function actionClassDiary($disciplineName, $classroomName, $date, $disciplineFk, $stageFk)
    {
        $disciplineId = is_numeric($disciplineFk) ? (int) $disciplineFk : null;
        $stageId = (int) $stageFk;
        $coursePlans = $this->service(ListCoursePlansService::class)->handle(
            $disciplineId,
            $stageId,
            $this->userContext(),
        );
        $abilities = $this->service(ListCourseAbilitiesService::class)->handle($disciplineId, $stageId);

        $this->render('classDiary', [
            'disciplineName' => $disciplineName,
            'classroomName' => $classroomName,
            'coursePlans' => $coursePlans,
            'abilities' => $abilities,
            'date' => $date,
        ]);
    }

    public function actionClassDays($disciplineName, $classroomName)
    {
        $this->render('classDays', [
            'disciplineName' => $disciplineName,
            'classroomName' => $classroomName
        ]);
    }

    public function actionGetMonths()
    {
        $classroomId = $_POST['classroom'] ?? null;
        $this->authorizeClassroom($classroomId);
        $result = $this->service(ListCalendarMonthsService::class)->handle(
            ListCalendarMonthsInput::fromArray($_POST),
        );
        echo json_encode( // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
            $this->service(LegacyNavigationPresenter::class)->toMonthsArray($result),
        );
    }

    public function actionGetDates()
    {
        $classroomId = $_POST['classroom'] ?? null;
        $this->authorizeClassroom($classroomId);
        $result = $this->service(ListClassDaysService::class)->handle(
            ListClassDaysInput::fromArray($_POST),
            $this->userContext(),
        );
        $payload = $this->service(LegacyNavigationPresenter::class)->toClassDaysArray($result);
        echo json_encode( // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
            $payload,
            $result['valid'] ? (JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) : 0,
        );
    }

    public function actionGetClassesContents($classroomFk, $stageFk, $date, $disciplineFk)
    {
        $this->authorizeClassroom($classroomFk);
        $result = $this->service(GetDayClassContentsService::class)->handle(
            GetDayClassContentsInput::fromArray($classroomFk, $date, $disciplineFk),
            $this->userContext(),
        );
        $classContent = $this->service(LegacyClassContentsPresenter::class)->toDayArray($result);
        header('Content-Type: application/json; charset="UTF-8"');
        echo json_encode($classContent, JSON_OBJECT_AS_ARRAY); // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
    }

    public function actionSaveClassContents()
    {
        $classroomFk = Yii::app()->request->getPost('classroomFk');
        $this->authorizeClassroom($classroomFk);

        if (filter_var(Yii::app()->request->getPost('hasNewClassContent'), FILTER_VALIDATE_BOOLEAN)) {
            $this->authorizeCoursePlan(Yii::app()->request->getPost('coursePlanId'));
        }

        $this->service(SaveClassContentsService::class)->handle(
            SaveClassContentsInput::fromDayRequest($_POST),
            $this->userContext(),
        );
    }

    public function actionRenderAccordion()
    {
        $courseClassId = $_POST['id'] ?? null;
        $this->authorizeCoursePlan($courseClassId);
        $courseClasses = $this->service(GetCourseClassesService::class)->handle((int) $courseClassId);
        echo json_encode($courseClasses); // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
        $planName = $_POST['plan_name'] ?? '';
        $this->renderPartial('_accordion', ['plan_name' => $planName]);
    }

    public function actionRenderFrequencyElementMobile($classroomFk, $stageFk, $disciplineFk, $date)
    {
        $this->authorizeClassroom($classroomFk);
        $getFrequency = new GetFrequency();
        $frequency = $getFrequency->exec($classroomFk, $stageFk, $disciplineFk, $date);
        $this->renderPartial('_frequencyElementMobile', ['frequency' => $frequency, 'date' => $date, 'disciplineFk' => $disciplineFk, 'stageFk' => $stageFk, 'classroomFk' => $classroomFk]);
    }

    public function actionRenderFrequencyElementDesktop($classroomFk, $stageFk, $disciplineFk, $date)
    {
        $this->authorizeClassroom($classroomFk);
        $getFrequency = new GetFrequency();
        $frequency = $getFrequency->exec($classroomFk, $stageFk, $disciplineFk, $date);
        $this->renderPartial('frequencyElementDesktop', ['frequency' => $frequency]);
    }

    public function actionSaveFresquency()
    {
        $classroomId = $_POST['classroom_id'] ?? null;
        $this->authorizeClassroom($classroomId);
        try {
            $this->service(SaveFrequencyService::class)->handle(
                SaveFrequencyInput::fromDiaryRequest($_POST),
                $this->userContext(),
            );
        } catch (\Throwable $e) {
            $error = $this->service(ExceptionMapper::class)->map($e);
            $this->renderJson($error->body, $error->status);
        }
    }

    public function actionStudentClassDiary($studentId, $stageFk, $classroomId, $schedule, $date, $disciplineFk, $justification)
    {
        $this->authorizeClassroom($classroomId);
        $user = $this->userContext();
        $diary = $this->service(GetStudentDiaryService::class)->handle(
            GetStudentDiaryInput::fromDiaryRequest($classroomId, $studentId, $date, $disciplineFk, $schedule),
            $user,
        );
        $student = (object) ['id' => $diary->studentId, 'name' => $diary->studentName];
        $studentFault = $diary->hasFault;
        $studentObservation = $diary->observation;

        if (isset($_POST['justification'])) {
            $justification = $_POST['justification'];
            try {
                $this->service(SaveJustificationService::class)->handle(
                    SaveJustificationInput::fromDiaryRequest([
                        'studentId' => $studentId,
                        'classroomId' => $classroomId,
                        'schedule' => $schedule,
                        'date' => $date,
                        'disciplineFk' => $disciplineFk,
                        'justification' => $justification,
                    ]),
                    $user,
                );
            } catch (\Throwable $e) {
                $error = $this->service(ExceptionMapper::class)->map($e);
                $this->renderJson($error->body, $error->status);
                return;
            }
        }
        if (isset($_POST['student_observation'])) {
            $studentObservation = $_POST['student_observation'];
            try {
                $this->service(SaveStudentObservationService::class)->handle(
                    SaveStudentObservationInput::fromDiaryRequest(
                        $classroomId,
                        $date,
                        $disciplineFk,
                        $studentId,
                        $studentObservation,
                    ),
                    $user,
                );
            } catch (ValidationFailedException $e) {
                $error = $this->service(ExceptionMapper::class)->map($e);
                $this->renderJson($error->body, $error->status);
                return;
            }
        }
        if (isset($_POST['student_observation']) || isset($_POST['justification'])) {
            $getDiscipline = new GetDiscipline();
            $discipline = $getDiscipline->exec($disciplineFk)[0]['name'];
            $classroom = Classroom::model()->findByPk($classroomId);
            $this->redirect(['classDiary', 'classroomFk' => $classroomId, 'stageFk' => $stageFk, 'disciplineFk' => $disciplineFk, 'disciplineName' => $discipline, 'classroomName' => $classroom->name, 'date' => $date]);
        }

        $this->render('studentClassDiary', ['student' => $student, 'stageFk' => $stageFk, 'classroomId' => $classroomId, 'schedule' => $schedule, 'date' => $date, 'justification' => $justification, 'studentFault' => $studentFault, 'studentObservation' => $studentObservation]);
    }
}
