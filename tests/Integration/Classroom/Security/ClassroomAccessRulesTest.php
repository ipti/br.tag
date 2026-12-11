<?php

declare(strict_types=1);

namespace Tag\Tests\Integration\Classroom\Security;

use PHPUnit\Framework\TestCase;
use Tag\Scripts\Inventory\AccessRuleEvaluator;

use function array_diff;
use function array_key_last;
use function array_values;
use function dirname;
use function file_get_contents;
use function implode;
use function preg_match;
use function preg_match_all;
use function sort;
use function sprintf;
use function str_contains;
use function strlen;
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
        $source = $this->source();
        self::assertSame(1, preg_match('/function\s+' . $method . '\s*\([^)]*\)\s*\{/', $source, $match, PREG_OFFSET_CAPTURE), "Método $method não encontrado.");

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

        self::fail("Método $method sem fechamento.");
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
