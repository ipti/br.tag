<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\GoldenMaster;

use CDbCriteria;
use CHtml;
use CHttpException;
use CJSON;
use Classroom;
use EdcensoComplementaryActivityType;
use EdcensoStageVsModality;
use GradeRules;
use RuntimeException;
use SchoolConfiguration;
use SchoolStructure;
use Throwable;
use Yii;

use function array_column;
use function array_key_exists;
use function count;
use function ctype_digit;
use function get_class;
use function in_array;
use function is_scalar;
use function is_string;
use function json_decode;
use function json_encode;
use function ksort;
use function ob_end_clean;
use function ob_get_clean;
use function ob_get_level;
use function ob_start;
use function preg_match_all;
use function preg_replace_callback;
use function restore_error_handler;
use function set_error_handler;
use function sprintf;
use function strpos;
use function strval;
use function substr;

use const E_DEPRECATED;
use const E_USER_DEPRECATED;
use const JSON_THROW_ON_ERROR;
use const PREG_PATTERN_ORDER;

/**
 * Copia literal e comentada das seis consultas AJAX do formulario da turma em
 * `app/modules/classroom/controllers/DefaultController.php` (R4-CLASSROOM-09), no estado atual (ja com o SEC-1):
 *
 * - `actionGetGradesRulesClassroom` (L78-118), com `loadClassroomOfSession` (L838-850);
 * - `actionGetAssistanceType` (L120-161);
 * - `actionUpdateComplementaryActivity` (L163-190);
 * - `actionUpdateAssistanceTypeDependencies` (L192-239);
 * - `actionUpdateTime` (L860-881);
 * - `actionUpdateDisciplinesAndCalendars` (L883-906).
 *
 * As actions respondem com `echo`; o runner captura o que elas imprimiriam (`ob_start`) e grava o texto EXATO, sem
 * reformatar o JSON. As adaptacoes sao so duas: (1) o `$_POST` e a sessao falsa (`user->school` e `user->year`) sao
 * preparados por cenario; (2) `CHttpException` vira status e mensagem, e um erro qualquer vira `exception` (a action
 * "derrubada" e um cenario gravado, nao um erro do teste). Nenhuma logica de negocio nova.
 *
 * Para o snapshot ser estavel entre execucoes, os ids gerados pelo banco (regras de nota e calendarios) saem trocados
 * por rotulos, tanto no texto cru (so os digitos do id, a estrutura do JSON fica como a action devolveu) quanto no JSON
 * decodificado. Os ids dos catalogos (`edcenso_*`) sao fixos e ficam como estao.
 *
 * Tres das seis consultas (`getAssistanceType`, `updateAssistanceTypeDependencies`, `updateComplementaryActivity`) nao
 * tem chamador conhecido (candidatas a remocao, sem decisao): entram como estao.
 */
final class LegacyFormLookupsRunner
{
    private const string INVALID_REQUEST = 'Requisição inválida.';

    /**
     * @param array<string, array<int, string>> $labels rotulos dos ids gerados (`gradeRule`, `calendar`)
     */
    public function __construct(private readonly array $labels)
    {
        // Equivale ao `WizardModule::init()` (que o harness nao executa): `SchoolConfiguration` mora no modulo wizard.
        Yii::import('application.modules.wizard.models.*');
    }

    /**
     * @param list<array<string, mixed>> $scenarios cada um com `key`, `rule`, `action`, `school`, `year`, `post` (o
     *        `$_POST` real) e `request` (a descricao do `$_POST` para o snapshot, com rotulos no lugar de ids)
     * @return array<string, array<string, mixed>>
     */
    public function runAll(array $scenarios): array
    {
        $output = [];
        foreach ($scenarios as $scenario) {
            /** @var string $key */
            $key = $scenario['key'];
            $output[$key] = $this->runScenario($scenario);
        }

        ksort($output);

        return $output;
    }

    /**
     * @param array<string, mixed> $scenario
     * @return array<string, mixed>
     */
    private function runScenario(array $scenario): array
    {
        /** @var string $action */
        $action = $scenario['action'];
        /** @var string $school */
        $school = $scenario['school'];
        /** @var int $year */
        $year = $scenario['year'];
        /** @var array<int|string, mixed> $post */
        $post = $scenario['post'];

        $user = Yii::app()->user;
        $user->school = $school;
        $user->year = $year;

        $originalPost = $_POST;
        $_POST = $post;

        $status = 200;
        $error = null;
        $exception = null;
        $warnings = [];
        $raw = '';

        $obLevel = ob_get_level();
        set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
            if (($severity & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0) {
                return true;
            }
            $warnings[] = $message;

            return true;
        });
        ob_start();

