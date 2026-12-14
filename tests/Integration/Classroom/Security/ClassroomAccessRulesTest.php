<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\Security;

use PHPUnit\Framework\TestCase;
use Tag\Classroom\Application\BatchUpdateEnrollmentsInput;
use Tag\Classroom\Application\CreateClassroomInput;
use Tag\Classroom\Application\ListClassroomGradeRulesInput;
use Tag\Classroom\Application\ListComplementaryActivitiesInput;
use Tag\Classroom\Application\ListStageAndCalendarOptionsInput;
use Tag\Classroom\Application\ReorderEnrollmentsInput;
use Tag\Classroom\Application\ResolveAssistanceTypeInput;
use Tag\Classroom\Application\UpdateClassroomInput;
use Tag\Classroom\Domain\ClassroomSchoolPolicy;
use Tag\Classroom\Domain\EnrollmentBatchKind;
use Tag\Classroom\Domain\EnrollmentBatchPolicy;
use Tag\Scripts\Inventory\AccessRuleEvaluator;
use Tag\Shared\Exception\ValidationFailedException;

use function array_diff;
use function array_key_last;
use function array_keys;
use function array_values;
use function dirname;
use function file_get_contents;
use function implode;
use function max;
use function min;
use function preg_match;
use function preg_match_all;
use function rtrim;
use function sort;
use function sprintf;
use function str_contains;
use function str_ends_with;
use function strlen;
use function strpos;
use function strtolower;
use function substr;
use function token_get_all;

use const PREG_OFFSET_CAPTURE;

require_once dirname(__DIR__, 4) . '/scripts/lib/Inventory/AccessRuleEvaluator.php';

/**
 * R4-CLASSROOM-01 (SEC-1): o acesso do módulo classroom é decidido por papel em `DefaultController::accessRules()`.
 *
 * Decisões humanas confirmadas (card R4-CLASSROOM-01, passo 2 e perguntas 1 e 4 do épico):
 * - LEITURA  = [SUPERUSER, ADMIN, MANAGER, COORDINATOR, READER];
 * - ESCRITA  = [SUPERUSER, ADMIN, MANAGER, COORDINATOR];
 * - `actionView` e `actionAdmin` são removidas (16 actions), junto com a regra do usuário `admin` e os quatro nomes
 *   mortos (`getcomplementaryactivitytype`, `move`, `updateDisciplines`, `getCalendars`).
 *
 * Não usa banco nem o app Yii: lê o código do controller (como o AccessPolicyCoverageTest) e reaproveita o
 * AccessRuleEvaluator do inventário. Os cards 02 a 04 ajustam o grupo de escrita; para afrouxar o mapa de papéis,
 * mude só as constantes abaixo.
 */
final class ClassroomAccessRulesTest extends TestCase
{
    private const CONTROLLER = 'app/modules/classroom/controllers/DefaultController.php';

    /** @var list<string> */
    private const READ_ROLES = ['ADMIN', 'COORDINATOR', 'MANAGER', 'READER', 'SUPERUSER'];

    /** @var list<string> */
    private const WRITE_ROLES = ['ADMIN', 'COORDINATOR', 'MANAGER', 'SUPERUSER'];

    /** @var list<string> nomes em minúsculas, como o Yii compara */
    private const READ_ACTIONS = [
        'getassistancetype',
        'getgradesrulesclassroom',
        'index',
        'updateassistancetypedependencies',
        'updatecomplementaryactivity',
        'updatedisciplinesandcalendars',
        'updatetime',
    ];

    /** @var list<string> */
    private const REMOVED_ACTIONS = ['view', 'admin'];

    /** @var list<string> */
    private const DEAD_NAMES = ['getcomplementaryactivitytype', 'move', 'updatedisciplines', 'getcalendars'];

    private const EXPECTED_ACTION_COUNT = 16;

    public function testTheRulesEndWithAnExplicitDenyForEveryone(): void
    {
        $rules = $this->rules();
        self::assertNotSame([], $rules);

        $last = $rules[array_key_last($rules)];
        self::assertSame('deny', $last['directive']);
        self::assertNull($last['actions'], 'O deny final vale para todas as actions (sem lista de actions).');
        self::assertSame(['*'], $last['users']);
    }

    public function testEveryActionNameInTheRulesExistsInTheController(): void
    {
        $existing = $this->controllerActions();
        $listed = [];
        foreach ($this->rules() as $rule) {
            foreach ($rule['actions'] ?? [] as $name) {
                $listed[] = $name;
            }
        }

        self::assertNotSame([], $listed);
        self::assertSame(
            [],
            array_values(array_diff($listed, $existing)),
            'Nomes na accessRules() sem action no controller (o Yii compara em minúsculas): '
            . implode(', ', array_diff($listed, $existing)),
        );
        foreach (self::DEAD_NAMES as $dead) {
            self::assertNotContains($dead, $listed, sprintf('O nome morto "%s" saiu da regra.', $dead));
        }
    }

    public function testEveryActionOfTheControllerIsCoveredByARuleBeforeTheDeny(): void
    {
        $listed = [];
        foreach ($this->rules() as $rule) {
            if ($rule['directive'] === 'allow') {
                foreach ($rule['actions'] ?? [] as $name) {
                    $listed[] = $name;
                }
            }
        }

        self::assertSame(
            [],
            array_values(array_diff($this->controllerActions(), $listed)),
            'Action do controller que nenhuma regra allow cobre (cairia no deny).',
        );
    }

    public function testTheControllerKeepsTheSixteenActionsAfterRemovingViewAndAdmin(): void
    {
        self::assertCount(self::EXPECTED_ACTION_COUNT, $this->controllerActions());
    }

    public function testViewAndAdminAreGoneFromTheControllerAndFromTheRules(): void
    {
        $source = $this->source();
        foreach (self::REMOVED_ACTIONS as $name) {
            self::assertNotContains($name, $this->controllerActions(), sprintf('actionView/actionAdmin: "%s" deve sair do controller.', $name));
            self::assertSame(0, preg_match('/function\s+action' . $name . '\s*\(/i', $source));
            foreach ($this->rules() as $rule) {
                self::assertNotContains($name, $rule['actions'] ?? [], sprintf('"%s" deve sair da accessRules().', $name));
            }
        }
    }

    public function testNoRuleReliesOnTheUsernameAdmin(): void
    {
        foreach ($this->rules() as $rule) {
            self::assertNotContains('admin', $rule['users'] ?? [], "A regra do usuário 'admin' (nome de usuário) foi removida.");
        }
    }

    public function testTheReadGroupHasTheSevenFormQueryActionsAndTheDecidedRoles(): void
    {
        $group = $this->groupByRoles(self::READ_ROLES);

        self::assertNotNull($group, 'Falta a regra allow de leitura com os papéis ' . implode(', ', self::READ_ROLES) . '.');
        self::assertSame(self::READ_ACTIONS, $this->sorted($group['actions'] ?? []));
        self::assertSame(['@'], $group['users']);
    }

    public function testTheWriteGroupHasEveryOtherActionAndTheDecidedRoles(): void
    {
        $group = $this->groupByRoles(self::WRITE_ROLES);

        self::assertNotNull($group, 'Falta a regra allow de escrita com os papéis ' . implode(', ', self::WRITE_ROLES) . '.');
        self::assertSame(['@'], $group['users']);

        $expected = $this->sorted(array_values(array_diff($this->controllerActions(), self::READ_ACTIONS)));
        self::assertSame($expected, $this->sorted($group['actions'] ?? []), 'As demais actions ficam no grupo de escrita.');
        foreach (self::READ_ACTIONS as $readAction) {
            self::assertNotContains($readAction, $group['actions'] ?? [], 'Action de leitura não deve estar só no grupo de escrita.');
        }
    }

