<?php

/* Characterize authorized admin/superuser access with Yii's real access rules. */
$framework = __DIR__ . '/../../vendor/yiisoft/yii/framework/yii.php';
if (!is_file($framework)) {
    $framework = getenv('TAG_YII_FRAMEWORK') ?: dirname(__DIR__, 3) . '/br.tag/vendor/yiisoft/yii/framework/yii.php';
}
if (!is_file($framework)) {
    throw new RuntimeException('Instale as dependências ou defina TAG_YII_FRAMEWORK.');
}
require $framework;

class Controller extends CController {}
class TagUtils
{
    public static $role;
    public static function isAdmin() { return self::$role === 'admin'; }
    public static function isSuperuser() { return self::$role === 'superuser'; }
    public static function checkAccess($role) { return self::$role === $role->value; }
}
class R0SyntheticUser
{
    private $role;
    public function __construct($role) { $this->role = $role; }
    public function getIsGuest() { return $this->role === 'guest'; }
    public function getName() { return $this->role; }
}
require __DIR__ . '/../../app/components/auth/TRole.php';
require __DIR__ . '/../../app/modules/systemadmin/controllers/DefaultController.php';

function accessAllowed($role, $actionId, $verb = 'GET')
{
    TagUtils::$role = $role;
    $controller = new DefaultController('default');
    $filter = new CAccessControlFilter();
    $filter->setRules($controller->accessRules());
    $action = new CInlineAction($controller, $actionId);
    foreach ($filter->getRules() as $rule) {
        $decision = $rule->isUserAllowed(new R0SyntheticUser($role), $controller, $action, '127.0.0.1', $verb);
        if ($decision !== 0) return $decision === 1;
    }
    return true;
}

$cases = [
    'admin_index' => ['admin', 'index', 'GET'],
    'admin_create_get' => ['admin', 'createUser', 'GET'],
    'admin_create_post' => ['admin', 'createUser', 'POST'],
    'admin_users' => ['admin', 'manageUsers', 'GET'],
    'admin_export' => ['admin', 'export', 'GET'],
    'admin_changelog' => ['admin', 'changelog', 'GET'],
    'admin_modules_denied' => ['admin', 'manageModules', 'GET'],
    'superuser_index' => ['superuser', 'index', 'GET'],
    'superuser_create_post' => ['superuser', 'createUser', 'POST'],
    'superuser_users' => ['superuser', 'manageUsers', 'GET'],
    'superuser_modules' => ['superuser', 'manageModules', 'GET'],
    'superuser_edit_modules' => ['superuser', 'editManageModules', 'POST'],
];
$results = [];
foreach ($cases as $label => $case) $results[$label] = accessAllowed(...$case);
$expected = json_decode(file_get_contents(__DIR__ . '/R0Sysadmin01Characterization.json'), true, 512, JSON_THROW_ON_ERROR);
if ($results !== $expected) throw new RuntimeException('Comportamento autorizado divergente do golden master: ' . json_encode($results));

if (in_array('--baseline', $argv, true)) {
    foreach ([['guest', 'createUser', 'POST'], ['guest', 'index', 'GET'], ['instructor', 'manageUsers', 'GET'], ['instructor', 'editPassword', 'POST'], ['reader', 'index', 'GET'], ['reader', 'changelog', 'GET']] as $case) {
        echo implode(' ', $case) . ': ' . (accessAllowed(...$case) ? 'permitido' : 'negado') . PHP_EOL;
    }
}
echo "R0-SYSADMIN-01: caracterização dos acessos administrativos aprovada\n";
