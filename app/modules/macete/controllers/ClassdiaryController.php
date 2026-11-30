<?php

Yii::import('application.modules.classdiary.services.StudentService');

/**
 * Diário de Classe MACETE: mesmas telas do Diário de Classe do TAG
 * (classdiary/default), com os planos MACETE no lugar dos planos de aula.
 *
 * - index: cards de turma/componente do professor;
 * - days: mês e dias letivos (calendário escolar da turma);
 * - diary: aulas ministradas (registros MACETE) e frequência do dia;
 * - student: justificativa de falta e observação do aluno.
 *
 * A frequência, a justificativa e a observação usam o StudentService do
 * Diário de Classe do TAG, então gravam nas mesmas tabelas (class_faults e
 * class_diaries) e dependem do Quadro de Horário do dia.
 */
class ClassdiaryController extends Controller
{
    private ?MaceteClassDiaryService $classDiaryService = null;
    private ?MaceteAccessService $accessService = null;
    private ?MaceteInstructionalDaysService $instructionalDaysService = null;

    public function filters()
    {
        return [
            'accessControl',
            'postOnly + saveRecord, saveFrequency',
        ];
    }

    public function accessRules()
    {
        return [
            [
                'allow',
                'actions' => ['index', 'days', 'getDays', 'diary', 'saveRecord', 'saveFrequency', 'student'],
                'users' => ['@'],
            ],
            [
                'deny',
                'users' => ['*'],
            ],
        ];
    }

    public function actionIndex()
    {
        $this->accessService()->requireLessonRecordFeature();

        $cards = TagUtils::isInstructor()
            ? $this->classDiaryService()->getClassroomCards()
            : ['classrooms' => [], 'minorSchoolingClassroom' => []];

        $this->render('index', [
            'classrooms' => $cards['classrooms'],
            'minorSchoolingClassrooms' => $cards['minorSchoolingClassroom'],
        ]);
    }

    public function actionDays()
    {
        $this->accessService()->requireLessonRecordFeature();
        [$classroom, $discipline] = $this->loadContext();

        $this->render('days', [
            'classroom' => $classroom,
            'discipline' => $discipline,
            'months' => $this->instructionalDaysService()->getAvailableMonths($classroom),
        ]);
    }

    public function actionGetDays()
    {
        $this->accessService()->requireLessonRecordFeature();
        [$classroom, $discipline] = $this->loadContext();
        $month = (int) Yii::app()->request->getParam('month');
        $year = (int) Yii::app()->request->getParam('year');

        if ($month < 1 || $month > 12 || $year < 2000) {
            $this->renderJson(['valid' => false, 'error' => 'Selecione um mês válido.']);
        }

        $days = $this->classDiaryService()->getDays($classroom, $discipline !== null ? (int) $discipline->id : null, $month, $year);
        if (empty($days)) {
            $this->renderJson(['valid' => false, 'error' => 'Nenhum dia letivo encontrado no Calendário Escolar da turma para esse mês.']);
        }

        $this->renderJson(['valid' => true, 'days' => $days]);
    }

    public function actionDiary()
    {
        $this->accessService()->requireLessonRecordFeature();
        [$classroom, $discipline] = $this->loadContext();
        $date = $this->loadDate();
        $disciplineId = $discipline !== null ? (int) $discipline->id : null;

        $this->render('diary', [
            'classroom' => $classroom,
            'discipline' => $discipline,
            'date' => $date,
            'plans' => $this->classDiaryService()->getPlans($classroom, $disciplineId),
            'records' => $this->classDiaryService()->getRecords($classroom, $disciplineId, $date),
            'frequency' => (new StudentService())->getFrequency(
                $classroom->id,
                $classroom->edcenso_stage_vs_modality_fk,
                $disciplineId,
                $date
            ),
        ]);
    }

