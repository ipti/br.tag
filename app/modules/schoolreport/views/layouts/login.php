<?php
/* @var $content String Conteúdo da página.
 */
$baseScriptUrl = Yii::app()->controller->module->baseScriptUrl;
// O Yii injeta o CSS do design system antes do <title>, ou seja, antes dos <link> abaixo (a cascata não muda).
TFrontend::registerStyle('styles/main.scss');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8"/>
    <title><?= CHtml::encode($this->pageTitle); ?></title>

    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black">
    <link href="<?= $baseScriptUrl ?>/common/css/layout.css" rel="stylesheet"/>
    <link href="<?= $baseScriptUrl ?>/common/css/login.css" rel="stylesheet"/>
</head>
<body class="<?= TFrontend::bodyClass('portal portal-login') ?>">
    <?= $content ?>
</body>
</html>
