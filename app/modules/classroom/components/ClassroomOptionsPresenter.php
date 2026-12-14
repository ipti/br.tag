<?php

use Tag\Classroom\Application\GetShiftTimesResult;
use Tag\Classroom\Application\ListClassroomGradeRulesResult;
use Tag\Classroom\Application\ListComplementaryActivitiesResult;
use Tag\Classroom\Application\ListStageAndCalendarOptionsResult;
use Tag\Classroom\Application\ResolveAssistanceTypeResult;

/**
 * Monta o texto das seis consultas AJAX do formulário da turma (R4-CLASSROOM-16): as `<option>` e as respostas JSON que o
 * JS lê com `JSON.parse`. O service devolve dados; aqui ficam o escape (`CHtml::encode`) e os encoders de cada resposta,
 * os mesmos de antes: `CJSON::encode` em `getGradesRulesClassroom` e `json_encode` nas demais. Nenhuma resposta leva
 * cabeçalho. O texto devolvido é o contrato com o JS e com o golden master do card 09 (byte a byte).
 *
 * Cada `<option>` leva `selected="selected"` quando está marcada e `deselected="deselected"` quando não (atributo
 * inválido, mas é o que o legado emite e o que o JS recebe).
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

    /** `actionGetAssistanceType`. */
    public static function assistanceTypes(ResolveAssistanceTypeResult $result): string
    {
        $html = CHtml::tag('option', ['value' => ''], CHtml::encode('Selecione o Tipo de Atendimento'), true);
        foreach ($result->typeOptions as $option) {
            $html .= self::option((string) $option['value'], $option['label'], $option['selected']);
        }

        return json_encode(['html' => $html, 'val' => $result->postedType]);
    }

    /** `actionUpdateAssistanceTypeDependencies`. */
    public static function assistanceTypeDependencies(ResolveAssistanceTypeResult $result): string
    {
        $modality = CHtml::tag('option', ['value' => ''], CHtml::encode('Selecione a Modalidade'), true);
        foreach ($result->modalities as $option) {
            $modality .= self::option((string) $option['value'], $option['label'], $option['selected']);
        }

        $stage = CHtml::tag('option', ['value' => ''], 'Selecione a Etapa de Ensino', true);
        foreach ($result->stages as $option) {
            $stage .= self::option((string) $option['id'], $option['name'], $option['selected']);
        }

        return json_encode([
            'Stage' => $stage,
            'MaisEdu' => $result->maisEdu,
            'Modality' => $modality,
            'AeeActivity' => $result->aeeActivity,
            'StageEmpty' => $result->stageEmpty,
        ]);
    }

    /** `actionUpdateComplementaryActivity`: o texto das `<option>`, sem JSON. */
    public static function complementaryActivities(ListComplementaryActivitiesResult $result): string
    {
        $html = CHtml::tag('option', ['value' => ''], CHtml::encode('Selecione a atividade complementar'), true);
        foreach ($result->options as $option) {
            $html .= CHtml::tag('option', ['value' => (string) $option['id']], CHtml::encode($option['name']), true);
        }

        return $html;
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

    private static function option(string $value, string $label, bool $selected): string
    {
        $mark = $selected ? 'selected' : 'deselected';

        return CHtml::tag('option', ['value' => $value, $mark => $mark], CHtml::encode($label), true);
    }
}
