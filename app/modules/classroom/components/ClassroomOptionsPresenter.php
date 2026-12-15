<?php

use Tag\Classroom\Application\GetShiftTimesResult;
use Tag\Classroom\Application\ListClassroomGradeRulesResult;
use Tag\Classroom\Application\ListStageAndCalendarOptionsResult;

/**
 * Monta o texto das consultas AJAX ativas do formulário da turma: `getGradesRulesClassroom`, `updateTime` e
 * `updateDisciplinesAndCalendars`. O service devolve dados; aqui ficam o escape (`CHtml::encode`) e os encoders de cada
 * resposta (`CJSON::encode` em `getGradesRulesClassroom` e `json_encode` nas demais).
 */
class ClassroomOptionsPresenter
{
    /** `actionGetGradesRulesClassroom`. */
    public static function gradeRules(ListClassroomGradeRulesResult $result): string
    {
        $response = [
            'selected' => [],
            'available' => [],
        ];

        foreach ($result->selected as $option) {
            $response['selected'][] = [
                'id' => $option['id'],
                'name' => CHtml::encode($option['name']),
            ];
        }

        foreach ($result->available as $option) {
            $response['available'][] = [
                'id' => $option['id'],
                'name' => CHtml::encode($option['name']),
            ];
        }

        return CJSON::encode($response);
    }

    /** `actionUpdateTime`. */
    public static function shiftTimes(GetShiftTimesResult $result): string
    {
        return json_encode(['first' => $result->first, 'last' => $result->last]);
    }

    /** `actionUpdateDisciplinesAndCalendars`. */
    public static function stageOptions(ListStageAndCalendarOptionsResult $result): string
    {
        return json_encode(['disciplines' => $result->disciplines, 'calendars' => $result->calendars]);
    }
}
