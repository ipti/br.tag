<?php
/* @var $content String Conteúdo da página.
 * @var $this DefaultController
 */
$homeUrl = Yii::app()->controller->module->baseUrl;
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
</head>
<body class="portal <?= CHtml::encode(\Tag\Shared\Frontend\BodyClass::forRoute(Yii::app()->controller?->module?->id, (string) Yii::app()->controller?->id, Yii::app()->controller?->action?->id)) ?>">

    <header class="portal-header">
        <div class="portal-container portal-header__content">
            <a class="portal-header__brand" href="<?= $homeUrl ?>">
                <img src="<?= $baseScriptUrl ?>/common/img/logo.png" height="30" alt="TAG">
                <h1><?= yii::t('schoolreportModule.layout', 'School Report') ?></h1>
            </a>
            <nav class="portal-header__actions">
                <a class="t-button-secondary" href="#" onclick="window.history.back(); return false;">Voltar</a>
                <a class="t-button-secondary" href="<?= Yii::app()->createUrl('schoolreport/default/logout') ?>">Sair</a>
            </nav>
        </div>
    </header>

    <section class="portal-info">
        <div class="portal-container portal-info__content">
            <nav class="portal-breadcrumb" aria-label="Navegação">
                <a href="<?= Yii::app()->createUrl('schoolreport/default/index') ?>"><?= CHtml::encode(mb_strtolower(Yii::app()->user->info['name'])) ?></a>
                <?php if ($this->studentName) { ?>
                    <span class="portal-breadcrumb__separator" aria-hidden="true">&rsaquo;</span>
                    <span><?= CHtml::encode(mb_strtolower($this->studentName)) ?></span>
                    <span class="portal-breadcrumb__separator" aria-hidden="true">&rsaquo;</span>
                    <span class="portal-tabs">
                        <a class="<?= $this->whichSectionIs === 'Frequ&ecirc;ncia' ? 'is-active' : '' ?>"
                           href="<?= Yii::app()->createUrl('schoolreport/default/frequency', ['eid' => $this->eid]) ?>">Frequência</a>
                        <a class="<?= $this->whichSectionIs === 'Notas' ? 'is-active' : '' ?>"
                           href="<?= Yii::app()->createUrl('schoolreport/default/grades', ['eid' => $this->eid]) ?>">Notas</a>
                    </span>
                <?php } ?>
            </nav>
            <?php if ($this->showPrintButton) { ?>
                <button type="button" class="t-button-secondary portal-info__print" onclick="window.print();">Imprimir</button>
            <?php } ?>
        </div>
    </section>

    <main class="portal-reports">
        <div class="portal-container">
            <?= $content ?>
        </div>
    </main>

</body>
</html>