    public function testReaderIsNeverGrantedAWriteAction(): void
    {
        foreach ($this->rules() as $rule) {
            if ($rule['directive'] !== 'allow') {
                continue;
            }
            $actions = $rule['actions'] ?? [];
            $writes = array_values(array_diff($actions, self::READ_ACTIONS));
            if ($writes !== []) {
                self::assertNotContains('READER', $rule['roles'], 'READER não pode alcançar actions de escrita: ' . implode(', ', $writes));
            }
        }
    }

    public function testEveryAllowRuleChecksRolesWithTagUtilsAndNeverWithCheckAccessOnTheUser(): void
    {
        foreach ($this->rules() as $rule) {
            if ($rule['directive'] !== 'allow') {
                continue;
            }
            self::assertSame(['@'], $rule['users']);
            self::assertNotSame([], $rule['roles'], 'Toda regra allow precisa de um papel (expression com TagUtils::checkAccess).');
            self::assertStringContainsString('TagUtils::checkAccess(', $rule['expression']);
            self::assertStringNotContainsString('user->checkAccess', $rule['expression']);
        }
    }

    public function testLoadModelDoesNotConcatenateTheIdIntoSql(): void
    {
        $body = $this->methodBody('loadModel');

        // '... = ' . $id  |  "... = $id"  |  conditions montadas com ponto dentro de find*/condition
        self::assertSame(0, preg_match('/find\w*\(\s*[\'"][^\'"]*[\'"]\s*\./', $body), 'findAll/find com SQL concatenado em loadModel.');
        self::assertSame(0, preg_match('/[\'"][^\'"]*(?:_fk|_id)\s*=\s*[\'"]\s*\./', $body), 'Concatenação de id em condição de loadModel.');
        self::assertSame(0, preg_match('/[\'"][^\'"]*=\s*\$\w+[^\'"]*[\'"]/', $body), 'Interpolação de variável em condição de loadModel.');

        // o mesmo padrão do critério de aceite do card, no arquivo todo
        self::assertSame(
            0,
            preg_match("/'classroom_(id_)?fk = ' \\./", $this->source()),
            "git grep -nE \"'classroom_(id_)?fk = ' \\.\" precisa ficar sem resultados.",
        );
    }

    public function testLoadModelValidatesTheIdAndUsesBoundAttributesForTheRelatedLists(): void
    {
        $body = $this->methodBody('loadModel');

        self::assertStringContainsString('ctype_digit', $body, 'loadModel valida o id com ctype_digit antes de consultar (400).');
        self::assertStringContainsString("findAllByAttributes(['classroom_id_fk' =>", $body);
        self::assertStringContainsString("findAllByAttributes(['classroom_fk' =>", $body);
    }

    public function testLoadModelNeverReadsAttributesBeforeTheNullCheckAndScopesTheSchool(): void
    {
        $body = $this->methodBody('loadModel');
        $source = $this->source();

        // a turma de outra escola e o id inexistente viram 404 (o helper privado do card)
        self::assertTrue(str_contains($source, 'loadClassroomOfSession'), 'Falta o helper privado loadClassroomOfSession().');
        self::assertTrue(str_contains($body . $this->methodBody('loadClassroomOfSession'), 'school_inep_fk'), 'A turma de outra escola vira 404.');
        self::assertSame(
            0,
            preg_match('/findByPk\(\$id\);\s*\$complementaryActivitiesArray/', $body),
            'findByPk não pode ser seguido da leitura de atributos sem checar nulo e escola.',
        );
    }

    // ---- R4-CLASSROOM-02 (SEC-2): escola da sessão, JSON validado antes de escrever, saída escapada ----

    public function testCreateAndUpdateNeverLetThePostedSchoolReachTheModel(): void
    {
        // Criação (R4-CLASSROOM-10): o POST não é mais atribuído ao model pela action. O formulário vira
        // CreateClassroomInput, que descarta a escola postada, e o service grava a escola da sessão.
        $body = $this->methodBody('actionCreate');
        self::assertStringNotContainsString("->attributes = \$_POST['Classroom']", $body, 'actionCreate não atribui o POST direto ao model.');
        self::assertStringNotContainsString("\$_POST['Classroom']", $body, 'actionCreate não lê o campo Classroom do POST diretamente.');
        self::assertStringContainsString('CreateClassroomInput::fromArray($_POST)', $body);
        self::assertStringContainsString('setAttributes($result->formAttributes)', $body, 'O model recebe só os atributos devolvidos pelo service.');
        self::assertStringNotContainsString('->school_inep_fk = $_POST', $body);

        $input = (string) file_get_contents(dirname(__DIR__, 4) . '/app/src/Classroom/Application/CreateClassroomInput.php');
        self::assertStringContainsString("unset(\$attributes['school_inep_fk'])", $input, 'CreateClassroomInput descarta school_inep_fk do formulário.');

        $parsed = CreateClassroomInput::fromArray($this->createPost(['school_inep_fk' => '99999999', 'name' => 'Turma']));
        self::assertArrayNotHasKey('school_inep_fk', $parsed->classroom, 'A escola postada não entra nos atributos do model.');
        self::assertSame('99999999', $parsed->postedSchool, 'A escola postada só é guardada para a política a descartar.');
        self::assertSame('11111111', ClassroomSchoolPolicy::forCreation('11111111', $parsed->postedSchool), 'A escola postada nunca vence a da sessão.');

        // Atualização (R4-CLASSROOM-11): a mesma garantia. A action não atribui o POST ao model: o formulário vira
        // UpdateClassroomInput, que descarta a escola postada, e o service mantém a escola gravada da turma.
        $body = $this->methodBody('actionUpdate');
        self::assertStringNotContainsString("->attributes = \$_POST['Classroom']", $body, 'actionUpdate não atribui o POST direto ao model.');
        self::assertStringNotContainsString("\$_POST['Classroom']", $body, 'actionUpdate não lê o campo Classroom do POST diretamente.');
        self::assertStringContainsString('UpdateClassroomInput::fromArray((int) $id, $_POST)', $body);
        self::assertStringContainsString('setAttributes($result->formAttributes)', $body, 'O model recebe só os atributos devolvidos pelo service.');
        self::assertStringNotContainsString('->school_inep_fk = $_POST', $body);

        $updateInput = (string) file_get_contents(dirname(__DIR__, 4) . '/app/src/Classroom/Application/UpdateClassroomInput.php');
        self::assertStringContainsString("unset(\$attributes['school_inep_fk'])", $updateInput, 'UpdateClassroomInput descarta school_inep_fk do formulário.');

        $parsedUpdate = UpdateClassroomInput::fromArray(40, $this->createPost(['school_inep_fk' => '99999999', 'name' => 'Turma']));
        self::assertArrayNotHasKey('school_inep_fk', $parsedUpdate->classroom, 'A escola postada não entra nos atributos do model.');
    }

    public function testCreateWritesTheSchoolOfTheSession(): void
    {
        $root = dirname(__DIR__, 4);
        $service = (string) file_get_contents($root . '/app/src/Classroom/Application/CreateClassroomService.php');
        $policy = (string) file_get_contents($root . '/app/src/Classroom/Domain/ClassroomSchoolPolicy.php');

        self::assertStringContainsString('ClassroomSchoolPolicy::forCreation($user->school, $input->postedSchool)', $service, 'O service decide a escola pela política, com a escola da sessão.');
        self::assertSame(1, preg_match('/\'school_inep_fk\'\s*=>\s*\$school\b/', $service), "O service grava school_inep_fk = a escola resolvida pela política.");
        self::assertStringContainsString('SchoolScope::resolve(true,', $policy, 'A política prende a criação à escola da sessão (SchoolScope::resolve).');

        self::assertSame('11111111', ClassroomSchoolPolicy::forCreation('11111111', '22222222'));
        self::assertSame('11111111', ClassroomSchoolPolicy::forCreation('11111111', null));
        self::assertNull(ClassroomSchoolPolicy::forCreation(null, '22222222'), 'Sem escola na sessão, a postada não é usada.');

        $body = $this->methodBody('actionCreate');
        self::assertStringContainsString('->handle($input, $this->userContext())', $body, 'actionCreate delega a criação ao service com o contexto da sessão.');
    }

