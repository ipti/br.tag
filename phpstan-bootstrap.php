<?php

defined('YII_DEBUG') or define('YII_DEBUG', false);
defined('YII_ENABLE_EXCEPTION_HANDLER') or define('YII_ENABLE_EXCEPTION_HANDLER', false);
defined('YII_ENABLE_ERROR_HANDLER') or define('YII_ENABLE_ERROR_HANDLER', false);

require_once __DIR__ . '/vendor/yiisoft/yii/framework/yii.php';

// O PHPStan consulta classes por nome e o autoloader do Yii tenta incluir arquivos inexistentes (ex.: null.php),
// o que enche a saída de avisos sem relação com a análise. Só no processo do PHPStan.
ini_set('display_errors', '0');
ini_set('log_errors', '0');
