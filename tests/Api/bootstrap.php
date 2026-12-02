<?php

declare(strict_types=1);

use Tag\Tests\Api\ApiTestServer;
use Tag\Tests\Support\YiiTestBootstrapper;

$root = dirname(__DIR__, 2);
require_once $root . '/vendor/autoload.php';

// Garante que as tabelas de autenticação da API existam no banco de teste antes de subir o servidor.
YiiTestBootstrapper::boot();
$db = Yii::app()->getDb();
$db->setActive(true);
$sqlPath = $root . '/app/migrations/3.15.6/v3.15.6_api_auth_tables.sql';
$sqlContent = file_get_contents($sqlPath);
if (is_string($sqlContent)) {
    $statements = preg_split('/;(?=(?:[^\'"]*([\'"])[^\'"]*\1)*[^\'"]*$)/', $sqlContent);
    if (is_array($statements)) {
        foreach ($statements as $statement) {
            $trimmed = trim($statement);
            if ($trimmed !== '') {
                $db->createCommand($trimmed)->execute();
            }
        }
    }
}

ApiTestServer::start();

register_shutdown_function(static function (): void {
    ApiTestServer::stop();
});