    public function testUpdateKeepsTheStoredSchoolInsteadOfThePostedOne(): void
    {
        $root = dirname(__DIR__, 4);
        $service = (string) file_get_contents($root . '/app/src/Classroom/Application/UpdateClassroomService.php');

        // A escola da turma é a gravada: o service nunca monta a coluna school_inep_fk, e os vínculos de professor usam a
        // escola do estado gravado.
        self::assertStringNotContainsString('school_inep_fk', $service, 'O service de atualização nunca grava school_inep_fk.');
        self::assertStringContainsString("(string) \$state['school'] !== (string) \$user->school", $service, 'A turma de outra escola vira 404 também no service (SEC-2).');
        self::assertStringContainsString("validateForUpdate(\$input->classroomId, \$state['school']", $service);
        self::assertStringContainsString("replaceAll(\$input->classroomId, \$state['school']", $service);

        // E a action só chega ao service depois de carregar a turma da escola da sessão (400 id malformado, 404 outra escola).
        $body = $this->methodBody('actionUpdate');
        $load = strpos($body, '$this->loadModel($id, $this->modelClassroom)');
        $handle = strpos($body, '->handle(');
        self::assertNotFalse($load, 'actionUpdate carrega a turma pelo loadModel (loadClassroomOfSession).');
        self::assertNotFalse($handle, 'actionUpdate chama o service.');
        self::assertLessThan($handle, $load, 'A turma da escola da sessão é carregada ANTES de chamar o service que grava.');
        self::assertStringContainsString('->handle($input, $this->userContext())', $body, 'actionUpdate delega a atualização ao service com o contexto da sessão.');
    }

    public function testUpdateValidatesBothJsonPayloadsWith400BeforeAnyWrite(): void
    {
        $body = $this->methodBody('actionUpdate');
        self::assertNull($this->firstWritePosition($body), 'actionUpdate não grava: delete/save/update ficam no service.');

        $parse = strpos($body, 'UpdateClassroomInput::fromArray(');
        $handle = strpos($body, '->handle(');
        self::assertNotFalse($parse, 'actionUpdate monta o UpdateClassroomInput (que valida os dois JSON).');
        self::assertNotFalse($handle, 'actionUpdate chama o service (a escrita).');
        self::assertLessThan($handle, $parse, 'O JSON é validado ANTES de chamar o service que grava.');

        $guard = substr($body, (int) $parse, (int) $handle - (int) $parse);
        self::assertSame(1, preg_match('/catch\s*\(\s*ValidationFailedException\b/', $guard), 'A falha de validação do JSON é capturada antes de gravar.');
        self::assertSame(1, preg_match('/CHttpException\(\s*400/', $guard), 'JSON inválido responde 400 antes de gravar.');

        foreach (['disciplines', 'teachingData'] as $field) {
            foreach (['not json', '"texto"', '42', 'null'] as $invalid) {
                $post = $this->createPost([]);
                $post[$field] = $invalid;
                try {
                    UpdateClassroomInput::fromArray(40, $post);
                    self::fail("$field = $invalid deveria ser rejeitado.");
                } catch (ValidationFailedException $e) {
                    self::assertArrayHasKey($field, $e->errors());
                }
            }
        }

        $post = $this->createPost([]);
        $post['teachingData'] = '["texto"]';
        $this->expectException(ValidationFailedException::class);
        UpdateClassroomInput::fromArray(40, $post);
    }

    public function testCreateValidatesBothJsonPayloadsWith400BeforeSaving(): void
    {
        $body = $this->methodBody('actionCreate');
        $parse = strpos($body, 'CreateClassroomInput::fromArray(');
        $handle = strpos($body, '->handle(');
        self::assertNotFalse($parse, 'actionCreate monta o CreateClassroomInput (que valida os dois JSON).');
        self::assertNotFalse($handle, 'actionCreate chama o service (a escrita).');
        self::assertLessThan($handle, $parse, 'O JSON é validado ANTES de chamar o service que grava.');

        $guard = substr($body, (int) $parse, (int) $handle - (int) $parse);
        self::assertSame(1, preg_match('/catch\s*\(\s*ValidationFailedException\b/', $guard), 'A falha de validação do JSON é capturada antes de gravar.');
        self::assertSame(1, preg_match('/CHttpException\(\s*400/', $guard), 'JSON inválido responde 400 antes de gravar.');

        $input = (string) file_get_contents(dirname(__DIR__, 4) . '/app/src/Classroom/Application/CreateClassroomInput.php');
        self::assertSame(1, preg_match('/is_array\(\s*\$disciplines\s*\)/', $input), 'disciplines que não vira array é rejeitado.');
        self::assertSame(1, preg_match('/is_array\(\s*\$decoded\s*\)/', $input), 'teachingData que não vira array é rejeitado.');

        foreach (['disciplines', 'teachingData'] as $field) {
            foreach (['not json', '"texto"', '42', 'null'] as $invalid) {
                $post = $this->createPost([]);
                $post[$field] = $invalid;
                try {
                    CreateClassroomInput::fromArray($post);
                    self::fail("$field = $invalid deveria ser rejeitado.");
                } catch (ValidationFailedException $e) {
                    self::assertArrayHasKey($field, $e->errors());
                }
            }
        }

        $post = $this->createPost([]);
        $post['teachingData'] = '["texto"]';
        $this->expectException(ValidationFailedException::class);
        CreateClassroomInput::fromArray($post);
    }

    /**
     * @param array<string, mixed> $classroom
     *
     * @return array<string, mixed>
     */
    private function createPost(array $classroom): array
    {
        return [
            'Classroom' => $classroom,
            'teachingData' => '[]',
            'disciplines' => '{}',
            'events' => '[]',
        ];
    }

    public function testTheFormEncodesEveryNameLabelStageStudentStatusAndOrder(): void
    {
        $form = $this->formSource();

        $needles = [
            "\$model->instructorFk->name",
            "\$teachingMatrix->curricularMatrixFk->disciplineFk->name",
            "\$disciplinesLabels[\$disciplineId]",
            "\$roleName[\$model->role]",
            "\$stage->name",
            "\$enrollment['studentName']",
            "\$enrollment['status']",
            "\$enrollment['daily_order']",
            "\$enrollment['dailyOrder']",
            "\$enrollment['enrollmentId']",
        ];

        $raw = [];
        foreach ($needles as $needle) {
            $offset = 0;
            $found = 0;
            while (($pos = strpos($form, $needle, $offset)) !== false) {
                $found++;
                $prefix = rtrim(substr($form, max(0, $pos - 60), min(60, $pos)));
                // o id da matrícula em createUrl vira parâmetro de URL (codificado pelo Yii), não HTML
                $isUrlParam = str_ends_with($prefix, "'enrollment_id' =>");
                if (!str_ends_with($prefix, 'CHtml::encode(') && !$isUrlParam) {
                    $raw[] = $needle . ' (offset ' . $pos . ')';
                }
                $offset = $pos + strlen($needle);
            }
            self::assertGreaterThan(0, $found, "O formulário imprime $needle; se saiu, ajuste a lista do teste.");
        }

        self::assertSame([], $raw, "Impressões sem CHtml::encode em _form.php:\n" . implode("\n", $raw));
    }