    public function actionSaveRecord()
    {
        $this->accessService()->requireLessonRecordFeature();
        [$classroom, $discipline] = $this->loadContext();
        $date = $this->loadDate();
        $request = Yii::app()->request;

        try {
            $record = $this->classDiaryService()->saveRecord(
                $classroom,
                $discipline !== null ? (int) $discipline->id : null,
                $date,
                (int) $request->getPost('planId'),
                (string) $request->getPost('content', ''),
                (array) $request->getPost('abilities', [])
            );
            TLog::info('Aula do Diário de Classe MACETE salva com sucesso.', ['MaceteLessonRecord' => $record->id]);
            Yii::app()->user->setFlash('success', 'Aula ministrada salva com sucesso!');
            $this->renderJson(['valid' => true]);
        } catch (Exception $exception) {
            TLog::error('Erro ao salvar aula do Diário de Classe MACETE.', $exception->getMessage());
            $this->renderJson(['valid' => false, 'error' => $exception->getMessage()]);
        }
    }

    public function actionSaveFrequency()
    {
        $this->accessService()->requireLessonRecordFeature();
        [$classroom] = $this->loadContext();
        $date = $this->loadDate();
        $request = Yii::app()->request;
        $studentId = (int) $request->getPost('studentId');
        $this->requireEnrollment($classroom, $studentId);

        $fault = $request->getPost('fault') == '1' ? '1' : '0';
        $scheduleNumber = (int) $request->getPost('schedule');
        (new StudentService())->getSechedulesToSaveFrequency(
            $scheduleNumber,
            $studentId,
            $fault,
            $classroom->edcenso_stage_vs_modality_fk,
            $date,
            $classroom->id
        );

        $this->logFrequency($classroom, $studentId, $scheduleNumber, $date, $fault === '1' ? 'C' : 'D');

        $this->renderJson(['valid' => true]);
    }

    public function actionStudent()
    {
        $this->accessService()->requireLessonRecordFeature();
        [$classroom, $discipline] = $this->loadContext();
        $date = $this->loadDate();
        $request = Yii::app()->request;
        $studentId = (int) $request->getParam('studentId');
        $schedule = (int) $request->getParam('schedule');
        $stageId = $classroom->edcenso_stage_vs_modality_fk;
        $disciplineId = $discipline !== null ? $discipline->id : null;

        $this->requireEnrollment($classroom, $studentId);

        $studentService = new StudentService();
        $classFault = $studentService->getStudentFault($stageId, $classroom->id, $disciplineId, $date, $studentId, $schedule);
        // null quando o dia não tem aula no Quadro de Horário: sem horário não
        // há onde gravar a observação (class_diaries é por horário).
        $observation = $studentService->getStudentDiary($stageId, $classroom->id, $disciplineId, $date, $studentId);
        if ($observation === null) {
            throw new CHttpException(404, 'No quadro de horário da turma, não existe aula para este componente curricular/eixo na data selecionada.');
        }

        if ($request->isPostRequest) {
            if ($classFault !== null && $request->getPost('justification') !== null) {
                $studentService->saveJustification($studentId, $stageId, $classroom->id, $schedule, $date, (string) $request->getPost('justification'));
            }
            if ($request->getPost('student_observation') !== null) {
                $studentService->saveStudentDiary($stageId, $classroom->id, $date, $disciplineId, $studentId, (string) $request->getPost('student_observation'));
            }

            Yii::app()->user->setFlash('success', 'Diário do aluno salvo com sucesso!');
            $this->redirect(MaceteRoutes::url(MaceteRoutes::CLASSDIARY_DIARY, $this->contextParams($classroom, $discipline, $date)));
        }

        $this->render('student', [
            'student' => $studentService->getStudent($studentId),
            'classroom' => $classroom,
            'discipline' => $discipline,
            'date' => $date,
            'hasFault' => $classFault !== null,
            'justification' => $classFault !== null ? (string) $classFault->justification : '',
            'observation' => (string) $observation,
        ]);
    }

