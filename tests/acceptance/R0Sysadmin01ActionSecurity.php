<?php

require __DIR__ . '/R0Sysadmin01CreateCharacterization.php';

function resetFixture($actor, $superuserIds = [])
{
    TagUtils::$role = $actor;
    Users::$saved = 0;
    Users::$deleted = 0;
    Yii::app()->authManager->assignments = [];
    Yii::app()->authManager->revocations = [];
    Yii::app()->authManager->superuserIds = $superuserIds;
    $_POST = [];
}
function expectDenied($callback, $status)
{
    try { $callback(); } catch (CHttpException $e) {
        if ($e->statusCode !== $status) throw new RuntimeException('Status incorreto: ' . $e->statusCode);
        if (Users::$saved || Users::$deleted || Yii::app()->authManager->assignments || Yii::app()->authManager->revocations) {
            throw new RuntimeException('Persistência ocorreu antes da rejeição');
        }
        return;
    }
    throw new RuntimeException('Operação deveria ser rejeitada com ' . $status);
}
function postedUser($role)
{
    return ['Users' => ['name' => 'Usuario de teste', 'username' => 'teste', 'password' => '', 'active' => 1], 'Role' => $role, 'schools' => []];
}

foreach (['create' => 'actionCreateUser', 'update' => 'actionUpdate'] as $operation => $method) {
    foreach ([['admin', 'superuser', 403], ['admin', 'unknown-role', 400], ['superuser', 'unknown-role', 400], ['admin', ['admin'], 400], ['admin', null, 400]] as [$actor, $role, $status]) {
        resetFixture($actor);
        $_POST = postedUser($role);
        expectDenied(function () use ($method, $operation) {
            $controller = new R0TestDefaultController('default');
            if ($operation === 'create') $controller->$method(); else $controller->$method(999);
        }, $status);
    }
}
resetFixture('instructor');
$_POST = ['Users' => ['password' => 'fixture'], 'Confirm' => 'fixture'];
try { (new R0TestDefaultController('default'))->actionEditPassword(123); } catch (R0Redirect $e) {}
if (Users::$saved !== 1) throw new RuntimeException('Professor não conseguiu alterar a própria senha');
resetFixture('instructor');
$_POST = ['Users' => ['password' => 'fixture'], 'Confirm' => 'fixture'];
expectDenied(function () { (new R0TestDefaultController('default'))->actionEditPassword(999); }, 403);

foreach (['actionUpdate', 'actionEditPassword', 'actionDisableUser', 'actionActiveUser', 'actionDeleteUser'] as $method) {
    resetFixture('admin', ['999']);
    $_POST = postedUser('manager');
    expectDenied(function () use ($method) { (new R0TestDefaultController('default'))->$method(999); }, 403);
}
foreach (['actionUpdate', 'actionEditPassword', 'actionDisableUser', 'actionActiveUser', 'actionDeleteUser'] as $method) {
    resetFixture('superuser', ['999']);
    $_POST = postedUser('superuser');
    if ($method === 'actionEditPassword') $_POST['Confirm'] = '';
    try { (new R0TestDefaultController('default'))->$method(999); } catch (R0Redirect $e) {}
    if ($method === 'actionDeleteUser' ? Users::$deleted !== 1 : Users::$saved !== 1) {
        throw new RuntimeException('Superusuário não conseguiu executar ' . $method);
    }
}
resetFixture('admin');
set_error_handler(function () { return true; });
try { (new R0TestDefaultController('default'))->actionCreateUser(); } catch (R0Rendered $e) {} finally { restore_error_handler(); }
if (Users::$saved || Yii::app()->authManager->assignments) throw new RuntimeException('GET causou persistência');
echo "R0-SYSADMIN-01: validação de ações aprovada\n";