        try {
            $this->dispatch($action);
        } catch (CHttpException $e) {
            $status = $e->statusCode;
            $error = $e->getMessage();
        } catch (Throwable $e) {
            // A action "derrubada" (por exemplo, sem SchoolConfiguration) e um cenario gravado.
            $status = 500;
            $exception = ['class' => get_class($e), 'message' => $e->getMessage()];
        } finally {
            $raw = (string) ob_get_clean();
            while (ob_get_level() > $obLevel) {
                ob_end_clean();
            }
            restore_error_handler();
            $_POST = $originalPost;
        }

        return [
            'action' => $action,
            'rule' => $scenario['rule'],
            'request' => $scenario['request'],
            'session' => ['school' => $school, 'year' => $year],
            'result' => [
                'status' => $status,
                'error' => $error,
                'exception' => $exception,
                'warnings' => $warnings,
                'raw' => $this->labelRaw($action, $raw),
                'decoded' => $this->decoded($action, $raw),
                'summary' => $this->summary($action, $raw),
            ],
        ];
    }

    private function dispatch(string $action): void
    {
        match ($action) {
            'actionGetGradesRulesClassroom' => $this->actionGetGradesRulesClassroom(),
            'actionGetAssistanceType' => $this->actionGetAssistanceType(),
            'actionUpdateAssistanceTypeDependencies' => $this->actionUpdateAssistanceTypeDependencies(),
            'actionUpdateComplementaryActivity' => $this->actionUpdateComplementaryActivity(),
            'actionUpdateTime' => $this->actionUpdateTime(),
            'actionUpdateDisciplinesAndCalendars' => $this->actionUpdateDisciplinesAndCalendars(),
            default => throw new RuntimeException('Action desconhecida no runner: ' . $action),
        };
    }

    // ------------------------------------------------------------------
    // Copia literal das actions (as unicas diferencas estao descritas na nota da classe)
    // ------------------------------------------------------------------

    /** Copia literal de DefaultController::actionGetGradesRulesClassroom (L78-118). */
    private function actionGetGradesRulesClassroom(): void
    {
        $classroomId = Yii::app()->request->getPost('classroom_id');
        if ($classroomId !== null && $classroomId !== '') {
            $this->loadClassroomOfSession($classroomId);
        }

        $criteria = new CDbCriteria();
        $criteria->alias = 'gr';
        $criteria->join = '
        join classroom_vs_grade_rules cvgr on cvgr.grade_rules_fk = gr.id
        join classroom c on c.id = cvgr.classroom_fk';
        $criteria->condition = 'c.id = :classroomId';
        $criteria->params = [':classroomId' => $classroomId];
        $selectedOptions = GradeRules::model()->findAll($criteria);

        $allOptions = GradeRules::model()->findAllByAttributes(['school_year' => Yii::app()->user->year]);

        $response = [
            'selected' => [],
            'available' => [],
        ];

        foreach ($selectedOptions as $option) {
            $response['selected'][] = [
                'id' => $option->id,
                'name' => CHtml::encode($option->name),
            ];
        }

        foreach ($allOptions as $option) {
            if (!in_array($option->id, array_column($response['selected'], 'id'))) {
                $response['available'][] = [
                    'id' => $option->id,
                    'name' => CHtml::encode($option->name),
                ];
            }
        }

        echo CJSON::encode($response);
    }

    /** Copia literal de DefaultController::actionGetAssistanceType (L120-161). */
    private function actionGetAssistanceType(): void
    {
        $classroom = new Classroom();
        $classroom->attributes = $_POST['Classroom'];
        $schoolStructure = SchoolStructure::model()->findByPk(Yii::app()->user->school);
        $result = ['html' => '', 'val' => ''];

        $result['html'] = CHtml::tag('option', ['value' => ''], CHtml::encode('Selecione o Tipo de Atendimento'), true);
        if ($schoolStructure != null) {
            $encode = [
                0 => CHtml::encode('Não se Aplica'),
                1 => CHtml::encode('Classe Hospitalar'),
                2 => CHtml::encode('Unidade de Internação Socioeducativa'),
                3 => CHtml::encode('Unidade Prisional'),
                4 => CHtml::encode('Atividade Complementar'),
                5 => CHtml::encode('Atendimento Educacional Especializado (AEE)')
            ];

            $selected = [
                0 => $classroom->assistance_type == 0 ? 'selected' : 'deselected',
                1 => $classroom->assistance_type == 1 ? 'selected' : 'deselected',
                2 => $classroom->assistance_type == 2 ? 'selected' : 'deselected',
                3 => $classroom->assistance_type == 3 ? 'selected' : 'deselected',
                4 => $classroom->assistance_type == 4 ? 'selected' : 'deselected',
                5 => $classroom->assistance_type == 5 ? 'selected' : 'deselected'
            ];

            for ($i = 0; $i <= 3; $i++) {
                $result['html'] .= CHtml::tag('option', ['value' => "$i", $selected[$i] => $selected[$i]], $encode[$i], true);
            }
            if ($schoolStructure->complementary_activities == 1 || $schoolStructure->complementary_activities == 2) {
                $result['html'] .= CHtml::tag('option', ['value' => '4', $selected[4] => $selected[4]], $encode[4], true);
            }
            if ($schoolStructure->aee == 1 || $schoolStructure->aee == 2) {
                $result['html'] .= CHtml::tag('option', ['value' => '5', $selected[5] => $selected[5]], $encode[5], true);
            }
        }
        $result['val'] = $classroom->assistance_type;
        echo json_encode($result);
    }

    /** Copia literal de DefaultController::actionUpdateComplementaryActivity (L163-190). */
    private function actionUpdateComplementaryActivity(): void
    {
        $classroom = new Classroom();
        $classroom->attributes = $_POST['Classroom'];
        $id1 = $classroom->complementary_activity_type_1;
        $id2 = $classroom->complementary_activity_type_2;
        $id3 = $classroom->complementary_activity_type_3;
        $id4 = $classroom->complementary_activity_type_4;
        $id5 = $classroom->complementary_activity_type_5;
        $id6 = $classroom->complementary_activity_type_6;

        $selectedIds = [];
        foreach ([$id1, $id2, $id3, $id4, $id5, $id6] as $selectedId) {
            if (is_scalar($selectedId) && ctype_digit((string) $selectedId)) {
                $selectedIds[] = (int) $selectedId;
            }
        }
        $criteria = new CDbCriteria();
        $criteria->addNotInCondition('id', $selectedIds);

        $data = EdcensoComplementaryActivityType::model()->findAll($criteria);
        $data = CHtml::listData($data, 'id', 'name');

        echo CHtml::tag('option', ['value' => ''], CHtml::encode('Selecione a atividade complementar'), true);
        foreach ($data as $value => $name) {
            echo CHtml::tag('option', ['value' => $value], CHtml::encode($name), true);
        }
    }

    /** Copia literal de DefaultController::actionUpdateAssistanceTypeDependencies (L192-239). */
    private function actionUpdateAssistanceTypeDependencies(): void
    {
        $classroom = new Classroom();
        $classroom->attributes = $_POST['Classroom'];

        $result = ['Stage' => '', 'MaisEdu' => '', 'Modality' => '', 'AeeActivity' => ''];

        $at = $classroom->assistance_type;

        $result['MaisEdu'] = $at == 1 || $at == 5;
        $result['AeeActivity'] = $at != 5;
        $modality = $at != 4 || $at != 5;

        $where = '';
        $result['Modality'] = CHtml::tag('option', ['value' => ''], CHtml::encode('Selecione a Modalidade'), true);

        if ($result['MaisEdu']) {
            $where = '(id<4 || id>38) && id!=38 && id!=41 && id!=56';
        }

        if ($modality) {
            $result['Modality'] .= CHtml::tag('option', ['value' => '1', $classroom->modality == 1 ? 'selected' : 'deselected' => $classroom->modality == 1 ? 'selected' : 'deselected'], CHtml::encode('Ensino Regular'), true);
            $result['Modality'] .= CHtml::tag('option', ['value' => '2', $classroom->modality == 2 ? 'selected' : 'deselected' => $classroom->modality == 2 ? 'selected' : 'deselected'], CHtml::encode('Educação Especial - Modalidade Substitutiva'), true);
            $result['Modality'] .= CHtml::tag('option', ['value' => '3', $classroom->modality == 3 ? 'selected' : 'deselected' => $classroom->modality == 3 ? 'selected' : 'deselected'], CHtml::encode('Educação de Jovens e Adultos (EJA)'), true);
        }

        $result['StageEmpty'] = false;
        if ($at == 0 || $at == 1) {
            $data = EdcensoStageVsModality::model()->findAll($where);
        } elseif ($at == 2 || $at == 3) {
            $data = EdcensoStageVsModality::model()->findAll('id!=1 && id!=2 && id!=3 && id!=56 ' . strval($where));
        } else {
            $data = [];
            $result['StageEmpty'] = true;
        }

        $data = CHtml::listData($data, 'id', 'name');

        $result['Stage'] = CHtml::tag('option', ['value' => ''], 'Selecione a Etapa de Ensino', true);

        foreach ($data as $value => $name) {
            $result['Stage'] .= CHtml::tag('option', ['value' => $value, $classroom->edcenso_stage_vs_modality_fk == $value ? 'selected' : 'deselected' => $classroom->edcenso_stage_vs_modality_fk == $value ? 'selected' : 'deselected'], CHtml::encode($name), true);
        }

        echo json_encode($result);
    }

    /** Copia literal de DefaultController::actionUpdateTime (L860-881). */
    private function actionUpdateTime(): void
    {
        $return = ['first' => ':', 'last' => ':'];
        if (isset($_POST['Classroom']['turn'])) {
            $turn = $_POST['Classroom']['turn'];
            $config = SchoolConfiguration::model()->findByAttributes(['school_inep_id_fk' => Yii::app()->user->school]);
            if ($turn == 'M') {
                $return['first'] = $config->morning_initial;
                $return['last'] = $config->morning_final;
            } elseif ($turn == 'T') {
                $return['first'] = $config->afternoom_initial;
                $return['last'] = $config->afternoom_final;
            } elseif ($turn == 'N') {
                $return['first'] = $config->night_initial;
                $return['last'] = $config->night_final;
            } elseif ($turn == 'I') {
                $return['first'] = $config->allday_initial;
                $return['last'] = $config->allday_final;
            }
        }
        echo json_encode($return);
    }

    /** Copia literal de DefaultController::actionUpdateDisciplinesAndCalendars (L883-906). */
    private function actionUpdateDisciplinesAndCalendars(): void
    {
        $stageId = $_POST['id'] ?? null;
        if (!is_scalar($stageId) || !ctype_digit((string) $stageId)) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }
        $stageId = (int) $stageId;

        $disciplines = Yii::app()->db->createCommand('
                select ed.id, ed.name from curricular_matrix cm
                join edcenso_discipline ed on ed.id = cm.discipline_fk
                where cm.stage_fk = :id and cm.school_year = :year')
            ->bindParam(':id', $stageId)->bindParam(':year', Yii::app()->user->year)->queryAll();

        $calendars = Yii::app()->db->createCommand('
                select c.id, c.title from calendar c
                join calendar_stages cs on (c.id = cs.calendar_fk)
                where cs.stage_fk = :id and c.school_year = :year')
            ->bindParam(':id', $stageId)->bindParam(':year', Yii::app()->user->year)->queryAll();

        // Falso positivo que já existia no controller: resposta JSON de consultas com bind; o json_encode escapa o conteúdo.
        // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
        echo json_encode(['disciplines' => $disciplines, 'calendars' => $calendars]);
    }

    /** Copia literal de DefaultController::loadClassroomOfSession (L838-850). */
    private function loadClassroomOfSession($id)
    {
        if (!is_scalar($id) || !ctype_digit((string) $id)) {
            throw new CHttpException(400, self::INVALID_REQUEST);
        }

        $classroom = Classroom::model()->findByPk((int) $id);
        if ($classroom === null || (string) $classroom->school_inep_fk !== (string) Yii::app()->user->school) {
            throw new CHttpException(404, 'The requested page does not exist.');
        }

        return $classroom;
    }

    // ------------------------------------------------------------------
    // Serializacao (ids gerados trocados por rotulos; o texto cru mantem a estrutura devolvida)
    // ------------------------------------------------------------------

    /**
     * Texto exato devolvido pela action; so os digitos dos ids gerados (regras de nota e calendarios) viram `<rotulo>`.
     */
    private function labelRaw(string $action, string $raw): string
    {
        if ($action === 'actionGetGradesRulesClassroom') {
            return $this->replaceIds($raw, 'gradeRule');
        }
        if ($action === 'actionUpdateDisciplinesAndCalendars') {
            // So o que vem depois de "calendars": os ids de `disciplines` sao do catalogo e ficam como estao.
            $position = strpos($raw, '"calendars":');
            if ($position === false) {
                return $raw;
            }

            return substr($raw, 0, $position) . $this->replaceIds(substr($raw, $position), 'calendar');
        }

        return $raw;
    }

    private function replaceIds(string $text, string $type): string
    {
        return (string) preg_replace_callback(
            '/"id":("?)(\d+)\1/',
            function (array $match) use ($type): string {
                return '"id":' . $match[1] . '<' . $this->label($type, (int) $match[2]) . '>' . $match[1];
            },
            $text
        );
    }

    /**
     * JSON decodificado, so para leitura (o texto cru e a fonte de verdade); so das consultas pequenas.
     *
     * @return array<string, mixed>|null
     */
    private function decoded(string $action, string $raw): ?array
    {
        $readable = [
            'actionGetGradesRulesClassroom' => ['selected' => 'gradeRule', 'available' => 'gradeRule'],
            'actionUpdateTime' => [],
            'actionUpdateDisciplinesAndCalendars' => ['calendars' => 'calendar'],
        ];
        if (!array_key_exists($action, $readable) || $raw === '') {
            return null;
        }

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        foreach ($readable[$action] as $key => $type) {
            /** @var list<array<string, mixed>> $items */
            $items = $decoded[$key];
            foreach ($items as $index => $item) {
                $items[$index]['id'] = $this->label($type, (int) $item['id']);
            }
            $decoded[$key] = $items;
        }
        ksort($decoded);

        return $decoded;
    }

    /**
     * Resumo derivado do texto cru, so para facilitar a leitura do snapshot das listas de `<option>`.
     *
     * @return array<string, mixed>|null
     */
    private function summary(string $action, string $raw): ?array
    {
        if ($raw === '') {
            return null;
        }

        if ($action === 'actionUpdateComplementaryActivity') {
            return ['option_values' => $this->optionValues($raw, false)];
        }

        if ($action === 'actionUpdateAssistanceTypeDependencies' || $action === 'actionGetAssistanceType') {
            /** @var array<string, mixed> $decoded */
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            $summary = [];
            foreach (['Stage', 'Modality', 'html'] as $field) {
                if (is_string($decoded[$field] ?? null)) {
                    $summary[$field === 'html' ? 'type_option_values' : strtolower($field) . '_option_values'] = $this->optionValues($decoded[$field], true);
                }
            }
            ksort($summary);

            return $summary;
        }

        return null;
    }

    /**
     * Valores dos `<option>`; na lista de atividades complementares (170 itens do catalogo, mais a opcao vazia) so o total e os valores do
     * dataset (10101, 10102, 10103, 10999, 11001, 11002) entram, para o resumo nao repetir o catalogo.
     *
     * @return list<string>|array<string, mixed>
     */
    private function optionValues(string $html, bool $all): array
    {
        preg_match_all('/<option value="([^"]*)"/', $html, $matches, PREG_PATTERN_ORDER);
        /** @var list<string> $values */
        $values = $matches[1];
        if ($all) {
            return $values;
        }

        $reference = ['10101', '10102', '10103', '10999', '11001', '11002'];

        return [
            'count' => count($values),
            'dataset_values_present' => array_values(array_filter($values, static fn (string $v): bool => in_array($v, $reference, true))),
        ];
    }

    private function label(string $type, int $id): string
    {
        if (!array_key_exists($type, $this->labels) || !array_key_exists($id, $this->labels[$type])) {
            throw new RuntimeException(sprintf('Sem rotulo para %s id %d: o dataset precisa registrar o rotulo.', $type, $id));
        }

        return $this->labels[$type][$id];
    }
}