    /**
     * Mesmo registro de auditoria do Diário de Classe do TAG
     * (classdiary/default/saveFresquency): o componente vem do horário do dia.
     */
    private function logFrequency(Classroom $classroom, int $studentId, int $scheduleNumber, string $date, string $crud): void
    {
        $day = DateTime::createFromFormat('d/m/Y', $date);
        $schedule = Schedule::model()->find(
            'classroom_fk = :classroom_fk and day = :day and month = :month and schedule = :schedule',
            [
                'classroom_fk' => $classroom->id,
                'day' => (int) $day->format('d'),
                'month' => (int) $day->format('m'),
                'schedule' => $scheduleNumber,
            ]
        );
        $disciplineFk = $classroom->checkIsStageMinorEducation() || $schedule === null ? null : $schedule->discipline_fk;
        $student = StudentIdentification::model()->findByPk($studentId);

        Log::saveAction(
            'frequency',
            $classroom->id,
            $crud,
            $classroom->name . '|' . Log::disciplineLabel($disciplineFk)
                . '|' . $date . '|' . ($student !== null ? $student->name : $studentId)
        );
    }

    private function requireEnrollment(Classroom $classroom, int $studentId): void
    {
        $enrolled = StudentEnrollment::model()->exists(
            'student_fk = :student_fk and classroom_fk = :classroom_fk',
            [':student_fk' => $studentId, ':classroom_fk' => $classroom->id]
        );
        if (!$enrolled) {
            throw new CHttpException(404, 'Aluno não encontrado nesta turma.');
        }
    }

    /**
     * Parâmetros de turma/componente/data usados em todos os links do diário.
     */
    public function contextParams(Classroom $classroom, ?EdcensoDiscipline $discipline, ?string $date = null): array
    {
        $params = ['classroomId' => $classroom->id];
        if ($discipline !== null) {
            $params['disciplineId'] = $discipline->id;
        }
        if ($date !== null) {
            $params['date'] = $date;
        }

        return $params;
    }

    /**
     * @return array{0: Classroom, 1: EdcensoDiscipline|null}
     */
    private function loadContext(): array
    {
        $request = Yii::app()->request;
        $classroom = $this->accessService()->findClassroom((int) $request->getParam('classroomId'));
        if ($classroom === null) {
            throw new CHttpException(404, 'Turma não encontrada.');
        }

        $disciplineId = (int) $request->getParam('disciplineId');
        $discipline = $disciplineId > 0 ? EdcensoDiscipline::model()->findByPk($disciplineId) : null;
        if ($disciplineId > 0 && $discipline === null) {
            throw new CHttpException(404, 'Componente curricular não encontrado.');
        }

        return [$classroom, $discipline];
    }

    /**
     * Data do diário no formato DD/MM/AAAA, o mesmo do Diário de Classe do TAG.
     */
    private function loadDate(): string
    {
        $date = (string) Yii::app()->request->getParam('date');
        $parsed = DateTime::createFromFormat('!d/m/Y', $date);
        if ($parsed === false || $parsed->format('d/m/Y') !== $date) {
            throw new CHttpException(404, 'Data inválida.');
        }

        return $date;
    }

    private function renderJson(array $data): void
    {
        header('Content-Type: application/json; charset=UTF-8');
        echo CJSON::encode($data);
        Yii::app()->end();
    }

    private function classDiaryService(): MaceteClassDiaryService
    {
        if ($this->classDiaryService === null) {
            $this->classDiaryService = new MaceteClassDiaryService();
        }

        return $this->classDiaryService;
    }

    private function accessService(): MaceteAccessService
    {
        if ($this->accessService === null) {
            $this->accessService = new MaceteAccessService();
        }

        return $this->accessService;
    }

    private function instructionalDaysService(): MaceteInstructionalDaysService
    {
        if ($this->instructionalDaysService === null) {
            $this->instructionalDaysService = new MaceteInstructionalDaysService();
        }

        return $this->instructionalDaysService;
    }
}
