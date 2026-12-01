<?php

$autoload = __DIR__ . '/vendor/autoload.php';
$yii = __DIR__ . '/vendor/yiisoft/yii/framework/yii.php';

$configtag = __DIR__ . '/config.php';
$instance = __DIR__ . '/instance.php';
$config = __DIR__ . '/app/config/api.php';

require_once $yii;
require_once $autoload;
require_once $configtag;
require_once $instance;

Yii::createApplication(\Tag\Shared\Infrastructure\Yii\ApiWebApplication::class, $config)->run();
