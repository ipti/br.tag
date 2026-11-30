<?php

$dbHost = getenv('TEST_DB_HOST') ?: 'mysql-test';
$dbPort = getenv('TEST_DB_PORT') ?: '3306';
$dbName = getenv('TEST_DB_NAME') ?: 'test.tag.ong.br';
$dbUser = getenv('TEST_DB_USER') ?: 'root';
$dbPassword = getenv('TEST_DB_PASSWORD');
if ($dbPassword === false) {
    $dbPassword = 'root';
}

return [
    'basePath' => dirname(__FILE__) . DIRECTORY_SEPARATOR . '..',
    'name' => 'TAG Test',
    'import' => require __DIR__ . '/parts/imports.php',
    'components' => [
        'db' => [
            'connectionString' => sprintf('mysql:host=%s;port=%s;dbname=%s', $dbHost, $dbPort, $dbName),
            'emulatePrepare' => true,
            'username' => $dbUser,
            'password' => $dbPassword,
            'charset' => 'utf8',
        ],
        'cache' => [
            'class' => 'system.caching.CDummyCache',
        ],
        'authManager' => [
            'class' => 'CDbAuthManager',
            'connectionID' => 'db',
            'itemTable' => 'auth_item',
            'assignmentTable' => 'auth_assignment',
            'itemChildTable' => 'auth_item_child',
        ],
    ],
];