    /**
     * R4-CLASSROOM-19: os dados do formulário vão num `TFrontend::jsonScript` (que codifica com JSON_HEX_TAG, JSON_HEX_AMP,
     * JSON_HEX_APOS e JSON_HEX_QUOT) e o `_form.php` não tem mais `<script>` inline nem `var x = json_encode(...)`.
     */
    public function testTheFormHandsEveryJsonVariableToTheScriptThroughJsonScript(): void
    {
        $form = $this->formSource();

        self::assertSame(0, preg_match('/<script\b/i', $form), 'O _form.php não pode ter <script> inline.');
        self::assertSame(0, preg_match('/var\s+\w+\s*=\s*<\?=/', $form), 'O _form.php não pode montar `var x = <?= ... ?>`.');
        self::assertSame(
            1,
            preg_match('/<\?=\s*TFrontend::jsonScript\(\s*\'classroom-form-config\'/', $form),
            'Os dados do formulário saem por TFrontend::jsonScript(\'classroom-form-config\', ...).',
        );

        foreach (['teachingData', 'disciplines', 'multiStages', 'alternanciaRestrictedStages'] as $key) {
            self::assertSame(
                1,
                preg_match('/\'' . $key . '\'\s*=>\s*\$/', $form),
                "O jsonScript do formulário leva a chave '$key'.",
            );
        }

        self::assertStringNotContainsString('teachingDataNames', $form, 'A lista de todos os professores não vai mais para a página.');
    }

