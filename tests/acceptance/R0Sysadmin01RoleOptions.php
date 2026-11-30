<?php

// Executa o trecho da view que busca os papéis usando dados sintéticos.
class TagUtils
{
    public static $superuser = false;
    public static function isSuperuser() { return self::$superuser; }
}
class AuthItem
{
    public static function model() { return new self(); }
    public function findAll($condition)
    {
        $roles = [(object) ['name' => 'admin'], (object) ['name' => 'superuser']];
        if (strpos($condition, "name <> 'superuser'") !== false) {
            return [$roles[0]];
        }
        if ($condition !== 'type = 2 ORDER BY name') {
            throw new RuntimeException('Consulta de papéis inesperada.');
        }
        return $roles;
    }
}
class CHtml
{
    public static function listData($models, $key, $value)
    {
        $result = [];
        foreach ($models as $model) $result[$model->$key] = $model->$value;
        return $result;
    }
}

$source = file_get_contents(__DIR__ . '/../../app/modules/systemadmin/views/default/_form.php');
$start = strpos($source, '$roleCondition =');
$end = strpos($source, 'foreach ($roles as $key => $value)', $start);
if ($start === false || $end === false) throw new RuntimeException('Trecho de papéis não encontrado.');
$viewCode = substr($source, $start, $end - $start);
foreach ([false, true] as $isSuperuser) {
    TagUtils::$superuser = $isSuperuser;
    $roles = [];
    eval($viewCode);
    if (!isset($roles['admin']) || isset($roles['superuser']) !== $isSuperuser) {
        throw new RuntimeException('Opções não correspondem ao perfil autenticado.');
    }
}
echo "R0-SYSADMIN-01: opções de papéis na view aprovadas\n";
