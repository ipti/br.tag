<?php
/* @var $content String Conteúdo da página.
 */
$baseScriptUrl = Yii::app()->controller->module->baseScriptUrl;
$designSystemUrl = Yii::app()->baseUrl . '/sass/css/main.css?v=' . TAG_VERSION;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8"/>
    <title><?= CHtml::encode($this->pageTitle); ?></title>

    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black">
    <link href="<?= $designSystemUrl ?>" rel="stylesheet"/>
    <link href="<?= $baseScriptUrl ?>/common/css/layout.css" rel="stylesheet"/>
    <link href="<?= $baseScriptUrl ?>/common/css/login.css" rel="stylesheet"/>
</head>
<body class="portal portal-login">
    <?= $content ?>
</body>
</html>
