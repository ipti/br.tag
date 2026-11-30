<?php

/* Direct action characterization. Every persistence and identity is synthetic. */
$framework = __DIR__ . '/../../vendor/yiisoft/yii/framework/yii.php';
if (!is_file($framework)) {
    $framework = getenv('TAG_YII_FRAMEWORK') ?: dirname(__DIR__, 3) . '/br.tag/vendor/yiisoft/yii/framework/yii.php';
}
if (!is_file($framework)) throw new RuntimeException('Instale as dependências ou defina TAG_YII_FRAMEWORK.');
require $framework;

class Controller extends CController {}
class TagUtils
{
    public static $role;
    public static function isAdmin() { return self::$role === 'admin'; }
    public static function isSuperuser() { return self::$role === 'superuser'; }
}
class R0SyntheticUser extends CApplicationComponent
{
    public $loginInfos;
    public $flash;
    public function init() { $this->loginInfos = (object) ['id' => 123]; }
    public function setFlash($key, $value) { $this->flash = [$key, $value]; }
    public function getIsGuest() { return false; }
}
class R0SyntheticAuth extends CApplicationComponent
{
    public $assignments = [];
    public $revocations = [];
    public $superuserIds = [];
    public function assign($role, $id) { $this->assignments[] = [$role, $id]; }
    public function revoke($role, $id) { $this->revocations[] = [$role, $id]; }
    public function checkAccess($role, $id) {
        if ($role === 'superuser') return in_array((string) $id, $this->superuserIds, true);
        return $role === 'admin' && TagUtils::isAdmin();
    }
}
class Users
{
    public static $saved = 0;
    public static $deleted = 0;
    public $attributes;
    public $password;
    public $id = 999;
    public $name;
    public $username;
    public $active;
    public static function model() { return new self(); }
    public function findByAttributes($attributes) { return null; }
    public function findByPk($id) { $user = new self(); $user->id = $id; return $user; }
    public function getRole() { return 'reader'; }
    public function validate() { return true; }
    public function save() { self::$saved++; return true; }
    public function delete(...$args) { self::$deleted++; return true; }
}
class UsersSchool
{
    public static function model() { return new self(); }
    public function findAllByAttributes($attributes) { return []; }
}
class AuthAssignment
{
    public static function model() { return new self(); }
    public function findByAttributes($attributes) { return null; }
}
class InstructorIdentification
{
    public static function model() { return new self(); }
    public function findByAttributes($attributes) { return null; }
    public function findAllByAttributes($attributes, $options = []) { return []; }
    public function find($condition, $params = []) { return null; }
}
class PasswordHasher { public function bcriptHash($value) { return 'synthetic-password-hash'; } }
class R0Redirect extends Exception {}
class R0Rendered extends Exception {}
require __DIR__ . '/../../app/components/auth/TRole.php';
require __DIR__ . '/../../app/modules/systemadmin/controllers/DefaultController.php';
class R0TestDefaultController extends DefaultController
{
    public function redirect($url, $terminate = true, $statusCode = 302) { throw new R0Redirect(); }
    public function render($view, $data = null, $return = false) { throw new R0Rendered($view); }
}

Yii::createWebApplication([
    'basePath' => realpath(__DIR__ . '/../../app'),
    'runtimePath' => sys_get_temp_dir(),
    'components' => ['user' => ['class' => 'R0SyntheticUser'], 'authManager' => ['class' => 'R0SyntheticAuth']],
]);

foreach ([['admin', 'manager'], ['superuser', 'superuser']] as [$actor, $role]) {
    TagUtils::$role = $actor;
    Users::$saved = 0;
    Yii::app()->authManager->assignments = [];
    $_POST = ['Users' => ['name' => 'Usuario de teste', 'username' => 'teste', 'password' => 'fixture'], 'Role' => $role, 'schools' => []];
    try {
        (new R0TestDefaultController('default'))->actionCreateUser();
        throw new RuntimeException('A action não redirecionou após criar usuário sintético.');
    } catch (R0Redirect $e) {
        // Redirect is intercepted so no external action occurs.
    }
    if (Users::$saved !== 1 || Yii::app()->authManager->assignments !== [[$role, 999]]) {
        throw new RuntimeException('Criação autorizada divergente para ' . $actor . '.');
    }
}
foreach ([['admin', 'manager'], ['superuser', 'superuser']] as [$actor, $role]) {
    TagUtils::$role = $actor;
    Users::$saved = 0;
    Yii::app()->authManager->assignments = [];
    Yii::app()->authManager->revocations = [];
    $_POST = ['Users' => ['name' => 'Usuario de teste', 'username' => 'teste', 'password' => '', 'active' => 1], 'Role' => $role, 'schools' => []];
    try { (new R0TestDefaultController('default'))->actionUpdate(999); } catch (R0Redirect $e) {}
    if (Users::$saved !== 1 || Yii::app()->authManager->assignments !== [[$role, 999]] || Yii::app()->authManager->revocations !== [['reader', 999]]) {
        throw new RuntimeException('Edição autorizada divergente para ' . $actor . '.');
    }
}
if (in_array('--baseline', $argv, true)) {
    foreach ([['guest', 'superuser'], ['admin', 'superuser'], ['admin', 'unknown-role']] as [$actor, $role]) {
        TagUtils::$role = $actor;
        Users::$saved = 0;
        Yii::app()->authManager->assignments = [];
        $_POST = ['Users' => ['name' => 'Usuario de teste', 'username' => 'teste', 'password' => 'fixture'], 'Role' => $role, 'schools' => []];
        try { (new R0TestDefaultController('default'))->actionCreateUser(); } catch (R0Redirect $e) {}
        echo $actor . ' -> ' . $role . ': ' . (Yii::app()->authManager->assignments ? 'atribuído pelo dublê' : 'não atribuído') . PHP_EOL;
    }
}
echo "R0-SYSADMIN-01: criação autorizada sintética caracterizada\n";
