<?php

Yii::import('application.modules.classdiary.usecases.*');
Yii::import('application.components.auth.*');

use Tag\ClassDiary\Application\AuthorizeClassroomAccessInput;
use Tag\ClassDiary\Application\AuthorizeClassroomAccessService;
use Tag\Shared\Exception\AccessDeniedException;
use Tag\Shared\Exception\NotFoundException;
use Tag\Shared\Exception\ValidationFailedException;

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
        try {
            $getDisciplines = new GetDisciplines();
            $disciplines = $getDisciplines->exec();
            $this->render('index', [
                'disciplines' => $disciplines
            ]);
        } catch (\Throwable $th) {
            Yii::app()->user->setFlash('error', Yii::t('default', 'Ocorreu um erro ao carregar as turmas.'));
        }
    }

    public function actionGetClassrooms()
    {
        $getClassrooms = new GetClassrooms();
        $isInstructor = Yii::app()->getAuthManager()->checkAccess('instructor', Yii::app()->user->loginInfos->id);
        $discipline = $_POST['discipline'];
        $classrooms = $getClassrooms->exec($isInstructor, $discipline);
        echo json_encode($classrooms, JSON_OBJECT_AS_ARRAY | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
    }

    public function actionClassDiary($disciplineName, $classroomName, $date, $disciplineFk, $stageFk)
    {
        $getCoursePlans = new GetCoursePlans();
        $coursePlans = $getCoursePlans->exec($disciplineFk, $stageFk);

        $getAbilities = new GetAbilities();
        $abilities = $getAbilities->exec($disciplineFk, $stageFk);

        $this->render('classDiary', [
            'disciplineName' => $disciplineName,
            'classroomName' => $classroomName,
            'coursePlans' => $coursePlans,
            'abilities' => $abilities,
            'date' => $date,
        ]);
    }

    public function actionclassDays($disciplineName, $classroomName)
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
        $result = [];
        $classroom = Classroom::model()->findByPk($classroomId);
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
            $result['valid'] = true;
        } else {
            $result = ['valid' => false, 'error' => 'A Turma está sem Calendário Escolar vinculado.'];
        }
        echo json_encode($result);
    }

    private function getInstructorFilter($classroom)
    {
        if (!TagUtils::isInstructor()) {
            return '';
        }

        $condition = TagUtils::isSubstituteInstructor($classroom) ? 'is not null' : 'is null';
        return 'and substitute_instructor_fk ' . $condition;
    }

    public function actionGetDates()
    {
        $classroomId = $_POST['classroom'] ?? null;
        $this->authorizeClassroom($classroomId);
        $year = $_POST['year'];
        $month = $_POST['month'];
        $disciplineId = $_POST['discipline'];
        $classroom = Classroom::model()->findByPk($classroomId);
        $discipline = EdcensoDiscipline::model()->findByPk($disciplineId);
        $isMinor = $classroom->checkIsStageMinorEducation();
        $instructorFilter = $this->getInstructorFilter($classroom);
        if ($isMinor === false) {
            $schedules = Schedule::model()->findAll(
                'classroom_fk = :classroom_fk and year = :year and month = :month and discipline_fk = :discipline_fk and unavailable = 0 ' . $instructorFilter . ' order by day, schedule',
                [
                    'classroom_fk' => $classroomId,
                    'year' => $year,
                    'month' => $month,
                    'discipline_fk' => $disciplineId
                ]
            );
        } else {
            $schedules = Schedule::model()->findAll(
                'classroom_fk = :classroom_fk and year = :year and month = :month and unavailable = 0 ' . $instructorFilter . ' group by day order by day, schedule',
                [
                    'classroom_fk' => $classroomId,
                    'year' => $year,
                    'month' => $month
                ]
            );
        }

        $criteria = new CDbCriteria();
        $criteria->with = ['studentFk'];
        $criteria->together = true;
        $criteria->order = 'name';

        if ($schedules != null) {
            $scheduleDays = $this->getScheduleDays($schedules);
            echo json_encode( // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
                [
                    'valid' => true,
                    'scheduleDays' => $scheduleDays,
                    'classroom_fk' => $classroomId,
                    'stage_fk' => $classroom->edcenso_stage_vs_modality_fk,
                    'discipline_fk' => $disciplineId,
                    'discipline_name' => $discipline->name,
                    'classroom_name' => $classroom->name,
                ],
                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
            );
        } else {
            echo json_encode(['valid' => false, 'error' => 'Mês/Ano ' . ($isMinor === false ? 'e Disciplina' : '') . ' sem aula no Quadro de Horário.']);
        }
    }

    public function actionGetClassesContents($classroomFk, $stageFk, $date, $disciplineFk)
    {
        $this->authorizeClassroom($classroomFk);
        $getClassContents = new GetClassContents();
        $classContent = $getClassContents->exec($classroomFk, $stageFk, $date, $disciplineFk);
        header('Content-Type: application/json; charset="UTF-8"');
        echo json_encode($classContent, JSON_OBJECT_AS_ARRAY);
    }

    public function actionSaveClassContents()
    {
        $stageFk = Yii::app()->request->getPost('stageFk');
        $date = Yii::app()->request->getPost('date');
        $disciplineFk = Yii::app()->request->getPost('disciplineFk');
        $classroomFk = Yii::app()->request->getPost('classroomFk');
        $this->authorizeClassroom($classroomFk);
        $classContent = Yii::app()->request->getPost('classContent');
        $hasNewClassContent = Yii::app()->request->getPost('hasNewClassContent');
        $content = Yii::app()->request->getPost('content');
        $methodology = Yii::app()->request->getPost('methodology');
        $coursePlanId = Yii::app()->request->getPost('coursePlanId');
        $abilities = Yii::app()->request->getPost('abilities');

        if ($hasNewClassContent) {
            $this->authorizeCoursePlan($coursePlanId);
            $saveNewClassContent = new SaveNewClassContent();
            $newClassContentId = $saveNewClassContent->exec($coursePlanId, $content, $methodology, $abilities);
            if ($classContent != null) {
                $classContent[] = $newClassContentId;
            } else {
                $classContent = [$newClassContentId];
            }
        }
        $contentsBefore = $this->countTeacherClassContents($classroomFk, $date);
        $saveClassContent = new SaveClassContents();
        $saveClassContent->exec($stageFk, $date, $disciplineFk, $classroomFk, $classContent);

        $classroom = Classroom::model()->findByPk($classroomFk);
        if ($classroom !== null) {
            Log::saveBatchAction(
                'class',
                $classroomFk,
                $contentsBefore,
                $this->countTeacherClassContents($classroomFk, $date),
                $classroom->name . '|' . Log::disciplineLabel($classroom->checkIsStageMinorEducation() ? null : $disciplineFk) . '|' . $date
            );
        }
    }

    /**
     * Aulas ministradas do professor logado na turma e no dia (d/m/Y): é o
     * que o SaveClassContents apaga e grava de novo a cada salvamento.
     */
    private function countTeacherClassContents($classroomFk, $date)
    {
        $day = DateTime::createFromFormat('d/m/Y', $date);
        if ($day === false) {
            return 0;
        }

        return (int) ClassContents::model()->with('courseClassFk.coursePlanFk')->count(
            't.classroom_fk = :classroom_fk and t.day = :day and t.month = :month and t.year = :year and coursePlanFk.users_fk = :user_fk',
            [
                'classroom_fk' => $classroomFk,
                'day' => (int) $day->format('d'),
                'month' => (int) $day->format('m'),
                'year' => (int) $day->format('Y'),
                'user_fk' => Yii::app()->user->loginInfos->id,
            ]
        );
    }

    /**
     * Registra no log da Auditoria uma falta lançada (C), removida (D) ou a
     * justificativa alterada (U) pelo diário do professor.
     */
    private function logFrequency($classroomId, $studentId, $disciplineFk, $date, $crud)
    {
        $classroom = Classroom::model()->findByPk($classroomId);
        if ($classroom === null) {
            return;
        }

        $student = StudentIdentification::model()->findByPk($studentId);
        Log::saveAction(
            'frequency',
            $classroom->id,
            $crud,
            $classroom->name . '|' . Log::disciplineLabel($classroom->checkIsStageMinorEducation() ? null : $disciplineFk)
                . '|' . $date . '|' . ($student !== null ? $student->name : $studentId)
        );
    }

    public function actionRenderAccordion()
    {
        $courseClassId = $_POST['id'] ?? null;
        $this->authorizeCoursePlan($courseClassId);
        $getCourseClasses = new GetCourseClasses();
        $getCourseClasses->exec($courseClassId);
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
        $saveFrequency = new SaveFrequency();
        $saveFrequency->exec($_POST['schedule'], $_POST['studentId'], $_POST['fault'], $_POST['stageFk'], $_POST['date'], $_POST['classroom_id']);
        // O diário não manda o componente: vem do horário daquele dia
        $day = DateTime::createFromFormat('d/m/Y', $_POST['date']);
        $schedule = $day === false ? null : Schedule::model()->find(
            'classroom_fk = :classroom_fk and day = :day and month = :month and schedule = :schedule',
            [
                'classroom_fk' => $_POST['classroom_id'],
                'day' => (int) $day->format('d'),
                'month' => (int) $day->format('m'),
                'schedule' => $_POST['schedule'],
            ]
        );
        $this->logFrequency(
            $_POST['classroom_id'],
            $_POST['studentId'],
            $schedule !== null ? $schedule->discipline_fk : null,
            $_POST['date'],
            $_POST['fault'] == '1' ? 'C' : 'D'
        );
    }

    public function actionStudentClassDiary($studentId, $stageFk, $classroomId, $schedule, $date, $disciplineFk, $justification)
    {
        $this->authorizeClassroom($classroomId);
        $getStudent = new GetStudent();
        $student = $getStudent->exec($studentId);

        $getStudentFault = new GetStudentFault();
        $studentFault = $getStudentFault->exec($stageFk, $classroomId, $disciplineFk, $date, $studentId, $schedule) != null;

        $getStudentDiary = new GetStudentDiary();
        $studentObservation = $getStudentDiary->exec($stageFk, $classroomId, $disciplineFk, $date, $studentId);

        if (isset($_POST['justification'])) {
            $justification = $_POST['justification'];
            $saveJustification = new SaveJustification();
            $saveJustification->exec($studentId, $stageFk, $classroomId, $schedule, $date, $justification);
            $this->logFrequency($classroomId, $studentId, $disciplineFk, $date, 'U');
        }
        if (isset($_POST['student_observation'])) {
            $studentObservation = $_POST['student_observation'];
            $saveStudentDiary = new SaveStudentDiary();
            $saveStudentDiary->exec($stageFk, $classroomId, $date, $disciplineFk, $studentId, $studentObservation);
        }
        if (isset($_POST['student_observation']) || isset($_POST['justification'])) {
            $getDiscipline = new GetDiscipline();
            $discipline = $getDiscipline->exec($disciplineFk)[0]['name'];
            $classroom = Classroom::model()->findByPk($classroomId);
            $this->redirect(['classDiary', 'classroomFk' => $classroomId, 'stageFk' => $stageFk, 'disciplineFk' => $disciplineFk, 'disciplineName' => $discipline, 'classroomName' => $classroom->name, 'date' => $date]);
        }

        $this->render('studentClassDiary', ['student' => $student, 'stageFk' => $stageFk, 'classroomId' => $classroomId, 'schedule' => $schedule, 'date' => $date, 'justification' => $justification, 'studentFault' => $studentFault, 'studentObservation' => $studentObservation]);
    }

    private function getScheduleDays($schedules)
    {
        $result = [];
        $dayName = ['Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado'];
        foreach ($schedules as $schedule) {
            $day = ($schedule->day < 10) ? '0' . $schedule->day : $schedule->day;
            $month = ($schedule->month < 10) ? '0' . $schedule->month : $schedule->month;
            $date = $day . '/' . $month . '/' . $schedule->year;
            $index = array_search($date, array_column($result, 'date'));
            if ($index === false) {
                array_push($result, [
                    'day' => $schedule->day,
                    'date' => $date,
                    'week_day' => $dayName[$schedule->week_day],
                ]);
            }
        }
        return $result;
    }
}
