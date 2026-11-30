<?php

Yii::import('application.modules.classdiary.services.ClassesService');

/**
 * Diário de Classe MACETE: mesmo fluxo do Diário de Classe do TAG
 * (turma/componente -> dia -> diário com aulas e frequência), mas as aulas
 * ministradas são registros MACETE (macete_lesson_record) feitos a partir
 * dos planos MACETE, e os dias vêm do calendário escolar da turma.
 *
 * A frequência continua sendo a do TAG (class_faults por horário do Quadro
 * de Horário): é a mesma falta que aparece no Diário Eletrônico e no boletim.
 */
class MaceteClassDiaryService
{
    private MaceteAccessService $accessService;

    private MaceteLessonRecordService $lessonRecordService;

    private MaceteInstructionalDaysService $instructionalDaysService;

    public function __construct(
        ?MaceteAccessService $accessService = null,
        ?MaceteLessonRecordService $lessonRecordService = null,
        ?MaceteInstructionalDaysService $instructionalDaysService = null
    ) {
        $this->accessService = $accessService ?? new MaceteAccessService();
        $this->lessonRecordService = $lessonRecordService ?? new MaceteLessonRecordService();
        $this->instructionalDaysService = $instructionalDaysService ?? new MaceteInstructionalDaysService();
    }

    /**
     * Cards da tela inicial: as mesmas turmas/componentes do Diário de Classe
     * do TAG para o professor logado, só da escola em que ele está logado
     * (o MACETE trabalha por escola; turma de outra escola daria 404).
     */
    public function getClassroomCards(): array
    {
        $cards = (new ClassesService())->getClassroomsInstructor('');

        $schoolClassroomIds = Yii::app()->db->createCommand(
            'select id from classroom where school_inep_fk = :school and school_year = :year'
        )->queryColumn([
            ':school' => Yii::app()->user->school,
            ':year' => Yii::app()->user->year,
        ]);
        $schoolClassroomIds = array_flip(array_map('intval', $schoolClassroomIds));
        $inSchool = fn (array $card): bool => isset($schoolClassroomIds[(int) $card['id']]);

        return [
            'classrooms' => array_values(array_filter($cards['classrooms'], $inSchool)),
            'minorSchoolingClassroom' => array_values(array_filter($cards['minorSchoolingClassroom'], $inSchool)),
        ];
    }

    /**
     * Dias letivos do mês (calendário escolar), com os registros MACETE já
     * feitos em cada dia para a turma/componente.
     */
    public function getDays(Classroom $classroom, ?int $disciplineId, int $month, int $year): array
    {
        $instructionalDays = $this->instructionalDaysService->getInstructionalDays($classroom, $month, $year);

        $recordsByDay = [];
        foreach ($this->lessonRecordService->getRecordsByMonth((int) $classroom->id, $disciplineId, $month, $year) as $record) {
            $recordsByDay[(int) date('j', strtotime((string) $record->lesson_date))] = true;
        }

        $weekDayNames = ['Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado'];
        $days = [];
        foreach ($instructionalDays as $day) {
            $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
            $days[] = [
                'day' => $day,
                'date' => sprintf('%02d/%02d/%04d', $day, $month, $year),
                'weekDay' => $weekDayNames[(int) date('w', strtotime($date))],
                'registered' => isset($recordsByDay[$day]),
            ];
        }

        return $days;
    }

    /**
     * Planos MACETE do professor que valem para a etapa da turma e, quando o
     * card tem componente, para esse componente.
     *
     * @return MaceteLessonPlan[]
     */
    public function getPlans(Classroom $classroom, ?int $disciplineId): array
    {
        $criteria = new CDbCriteria();
        $this->accessService->applyPlanScope($criteria);
        $criteria->alias = 't';
        $criteria->distinct = true;
        $criteria->join = 'JOIN macete_lesson_plan_stage ps ON ps.lesson_plan_fk = t.id';
        $criteria->addCondition('ps.edcenso_stage_vs_modality_fk = :macete_diary_stage');
        $criteria->params[':macete_diary_stage'] = $classroom->edcenso_stage_vs_modality_fk;

        if ($disciplineId !== null) {
            $criteria->addCondition('ps.edcenso_discipline_fk = :macete_diary_discipline');
            $criteria->params[':macete_diary_discipline'] = $disciplineId;
        }

        $criteria->order = 't.name ASC';

        return MaceteLessonPlan::model()->findAll($criteria);
    }

    /**
     * Registros MACETE da turma no dia (e do componente, quando houver).
     *
     * @return MaceteLessonRecord[]
     */
    public function getRecords(Classroom $classroom, ?int $disciplineId, string $date): array
    {
        $criteria = new CDbCriteria();
        $this->accessService->applyRecordScope($criteria);
        $criteria->addCondition('classroom_fk = :macete_diary_classroom');
        $criteria->addCondition('lesson_date = :macete_diary_date');
        $criteria->params[':macete_diary_classroom'] = $classroom->id;
        $criteria->params[':macete_diary_date'] = MaceteLessonRecordService::convertDateToDatabase($date);

        if ($disciplineId !== null) {
            $criteria->addCondition('edcenso_discipline_fk = :macete_diary_discipline');
            $criteria->params[':macete_diary_discipline'] = $disciplineId;
        }

        $criteria->order = 'id ASC';

        return MaceteLessonRecord::model()->findAll($criteria);
    }

    /**
     * Salva a aula ministrada do diário como registro MACETE, com as mesmas
     * validações da tela "Registrar Aula" (plano do professor, turma da
     * escola, etapa prevista no plano).
     */
    public function saveRecord(Classroom $classroom, ?int $disciplineId, string $date, int $planId, string $content, array $abilityIds): MaceteLessonRecord
    {
        $plan = $this->accessService->findPlan($planId);
        if ($plan === null || !$this->planMatches($plan, $classroom, $disciplineId)) {
            throw new CException('Selecione um plano MACETE deste componente e desta etapa.');
        }

        if (trim(strip_tags($content)) === '') {
            throw new CException('Preencha as anotações de aula.');
        }

        return $this->lessonRecordService->save(new MaceteLessonRecord(), [
            'MaceteLessonRecord' => [
                'lesson_plan_fk' => $plan->id,
                'classroom_fk' => $classroom->id,
                'lesson_date' => $date,
                'executed_content' => $content,
            ],
            'abilities' => $abilityIds,
            'discipline' => $disciplineId,
        ]);
    }

    private function planMatches(MaceteLessonPlan $plan, Classroom $classroom, ?int $disciplineId): bool
    {
        foreach ($plan->planStages as $planStage) {
            if (
                (int) $planStage->edcenso_stage_vs_modality_fk === (int) $classroom->edcenso_stage_vs_modality_fk
                && ($disciplineId === null || (int) $planStage->edcenso_discipline_fk === $disciplineId)
            ) {
                return true;
            }
        }

        return false;
    }
}
