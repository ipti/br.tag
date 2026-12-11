<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\Security;

use PHPUnit\Framework\TestCase;
use Tag\Classroom\Application\CreateClassroomInput;
use Tag\Classroom\Application\UpdateClassroomInput;
use Tag\Classroom\Domain\ClassroomSchoolPolicy;
use Tag\Scripts\Inventory\AccessRuleEvaluator;
use Tag\Shared\Exception\ValidationFailedException;

use function array_diff;
use function array_key_last;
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

    public function testTheFormScriptBlockEncodesEveryJsonVariableWithTheHexFlags(): void
    {
        $form = $this->formSource();

        foreach (['teachingData', 'disciplines', 'disciplinesLabels', 'teachingDataNames'] as $var) {
            self::assertSame(
                1,
                preg_match(
                    '/var\s+' . $var . '\s*=\s*<\?=\s*json_encode\([^;]*JSON_HEX_TAG\s*\|\s*JSON_HEX_AMP\s*\|\s*JSON_HEX_APOS\s*\|\s*JSON_HEX_QUOT/',
                    $form,
                ),
                "var $var = json_encode(..., JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) no <script> do formulário.",
            );
        }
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
    // Formas aceitas (o refatorador pode escolher a sintaxe, dentro destes limites). O teste lê o fonte sem
    // comentários e, em cada action, expande NO LUGAR DA CHAMADA o corpo dos métodos auxiliares do próprio controller
    // chamados como `$this->helper(` (um nível dentro do outro, até 2; `loadModel` e `loadClassroomOfSession` NÃO são
    // expandidos). Tudo o que segue vale sobre esse corpo expandido, e as guardas precisam aparecer ANTES da primeira
    // escrita (`->save(`, `->update(`, `->saveAttributes(`, `->insert(`, `->delete()`): tudo ou nada.
    //
    // Lotes (batchupdate, batchUpdateTotal, batchUpdateTransport, batchupdatEnrollment):
    //  a) nada de `... = $_POST;` nem `foreach ($_POST ...)`: o corpo inteiro não vira lista de matrículas.
    //  b) filtro de chaves: só chaves inteiras positivas. Formas: `ctype_digit((string) $k) && (int) $k > 0` (em
    //     qualquer ordem) ou `is_int($k) && $k > 0`; e o valor precisa passar por `is_array(`. Descarta, entre outras,
    //     a chave `YII_CSRF_TOKEN` (CActiveForm a emite no mesmo $_POST).
    //  c) pertencimento: antes da primeira escrita aparece `classroom_fk` (consulta restrita à turma da URL, p.ex.
    //     `findAllByAttributes(['classroom_fk' => ...])`, ou comparação com `$enrollment->classroom_fk`), e a turma da
    //     URL vem de `loadModel(`/`loadClassroomOfSession(` (escola da sessão).
    //  d) respostas: `CHttpException(403` (id de matrícula de outra turma/escola), `CHttpException(404` (id inexistente)
    //     e `CHttpException(400` (valor fora das opções), todas antes da primeira escrita.
    //  e) valores (400): `in_array(` com os campos da tela antes da escrita (lista fixa de etapas e `admission_type`/
    //     `current_stage_situation`; `status` por `StudentEnrollment::getListStatus(`). `public_transport` e
    //     `reenrollment` são marcas (presença), sem lista de opções.
    //
    // updateDailyOrder e changeEnrollments (`list` do POST):
    //  f) `list` lido com `getPost('list'` (null cai no is_array) ou `$_POST['list']` protegido por `isset(`/`??`/
    //     `array_key_exists(`; validado com `is_array(` e `ctype_digit(` em cada item; inválido = `CHttpException(400`.
    //  g) uma única turma da escola da sessão: antes da escrita, `classroom_fk`, `loadClassroomOfSession(` (ou
    //     `school_inep_fk`) e `array_unique(`/`count(`; 403 para matrículas de duas turmas ou de outra turma, 404 para id
    //     inexistente. Mantém a ordem e o formato do JSON (não testado aqui; coberto pelo smoke).

    private const BATCH_ACTIONS = ['actionBatchupdate', 'actionBatchUpdateTotal', 'actionBatchUpdateTransport', 'actionBatchupdatEnrollment'];

    private const LIST_ACTIONS = ['actionUpdateDailyOrder', 'actionChangeEnrollments'];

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

    public function testNoBatchActionIteratesTheWholePostBody(): void
    {
        foreach (self::BATCH_ACTIONS as $method) {
            $body = $this->guardedBody($method);
            self::assertSame(0, preg_match('/=\s*\$_POST\s*;/', $body), "$method: o corpo inteiro do POST não pode virar a lista de matrículas.");
            self::assertSame(0, preg_match('/foreach\s*\(\s*\$_POST\b/', $body), "$method: não itere \$_POST inteiro.");
            self::assertSame(0, preg_match('/foreach\s*\(\s*Yii::app\(\)->request->getPost\(\s*\)/', $body), "$method: não itere o getPost() inteiro.");
        }
    }

    public function testBatchActionsKeepOnlyPositiveIntegerKeysWithArrayValues(): void
    {
        $forms = [
            '/ctype_digit\(\s*\(string\)\s*\$(\w+)\s*\)[^;{}]*\(int\)\s*\$\1\s*>\s*0/',
            '/\(int\)\s*\$(\w+)\s*>\s*0[^;{}]*ctype_digit\(\s*\(string\)\s*\$\1\s*\)/',
            '/is_int\(\s*\$(\w+)\s*\)\s*&&\s*\$\1\s*>\s*0/',
            '/\$(\w+)\s*>\s*0\s*&&\s*is_int\(\s*\$\1\s*\)/',
        ];

        foreach (self::BATCH_ACTIONS as $method) {
            $body = $this->guardedBody($method);
            $matched = false;
            foreach ($forms as $form) {
                $matched = $matched || preg_match($form, $body) === 1;
            }
            self::assertTrue($matched, "$method: filtre as chaves (ctype_digit((string) \$k) && (int) \$k > 0, ou is_int(\$k) && \$k > 0); descarta YII_CSRF_TOKEN.");
            self::assertStringContainsString('is_array(', $body, "$method: o valor de cada chave precisa ser array.");
        }
    }

    public function testBatchActionsValidateMembershipAndRejectBeforeTheFirstWrite(): void
    {
        foreach (self::BATCH_ACTIONS as $method) {
            $body = $this->guardedBody($method);
            $firstWrite = $this->firstWritePosition($body);
            self::assertNotNull($firstWrite, "$method grava matrículas.");
            $guard = substr($body, 0, $firstWrite);

            self::assertSame(1, preg_match('/loadModel\(|loadClassroomOfSession\(/', $body), "$method: a turma da URL vem de loadModel/loadClassroomOfSession (escola da sessão).");
            self::assertStringContainsString('classroom_fk', $guard, "$method: pertencimento à turma da URL conferido ANTES de gravar (todos os ids, tudo ou nada).");
            self::assertSame(1, preg_match('/CHttpException\(\s*403/', $guard), "$method: id de matrícula de outra turma/escola responde 403 antes de gravar.");
            self::assertSame(1, preg_match('/CHttpException\(\s*404/', $guard), "$method: id de matrícula inexistente responde 404 antes de gravar.");
            self::assertSame(1, preg_match('/CHttpException\(\s*400/', $guard), "$method: valor fora das opções responde 400 antes de gravar.");
        }
    }

    public function testBatchActionsOnlyAcceptTheValuesTheScreenOffers(): void
    {
        $fields = [
            'actionBatchupdate' => ['admission_type', 'current_stage_situation'],
            'actionBatchUpdateTotal' => ['edcenso_stage_vs_modality_fk', 'status'],
        ];

        foreach ($fields as $method => $names) {
            $guard = $this->guardBeforeWrite($method);
            self::assertStringContainsString('in_array(', $guard, "$method: valores só dentro das listas da tela (in_array) antes de gravar.");
            foreach ($names as $name) {
                self::assertStringContainsString($name, $guard, "$method: o campo $name é validado antes de gravar.");
            }
        }

        self::assertStringContainsString('getListStatus(', $this->guardBeforeWrite('actionBatchUpdateTotal'), 'status só dentro de StudentEnrollment::getListStatus().');
    }

    public function testDailyOrderActionsValidateTheListAndASingleClassroomOfTheSession(): void
    {
        foreach (self::LIST_ACTIONS as $method) {
            $body = $this->guardedBody($method);
            $firstWrite = $this->firstWritePosition($body);
            self::assertNotNull($firstWrite, "$method grava daily_order.");
            $guard = substr($body, 0, $firstWrite);

            if (preg_match("/\\\$_POST\\['list'\\]/", $guard) === 1) {
                self::assertSame(
                    1,
                    preg_match("/isset\\(\\s*\\\$_POST\\['list'\\]|\\\$_POST\\['list'\\]\\s*\\?\\?|array_key_exists\\(\\s*'list'/", $guard),
                    "$method: \$_POST['list'] sem isset/?? derruba com notice/Error.",
                );
            } else {
                self::assertSame(1, preg_match("/getPost\\(\\s*'list'/", $guard), "$method: lê a lista com getPost('list') ou \$_POST['list'] protegido.");
            }
            self::assertStringContainsString('is_array(', $guard, "$method: list precisa ser array (senão 400).");
            self::assertStringContainsString('ctype_digit(', $guard, "$method: cada item de list precisa ser inteiro (senão 400).");
            self::assertSame(1, preg_match('/CHttpException\(\s*400/', $guard), "$method: list inválida responde 400 antes de gravar.");
            self::assertStringContainsString('classroom_fk', $guard, "$method: as matrículas precisam ser de uma turma, conferido antes de gravar.");
            self::assertSame(1, preg_match('/loadClassroomOfSession\(|school_inep_fk/', $guard), "$method: a turma é da escola da sessão.");
            self::assertSame(1, preg_match('/array_unique\(|\bcount\(/', $guard), "$method: matrículas de turmas diferentes (ou id inexistente) são detectadas antes de gravar.");
            self::assertSame(1, preg_match('/CHttpException\(\s*403/', $guard), "$method: matrículas de fora da turma/escola ou de duas turmas respondem 403.");
            self::assertSame(1, preg_match('/CHttpException\(\s*404/', $guard), "$method: id inexistente responde 404.");
        }
    }

    public function testBatchViewsEncodeStudentNamesAndBindTheClassroom(): void
    {
        $dir = dirname(__DIR__, 4) . '/app/modules/classroom/views/default/';
        foreach (self::BATCH_VIEWS as $view) {
            $code = (string) file_get_contents($dir . $view);
            self::assertNotSame('', $code, "$view não encontrada.");

            self::assertStringContainsString('CHtml::encode($enr->studentFk->name)', $code, "$view: nome do aluno escapado.");
            $offset = 0;
            while (($pos = strpos($code, '$enr->studentFk->name', $offset)) !== false) {
                self::assertStringEndsWith('CHtml::encode(', substr($code, max(0, $pos - 14), 14), "$view: \$enr->studentFk->name sem CHtml::encode (offset $pos).");
                $offset = $pos + 1;
            }

            self::assertSame(0, preg_match('/classroom_fk\s*=\s*[\'"]?\s*\.?\s*\$/', $code), "$view: nada de classroom_fk = \$variavel concatenado/interpolado.");
            self::assertStringNotContainsString('classroom_fk = $classroom', $code, "$view: git grep 'classroom_fk = \$classroom' sem resultados.");
            if (str_contains($code, 'CDbCriteria')) {
                self::assertStringContainsString('classroom_fk = :classroom_fk', $code, "$view: condição com parâmetro nomeado.");
                self::assertMatchesRegularExpression("/params\\s*=\\s*\\[\\s*':classroom_fk'\\s*=>/", $code, "$view: params com :classroom_fk.");
            }
        }

        self::assertStringNotContainsString('classroom_fk = $classroom', $this->source(), 'Nem no controller.');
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