    private function formSource(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 4) . '/app/modules/classroom/views/default/_form.php');
    }

    /**
     * Posição da primeira escrita (delete/save) no corpo de uma action.
     */
    private function firstWritePosition(string $body): ?int
    {
        $first = null;
        foreach (['->delete()', '->save(', '->saveAttributes(', '->insert(', '->update('] as $call) {
            $pos = strpos($body, $call);
            if ($pos !== false && ($first === null || $pos < $first)) {
                $first = $pos;
            }
        }

        return $first;
    }

    private function source(): string
    {
        static $source = null;
        if ($source === null) {
            $source = (string) file_get_contents(dirname(__DIR__, 4) . '/' . self::CONTROLLER);
        }

        return $source;
    }

    /**
     * @return list<string> nomes das actions em minúsculas, sem o prefixo `action`
     */
    private function controllerActions(): array
    {
        preg_match_all('/function\s+action(\w+)\s*\(/i', $this->source(), $matches);
        $names = [];
        foreach ($matches[1] as $name) {
            $names[] = strtolower($name);
        }

        return $this->sorted($names);
    }

    /**
     * @return list<array{directive: string, actions: ?list<string>, users: ?list<string>, roles: list<string>, expression: string}>
     */
    private function rules(): array
    {
        static $rules = null;
        if ($rules !== null) {
            return $rules;
        }

        $body = $this->methodBody('accessRules');
        $parsed = AccessRuleEvaluator::parseAccessRules(token_get_all('<?php ' . $body));
        self::assertTrue($parsed['parseable'], 'accessRules() precisa ser legível estaticamente (arrays literais).');

        // As expressions, na ordem em que aparecem: cada regra com `expression` consome a próxima.
        preg_match_all('/[\'"]expression[\'"]\s*=>\s*([\'"])(.*?)\1\s*[,\]]/s', $body, $expr);
        $expressions = $expr[2];
        $next = 0;

        $result = [];
        foreach ($parsed['rules'] as $rule) {
            $expression = '';
            if ($rule['hasExpression']) {
                $expression = $expressions[$next++] ?? '';
            }
            preg_match_all('/TRole::(\w+)/', $expression, $roles);
            $roleNames = $this->sorted($roles[1]);

            $result[] = [
                'directive' => $rule['directive'],
                'actions' => $rule['actions'],
                'users' => $rule['users'],
                'roles' => $roleNames,
                'expression' => $expression,
            ];
        }

        return $rules = $result;
    }

    /**
     * @param list<string> $roles
     * @return ?array{directive: string, actions: ?list<string>, users: ?list<string>, roles: list<string>, expression: string}
     */
    private function groupByRoles(array $roles): ?array
    {
        $wanted = $this->sorted($roles);
        foreach ($this->rules() as $rule) {
            if ($rule['directive'] === 'allow' && $rule['roles'] === $wanted) {
                return $rule;
            }
        }

        return null;
    }

    private function methodBody(string $method): string
    {
        $body = $this->tryMethodBody($method);
        self::assertNotNull($body, "Método $method não encontrado ou sem fechamento.");

        return (string) $body;
    }

    private function tryMethodBody(string $method): ?string
    {
        $source = $this->source();
        if (preg_match('/function\s+' . $method . '\s*\([^)]*\)\s*\{/', $source, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $start = $match[0][1] + strlen($match[0][0]);
        $depth = 1;
        $length = strlen($source);
        for ($i = $start; $i < $length; $i++) {
            if ($source[$i] === '{') {
                $depth++;
            } elseif ($source[$i] === '}') {
                $depth--;
                if ($depth === 0) {
                    return substr($source, $start, $i - $start);
                }
            }
        }

        return null;
    }

    /**
     * R4-CLASSROOM-03 (SEC-3): `delete` só responde a POST (GET dá 400 pelo filtro do Yii, sem executar a action),
     * está no grupo de escrita e a turma vem de `loadModel` (id não numérico 400, outra escola 404).
     */
    public function testDeleteOnlyAcceptsPostAndLoadsTheClassroomOfTheSession(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 4) . '/' . self::CONTROLLER);

        $filters = $this->methodBody('filters');
        self::assertMatchesRegularExpression("/'postOnly \\+ delete'/", $filters, 'filters() precisa de postOnly + delete');
        self::assertStringContainsString("'accessControl'", $filters);

        self::assertTrue(
            str_contains($source, 'public function actionDelete('),
            'o filtro postOnly cita uma action que precisa existir'
        );

        // R4-CLASSROOM-12: a action só carrega a turma da escola da sessão (400 id malformado, 404 outra escola), delega ao
        // service com o contexto da sessão e não grava; o service confere a escola de novo (SEC-2) antes de qualquer escrita.
        $delete = $this->methodBody('actionDelete');
        $load = strpos($delete, '$this->loadClassroomOfSession($id)');
        $handle = strpos($delete, '->handle(');
        self::assertNotFalse($load, 'a turma vem do loadClassroomOfSession (escola da sessão)');
        self::assertNotFalse($handle, 'actionDelete chama o service');
        self::assertLessThan($handle, $load, 'A turma da escola da sessão é carregada ANTES de chamar o service que apaga.');
        self::assertStringContainsString('new DeleteClassroomInput((int) $id)', $delete);
        self::assertStringContainsString('$this->userContext()', $delete, 'o service recebe o contexto da sessão');
        self::assertNull($this->firstWritePosition($delete), 'actionDelete não grava: delete e transação ficam no service.');
        self::assertStringNotContainsString('beginTransaction', $delete, 'actionDelete não abre transação.');
        self::assertSame(1, preg_match('/catch\s*\(\s*NotFoundException\b/', $delete), 'turma de outra escola no service vira 404.');

        $service = (string) file_get_contents(dirname(__DIR__, 4) . '/app/src/Classroom/Application/DeleteClassroomService.php');
        self::assertStringContainsString('(string) $classroom[\'school\'] !== (string) $user->school', $service, 'A turma de outra escola vira 404 também no service (SEC-2).');
        $guard = strpos($service, 'NotFoundException(');
        $write = strpos($service, 'transactional(');
        self::assertNotFalse($guard);
        self::assertNotFalse($write);
        self::assertLessThan($write, $guard, 'A escola é conferida ANTES da transação que apaga.');
    }

    // ---- R4-CLASSROOM-04 (SEC-4): lotes de matrícula e ordem diária só sobre matrículas da turma da escola ----
    //
    // Desde o R4-CLASSROOM-14 os quatro lotes (batchupdate, batchUpdateTotal, batchUpdateTransport, batchupdatEnrollment)
    // são o `BatchUpdateEnrollmentsService`; as garantias do SEC-4 continuam as mesmas e passam a ser conferidas onde
    // vivem agora (o teste lê o fonte sem comentários):
    //  a) action: a turma da URL vem de `loadModel(` (escola da sessão: 400 id malformado, 404 outra escola) ANTES de
    //     `applyEnrollmentBatch(`, que monta o Input do `$_POST` inteiro (nunca itera `$_POST`), chama o service com o
    //     contexto da sessão e traduz 404, 403 e 400. A action não grava nada.
    //  b) `BatchUpdateEnrollmentsInput::fromArray`: só chaves inteiras positivas com valor array (descarta
    //     `YII_CSRF_TOKEN` e o resto).
    //  c) service: confere a escola da turma e valida TUDO (`EnrollmentBatchPolicy::verify`) ANTES de abrir a transação
    //     e de gravar a primeira linha: tudo ou nada.
    //  d) política: id inexistente = 404, matrícula de outra turma = 403, valor fora das opções da tela = 400, nessa
    //     ordem; `public_transport` e `reenrollment` são marcas (presença), sem lista de opções.
    //
    // Desde o R4-CLASSROOM-15, updateDailyOrder e changeEnrollments (`list` do POST) são o `ReorderEnrollmentsService`;
    // as garantias do SEC-4 passam a ser conferidas onde vivem agora:
    //  f) action: as duas chamam `reorderEnrollments(`, que lê `list` com `getPost('list')`, monta o Input, chama o service
    //     com o contexto da sessão e traduz 404, 403 e 400. A action não grava nada.
    //  g) `ReorderEnrollmentsInput::fromArray`: `list` precisa ser array (`is_array(`) e cada item um inteiro positivo
    //     (`ctype_digit(`); inválido = `ValidationFailedException` (400), antes de qualquer leitura de matrícula.
    //  h) política e service: id inexistente = 404 (conferido primeiro), matrículas de mais de uma turma = 403 e turma de
    //     outra escola = 404, TUDO antes de abrir a transação e de gravar a primeira posição.
    //  i) repositório: consulta com parâmetros nomeados (`e.id IN (:id0, ...)`), sem concatenar id.

    private const BATCH_ACTIONS = ['actionBatchupdate', 'actionBatchUpdateTotal', 'actionBatchUpdateTransport', 'actionBatchupdatEnrollment'];

    private const BATCH_VIEWS = ['batchupdate.php', 'batchupdatenrollment.php', 'batchupdatetotal.php', 'batchupdatetransport.php'];

    public function testTheSixBatchActionsAreInTheWriteGroupOnly(): void
    {
        $group = $this->groupByRoles(self::WRITE_ROLES);
        self::assertNotNull($group);
        foreach (['batchupdate', 'batchupdatetotal', 'batchupdatetransport', 'batchupdatenrollment', 'updatedailyorder', 'changeenrollments'] as $name) {
            self::assertContains($name, $group['actions'] ?? [], "$name exige papel de escrita.");
            self::assertNotContains($name, self::READ_ACTIONS);
        }
    }

    public function testBatchActionsLoadTheClassroomOfTheSessionThenDelegateToTheServiceWithoutWriting(): void
    {
        foreach (self::BATCH_ACTIONS as $method) {
            $action = $this->stripComments($this->methodBody($method));
            $load = strpos($action, 'loadModel(');
            $apply = strpos($action, 'applyEnrollmentBatch(');
            self::assertNotFalse($load, "$method: a turma da URL vem de loadModel (escola da sessão).");
            self::assertNotFalse($apply, "$method: o lote vai pelo applyEnrollmentBatch (service).");
            self::assertLessThan($apply, $load, "$method: a turma da escola da sessão é carregada ANTES de aplicar o lote.");

            $body = $this->guardedBody($method);
            self::assertNull($this->firstWritePosition($body), "$method não grava: a gravação é do service.");
            self::assertSame(0, preg_match('/=\s*\$_POST\s*;/', $body), "$method: o corpo inteiro do POST não pode virar a lista de matrículas.");
            self::assertSame(0, preg_match('/foreach\s*\(\s*\$_POST\b/', $body), "$method: não itere \$_POST inteiro.");
            self::assertSame(0, preg_match('/foreach\s*\(\s*Yii::app\(\)->request->getPost\(\s*\)/', $body), "$method: não itere o getPost() inteiro.");
        }
    }

    public function testTheBatchHelperUsesTheSessionContextAndMapsTheThreeRejections(): void
    {
        $helper = $this->stripComments($this->methodBody('applyEnrollmentBatch'));

        self::assertStringContainsString('BatchUpdateEnrollmentsInput::fromArray($kind, (int) $modelClassroom->id, $_POST)', $helper, 'a turma do Input é a da URL, já carregada da escola da sessão.');
        self::assertStringContainsString('$this->userContext()', $helper, 'o service recebe o contexto da sessão.');
        self::assertSame(1, preg_match('/catch\s*\(\s*NotFoundException\b[^{]*\{\s*throw new CHttpException\(\s*404/', $helper), 'id inexistente vira 404.');
        self::assertSame(1, preg_match('/catch\s*\(\s*AccessDeniedException\b[^{]*\{\s*throw new CHttpException\(\s*403/', $helper), 'matrícula de outra turma ou escola vira 403.');
        self::assertSame(1, preg_match('/catch\s*\(\s*ValidationFailedException\b[^{]*\{\s*throw new CHttpException\(\s*400/', $helper), 'valor fora das opções vira 400.');
        self::assertNull($this->firstWritePosition($helper), 'o controller não grava matrículas.');
        self::assertStringNotContainsString('beginTransaction', $helper);
    }

    public function testTheBatchInputKeepsOnlyPositiveIntegerKeysWithArrayValues(): void
    {
        $input = $this->stripComments((string) file_get_contents(dirname(__DIR__, 4) . '/app/src/Classroom/Application/BatchUpdateEnrollmentsInput.php'));
        self::assertSame(1, preg_match('/is_array\(\s*\$fields\s*\)\s*&&\s*is_int\(\s*\$key\s*\)\s*&&\s*\$key\s*>\s*0/', $input), 'só chaves inteiras positivas com valor array.');
        self::assertStringNotContainsString('$_POST', $input);

        $kept = BatchUpdateEnrollmentsInput::fromArray(EnrollmentBatchKind::Reenrollment, 10, [
            'YII_CSRF_TOKEN' => ['escalar-no-codigo-real' => '1'],
            0 => ['reenrollment' => '1'],
            -3 => ['reenrollment' => '1'],
            'abc' => ['reenrollment' => '1'],
            7 => 'texto',
            8 => ['reenrollment' => '1'],
        ]);
        self::assertSame([8], array_keys($kept->fieldsByEnrollment));
    }

    public function testTheServiceValidatesEverythingBeforeTheTransactionAndTheFirstWrite(): void
    {
        $service = $this->stripComments((string) file_get_contents(dirname(__DIR__, 4) . '/app/src/Classroom/Application/BatchUpdateEnrollmentsService.php'));

        $school = strpos($service, '(string) $user->school');
        $verify = strpos($service, 'EnrollmentBatchPolicy::verify(');
        $transaction = strpos($service, 'transactional(');
        $write = strpos($service, '->update(');
        self::assertNotFalse($school, 'o service confere a escola da turma (SEC-2).');
        self::assertNotFalse($verify, 'o service valida o lote inteiro com a política.');
        self::assertNotFalse($transaction, 'o service grava dentro de TransactionManager::transactional.');
        self::assertNotFalse($write, 'o service grava as matrículas.');
        self::assertLessThan($verify, $school, 'a escola é conferida antes da política.');
        self::assertLessThan($transaction, $verify, 'TUDO é validado antes de abrir a transação (tudo ou nada).');
        self::assertLessThan($write, $transaction, 'a gravação fica dentro da transação.');
    }

    public function testThePolicyChecksExistenceThenClassroomThenValuesInThisOrder(): void
    {
        $policy = $this->stripComments((string) file_get_contents(dirname(__DIR__, 4) . '/app/src/Classroom/Domain/EnrollmentBatchPolicy.php'));
        $verify = strpos($policy, 'assertAllExist(array_keys');
        $classroom = strpos($policy, 'assertAllInClassroom($classroomId');
        $values = strpos($policy, 'assertValuesAreOffered($kind');
        self::assertNotFalse($verify);
        self::assertNotFalse($classroom);
        self::assertNotFalse($values);
        self::assertLessThan($classroom, $verify, '404 (existência) antes do 403 (turma).');
        self::assertLessThan($values, $classroom, '403 (turma) antes do 400 (valores).');
        self::assertStringContainsString('throw new NotFoundException', $policy);
        self::assertStringContainsString('throw new AccessDeniedException', $policy);
        self::assertStringContainsString('throw ValidationFailedException::forField', $policy);
        self::assertStringContainsString('in_array((string) $value, $accepted, true)', $policy, 'valores só dentro das listas da tela.');
    }

    public function testBatchActionsOnlyAcceptTheValuesTheScreenOffers(): void
    {
        self::assertSame(['admission_type', 'current_stage_situation'], array_keys(EnrollmentBatchKind::Admission->acceptedValues()));
        self::assertSame(['edcenso_stage_vs_modality_fk', 'status'], array_keys(EnrollmentBatchKind::StageAndStatus->acceptedValues()));
        self::assertSame([], EnrollmentBatchKind::Transport->acceptedValues(), 'public_transport é marca (presença).');
        self::assertSame([], EnrollmentBatchKind::Reenrollment->acceptedValues(), 'reenrollment é marca (presença).');

        $expected = [
            [EnrollmentBatchKind::Admission, [1 => ['admission_type' => '2', 'current_stage_situation' => '0']]],
            [EnrollmentBatchKind::Admission, [1 => ['admission_type' => '1', 'current_stage_situation' => '3']]],
            [EnrollmentBatchKind::StageAndStatus, [1 => ['edcenso_stage_vs_modality_fk' => '3', 'status' => '1']]],
            [EnrollmentBatchKind::StageAndStatus, [1 => ['edcenso_stage_vs_modality_fk' => '15', 'status' => '99']]],
        ];
        foreach ($expected as [$kind, $rows]) {
            try {
                EnrollmentBatchPolicy::assertValuesAreOffered($kind, $rows);
                self::fail('Valor fora das opções da tela precisa ser recusado (400).');
            } catch (ValidationFailedException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testDailyOrderActionsDelegateToTheSharedHelperWithoutWriting(): void
    {
        $modes = ['actionUpdateDailyOrder' => 'ALPHABETICAL', 'actionChangeEnrollments' => 'EXPLICIT'];
        foreach ($modes as $method => $mode) {
            $body = $this->stripComments($this->methodBody($method));
            self::assertStringContainsString("\$this->reorderEnrollments(ReorderEnrollmentsInput::$mode)", $body, "$method: delega ao service pelo helper.");
            self::assertNull($this->firstWritePosition($this->guardedBody($method)), "$method não grava: a gravação é do service.");
        }
    }

    public function testTheDailyOrderHelperReadsTheListUsesTheSessionContextAndMapsTheThreeRejections(): void
    {
        $helper = $this->stripComments($this->methodBody('reorderEnrollments'));

        self::assertSame(1, preg_match('/ReorderEnrollmentsInput::fromArray\(\s*\$mode,\s*Yii::app\(\)->request->getPost\(\s*\'list\'\s*\)/', $helper), "lê a lista com getPost('list') (null cai na validação do Input).");
        self::assertStringContainsString('$this->userContext()', $helper, 'o service recebe o contexto da sessão.');
        self::assertSame(1, preg_match('/catch\s*\(\s*NotFoundException\b[^{]*\{\s*throw new CHttpException\(\s*404/', $helper), 'id inexistente ou turma de outra escola vira 404.');
        self::assertSame(1, preg_match('/catch\s*\(\s*AccessDeniedException\b[^{]*\{\s*throw new CHttpException\(\s*403/', $helper), 'matrículas de duas turmas viram 403.');
        self::assertSame(1, preg_match('/catch\s*\(\s*ValidationFailedException\b[^{]*\{\s*throw new CHttpException\(\s*400/', $helper), 'list inválida vira 400.');
        self::assertStringContainsString('echo json_encode($result->toArray())', $helper, 'o contrato com o JS (`JSON.parse`, sem cabeçalho) não muda.');
        self::assertStringNotContainsString('renderJson', $helper, 'a resposta sai sem cabeçalho de tipo, como hoje.');
        self::assertNull($this->firstWritePosition($helper), 'o controller não grava matrículas.');
        self::assertStringNotContainsString('beginTransaction', $helper);
        self::assertStringNotContainsString('StudentEnrollment', $helper, 'o controller não carrega matrículas.');
    }

    public function testTheDailyOrderInputOnlyAcceptsAnArrayOfPositiveIntegers(): void
    {
        $input = $this->stripComments((string) file_get_contents(dirname(__DIR__, 4) . '/app/src/Classroom/Application/ReorderEnrollmentsInput.php'));

        self::assertStringContainsString('is_array($list)', $input, 'list precisa ser array (senão 400).');
        self::assertStringContainsString('ctype_digit((string) $item)', $input, 'cada item de list precisa ser inteiro (senão 400).');
        self::assertStringContainsString('(int) $item < 1', $input, 'ids menores que 1 são recusados.');
        self::assertStringContainsString('throw ValidationFailedException::forField', $input);
        self::assertStringNotContainsString('$_POST', $input);

        foreach ([null, '5', [1, 'abc'], [1, 0], [1, '-1'], [1, [1]]] as $invalid) {
            try {
                ReorderEnrollmentsInput::fromArray(ReorderEnrollmentsInput::EXPLICIT, $invalid);
                self::fail('list inválida precisa ser recusada (400).');
            } catch (ValidationFailedException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testTheDailyOrderPolicyChecksExistenceThenASingleClassroom(): void
    {
        $policy = $this->stripComments((string) file_get_contents(dirname(__DIR__, 4) . '/app/src/Classroom/Domain/DailyOrderPolicy.php'));
        $exist = strpos($policy, 'assertAllExist(');
        $single = strpos($policy, 'throw new AccessDeniedException');
        self::assertNotFalse($exist);
        self::assertNotFalse($single);
        self::assertLessThan($single, $exist, '404 (existência) antes do 403 (mais de uma turma).');
        self::assertStringContainsString('count($classrooms) !== 1', $policy, 'matrículas de turmas diferentes são detectadas antes de gravar.');
    }

    public function testTheDailyOrderServiceValidatesEverythingBeforeTheTransactionAndTheFirstWrite(): void
    {
        $service = $this->stripComments((string) file_get_contents(dirname(__DIR__, 4) . '/app/src/Classroom/Application/ReorderEnrollmentsService.php'));

        $load = strpos($service, '->enrollmentsOf(');
        $classroom = strpos($service, 'DailyOrderPolicy::classroomOf(');
        $school = strpos($service, '(string) $user->school');
        $transaction = strpos($service, 'transactional(');
        $write = strpos($service, '->updateDailyOrder(');
        self::assertNotFalse($load, 'o service carrega as matrículas pelo repositório.');
        self::assertNotFalse($classroom, 'o service confere a turma única com a política.');
        self::assertNotFalse($school, 'o service confere a escola da turma (SEC-2).');
        self::assertNotFalse($transaction, 'o service grava dentro de TransactionManager::transactional.');
        self::assertNotFalse($write, 'o service grava a posição.');
        self::assertLessThan($classroom, $load);
        self::assertLessThan($school, $classroom, '403 (duas turmas) antes de conferir a escola.');
        self::assertLessThan($transaction, $school, 'TUDO é validado antes de abrir a transação (tudo ou nada).');
        self::assertLessThan($write, $transaction, 'a gravação fica dentro da transação.');
        self::assertStringContainsString('throw new NotFoundException', $service, 'turma de outra escola vira 404.');
        self::assertStringContainsString('throw new BusinessRuleException', $service, 'gravação recusada desfaz o lote.');
    }

    public function testTheDailyOrderRepositoryBindsEveryEnrollmentId(): void
    {
        $repository = $this->stripComments((string) file_get_contents(dirname(__DIR__, 4) . '/app/src/Classroom/Infrastructure/Yii/EnrollmentOrderRepository.php'));

        self::assertStringContainsString("'e.id IN (' . implode(', ', \$placeholders) . ')', \$params", $repository, 'os ids entram por parâmetros nomeados.');
        self::assertStringContainsString("\$placeholders[] = ':id' . \$index;", $repository);
        self::assertSame(0, preg_match('/IN\s*\(\s*[\'"]\s*\.\s*implode\(\s*[\'"],\s*\$(ids|enrollmentIds)/', $repository), 'nada de implode dos ids dentro do SQL.');
        self::assertStringContainsString("'id = :id', [':id' => \$classroomId]", $repository, 'a turma entra por parâmetro nomeado.');
    }

    public function testBatchViewsOnlyRenderTheListTheActionPasses(): void
    {
        $dir = dirname(__DIR__, 4) . '/app/modules/classroom/views/default/';
        foreach (self::BATCH_VIEWS as $view) {
            $code = (string) file_get_contents($dir . $view);
            self::assertNotSame('', $code, "$view não encontrada.");

            self::assertStringContainsString("CHtml::encode(\$enr['studentName'])", $code, "$view: nome do aluno escapado.");
            $offset = 0;
            while (($pos = strpos($code, "\$enr['studentName']", $offset)) !== false) {
                self::assertStringEndsWith('CHtml::encode(', substr($code, max(0, $pos - 14), 14), "$view: \$enr['studentName'] sem CHtml::encode (offset $pos).");
                $offset = $pos + 1;
            }

            self::assertStringNotContainsString('CDbCriteria', $code, "$view: a view não monta consulta.");
            self::assertStringNotContainsString('StudentEnrollment::model()', $code, "$view: a view não consulta o banco.");
            self::assertStringNotContainsString('->findAll', $code, "$view: a view não consulta o banco.");
            self::assertStringNotContainsString('studentFk', $code, "$view: o nome do aluno vem da lista da action.");
        }

        $reader = (string) file_get_contents(dirname(__DIR__, 4) . '/app/src/Classroom/Infrastructure/Yii/ClassroomBatchEnrollmentReader.php');
        self::assertStringContainsString("'e.classroom_fk = :classroom_fk', [':classroom_fk' => \$classroomId]", $reader, 'a turma entra por parâmetro nomeado.');
        self::assertSame(0, preg_match('/classroom_fk\s*=\s*[\'"]?\s*\.?\s*\$/', $reader), 'nada de classroom_fk = $variavel concatenado/interpolado.');
        self::assertStringNotContainsString('classroom_fk = $classroom', $this->source(), 'Nem no controller.');
    }

    // ---- R4-CLASSROOM-16 (SEC-1): as seis consultas AJAX do formulário da turma viraram services de leitura ----
    //
    // Desde o R4-CLASSROOM-16 `getGradesRulesClassroom`, `getAssistanceType`, `updateAssistanceTypeDependencies`,
    // `updateComplementaryActivity`, `updateTime` e `updateDisciplinesAndCalendars` só montam o Input do POST, chamam o service
    // e imprimem o texto do apresentador. As garantias do SEC-1 (leitura para os cinco papéis; id inteiro ou 400; turma da
    // escola da sessão ou 404; SQL só com bind) passam a ser conferidas onde vivem agora:
    //  a) action: `$this->lookup(...)` com o Input e o service, `echo` do apresentador, sem banco, sem SQL, sem sessão;
    //  b) `lookup()`: 404, 403 e 400 com as mesmas mensagens do SEC-1;
    //  c) Input: `classroom_id` e `id` só com dígitos (400); atividades só com dígitos;
    //  d) service: a escola da turma é conferida ANTES de ler as regras (404);
    //  e) consulta: `bindValue` com parâmetros nomeados, `NOT IN` com marcadores, nada concatenado.

    /** @var array<string, array{string, string, string}> action => [service, Input::fromArray(...), método do apresentador] */
    private const LOOKUP_ACTIONS = [
        'actionGetGradesRulesClassroom' => ['ListClassroomGradeRulesService', 'ListClassroomGradeRulesInput::fromArray($_POST)', 'gradeRules'],
        'actionGetAssistanceType' => ['ResolveAssistanceTypeService', 'ResolveAssistanceTypeInput::fromArray(ResolveAssistanceTypeInput::TYPE_OPTIONS, $_POST)', 'assistanceTypes'],
        'actionUpdateComplementaryActivity' => ['ListComplementaryActivitiesService', 'ListComplementaryActivitiesInput::fromArray($_POST)', 'complementaryActivities'],
        'actionUpdateAssistanceTypeDependencies' => ['ResolveAssistanceTypeService', 'ResolveAssistanceTypeInput::fromArray(ResolveAssistanceTypeInput::DEPENDENCIES, $_POST)', 'assistanceTypeDependencies'],
        'actionUpdateTime' => ['GetShiftTimesService', 'GetShiftTimesInput::fromArray($_POST)', 'shiftTimes'],
        'actionUpdateDisciplinesAndCalendars' => ['ListStageAndCalendarOptionsService', 'ListStageAndCalendarOptionsInput::fromArray($_POST)', 'stageOptions'],
    ];

    public function testTheSixFormLookupActionsOnlyBuildTheInputCallTheServiceAndEchoThePresenterText(): void
    {
        foreach (self::LOOKUP_ACTIONS as $method => [$service, $input, $presenter]) {
            $body = $this->stripComments($this->methodBody($method));

            self::assertStringContainsString('$this->lookup(fn () => $this->service(' . $service . '::class)->handle(', $body, "$method: o service entra pelo helper lookup().");
            self::assertStringContainsString($input, $body, "$method: o Input recebe o POST inteiro.");
            self::assertStringContainsString('$this->userContext()', $body, "$method: o service recebe o contexto da sessão.");
            self::assertStringContainsString('echo ClassroomOptionsPresenter::' . $presenter . '($result);', $body, "$method: imprime o texto do apresentador, sem cabeçalho.");
            self::assertStringNotContainsString('renderJson', $body, "$method: a resposta sai sem cabeçalho de tipo, como hoje.");

            foreach (['Yii::app()', 'CDbCriteria', '::model()', 'createCommand', 'findAll', 'findByPk', 'bindParam', '$_POST[', '$_GET', '->attributes', 'new Classroom'] as $forbidden) {
                self::assertStringNotContainsString($forbidden, $body, "$method: a action de consulta não usa $forbidden.");
            }
            self::assertNull($this->firstWritePosition($body), "$method só lê.");
        }
    }

    public function testTheFormLookupsKeepTheSemgrepJustificationOnEveryEcho(): void
    {
        foreach (self::LOOKUP_ACTIONS as $method => [, , $presenter]) {
            $body = $this->methodBody($method);

            self::assertSame(
                1,
                preg_match('/nosemgrep: php\.lang\.security\.injection\.echoed-request\.echoed-request\s*\n\s*echo ClassroomOptionsPresenter::' . $presenter . '\(/', $body),
                "$method: o comentário nosemgrep fica na linha imediatamente acima do echo.",
            );
        }
    }

    public function testTheLookupHelperTranslatesTheThreeRejectionsAndNeverSwallowsOtherErrors(): void
    {
        $helper = $this->stripComments($this->methodBody('lookup'));

        self::assertSame(1, preg_match('/catch\s*\(\s*NotFoundException\b[^{]*\{\s*throw new CHttpException\(\s*404\s*,\s*\'The requested page does not exist\.\'/', $helper), 'turma inexistente ou de outra escola vira 404.');
        self::assertSame(1, preg_match('/catch\s*\(\s*AccessDeniedException\b[^{]*\{\s*throw new CHttpException\(\s*403\s*,\s*\'Acesso negado\.\'/', $helper), 'acesso negado vira 403.');
        self::assertSame(1, preg_match('/catch\s*\(\s*ValidationFailedException\b[^{]*\{\s*throw new CHttpException\(\s*400\s*,\s*self::INVALID_REQUEST/', $helper), 'id malformado vira 400.');
        self::assertSame(3, preg_match_all('/\bcatch\s*\(/', $helper), 'só as três rejeições são capturadas: o resto (por exemplo, escola sem configuração) segue como erro.');
        self::assertNull($this->firstWritePosition($helper));
    }

    public function testTheFormLookupInputsOnlyAcceptIntegerIds(): void
    {
        foreach (['12abc', '-1', '1.5', ' 1', ['1']] as $invalid) {
            try {
                ListClassroomGradeRulesInput::fromArray(['classroom_id' => $invalid]);
                self::fail('classroom_id malformado precisa ser recusado (400).');
            } catch (ValidationFailedException) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertNull(ListClassroomGradeRulesInput::fromArray([])->classroomId, 'ausente ou vazio não valida turma (turma nova).');
        self::assertNull(ListClassroomGradeRulesInput::fromArray(['classroom_id' => ''])->classroomId);
        self::assertSame(12, ListClassroomGradeRulesInput::fromArray(['classroom_id' => '12'])->classroomId);

        foreach ([[], ['id' => ''], ['id' => 'abc'], ['id' => '-1'], ['id' => ['14']]] as $invalid) {
            try {
                ListStageAndCalendarOptionsInput::fromArray($invalid);
                self::fail('id de etapa ausente ou malformado precisa ser recusado (400).');
            } catch (ValidationFailedException) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertSame(14, ListStageAndCalendarOptionsInput::fromArray(['id' => '014'])->stageId);

        self::assertSame(
            [10102],
            ListComplementaryActivitiesInput::fromArray(['Classroom' => [
                'complementary_activity_type_1' => '1 OR 1=1',
                'complementary_activity_type_2' => '10102',
                'complementary_activity_type_3' => '-1',
                'complementary_activity_type_4' => '',
            ]])->selectedIds,
            'só inteiros viram ids do NOT IN (R0-SQL-08).',
        );

        $assistance = ResolveAssistanceTypeInput::fromArray(ResolveAssistanceTypeInput::TYPE_OPTIONS, []);
        self::assertNull($assistance->assistanceType, 'POST sem Classroom vale como nenhum campo postado.');
    }

    public function testTheGradeRulesServiceChecksTheSchoolOfTheClassroomBeforeReadingAnyRule(): void
    {
        $root = dirname(__DIR__, 4);
        $service = $this->stripComments((string) file_get_contents($root . '/app/src/Classroom/Application/ListClassroomGradeRulesService.php'));

        $school = strpos($service, '$this->query->schoolOfClassroom(');
        $rules = strpos($service, '$this->query->gradeRulesOfClassroom(');
        self::assertNotFalse($school, 'o service lê a escola da turma.');
        self::assertNotFalse($rules, 'o service lê as regras da turma.');
        self::assertLessThan($rules, $school, 'a escola é conferida ANTES de ler as regras da turma.');
        self::assertStringContainsString('$school !== (string) $user->school', $service, 'turma de outra escola vira 404 (não revela que existe).');
        self::assertStringContainsString('throw new NotFoundException', $service);

        $input = $this->stripComments((string) file_get_contents($root . '/app/src/Classroom/Application/ListClassroomGradeRulesInput.php'));
        self::assertStringContainsString('ctype_digit((string) $classroomId)', $input);
        self::assertStringContainsString('throw ValidationFailedException::forField', $input);
        self::assertStringNotContainsString('$_POST', $input);
    }

    public function testTheFormLookupQueriesBindEveryParameterAndNeverConcatenateInput(): void
    {
        $query = $this->stripComments((string) file_get_contents(dirname(__DIR__, 4) . '/app/src/Classroom/Infrastructure/Yii/ClassroomLookupQuery.php'));

        self::assertStringNotContainsString('bindParam(', $query, 'bindValue no lugar de bindParam (R4-CLASSROOM-16).');
        self::assertStringContainsString("bindValue(':classroomId', \$classroomId)", $query);
        self::assertStringContainsString("bindValue(':year', \$year)", $query);
        self::assertStringContainsString("bindValue(':id', \$stageId)", $query);
        self::assertStringContainsString("bindValue(':school', \$school)", $query);
        self::assertStringContainsString("':selected' . \$index", $query, 'o NOT IN usa marcadores nomeados, um por id.');
        self::assertStringContainsString("' WHERE id NOT IN (' . implode(', ', \$placeholders) . ')'", $query);
        self::assertSame(0, preg_match('/IN\s*\(\s*[\'"]\s*\.\s*implode\(\s*[\'"],\s*\$selectedIds/', $query), 'nada de implode dos ids dentro do SQL.');
        self::assertStringNotContainsString('$_POST', $query);
        self::assertStringNotContainsString('->user->', $query, 'a escola e o ano vêm do UserContext.');
    }

    public function testTheNewFormLookupCodeKeepsDomainAndApplicationFreeOfFrameworkAndOutput(): void
    {
        $root = dirname(__DIR__, 4) . '/app/src/Classroom/';
        $files = [
            'Domain/AssistanceTypeOptions.php', 'Domain/StageFilterByAssistance.php', 'Domain/ShiftTimes.php',
        ];
        foreach (['ListClassroomGradeRules', 'ResolveAssistanceType', 'ListStageAndCalendarOptions', 'ListComplementaryActivities', 'GetShiftTimes'] as $name) {
            foreach (['Input', 'Result', 'Service'] as $kind) {
                $files[] = "Application/{$name}{$kind}.php";
            }
        }

        foreach ($files as $file) {
            $code = $this->stripComments((string) file_get_contents($root . $file));
            self::assertNotSame('', $code, "$file não encontrado.");
            foreach (['Yii::app()', '::model()', '$_POST', '$_GET', '$_SESSION', 'CDbCriteria', 'CDbCommand', 'CActiveRecord', 'echo ', 'print ', 'exit', 'die(', 'empty('] as $forbidden) {
                self::assertStringNotContainsString($forbidden, $code, "$file não usa $forbidden.");
            }
        }
    }

    /**
     * Corpo da action sem comentários, com os auxiliares `$this->helper(` expandidos no lugar da chamada.
     */
    private function guardedBody(string $method): string
    {
        return $this->stripComments($this->expand($this->methodBody($method), 2));
    }

    private function guardBeforeWrite(string $method): string
    {
        $body = $this->guardedBody($method);
        $firstWrite = $this->firstWritePosition($body);
        self::assertNotNull($firstWrite, "$method grava matrículas.");

        return substr($body, 0, $firstWrite);
    }

    private function expand(string $body, int $depth): string
    {
        if ($depth === 0) {
            return $body;
        }

        return (string) preg_replace_callback(
            '/\$this->(\w+)\(/',
            function (array $m) use ($depth): string {
                $name = $m[1];
                if (in_array($name, ['loadModel', 'loadClassroomOfSession'], true) || str_starts_with($name, 'action')) {
                    return $m[0];
                }
                $helper = $this->tryMethodBody($name);

                return $helper === null ? $m[0] : $this->expand($helper, $depth - 1) . "\n" . $m[0];
            },
            $body,
        );
    }

    private function stripComments(string $code): string
    {
        $out = '';
        foreach (token_get_all('<?php ' . $code) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_OPEN_TAG || $token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    continue;
                }
                $out .= $token[1];
            } else {
                $out .= $token;
            }
        }

        return $out;
    }

    /**
     * @param list<string> $values
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        sort($values);

        return array_values($values);
    }
}
