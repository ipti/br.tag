<?php
/* @var $this DefaultController */
/* @var $error array */
$safe = SiteController::safeErrorView($error); // sem file/line/trace nem SQL fora de desenvolvimento
$baseScriptUrl = Yii::app()->controller->module->baseScriptUrl;

$this->pageTitle = Yii::app()->name . ' - Error';
?>
<main class="portal-card portal-card--error">
    <div class="portal-card__header">
        <img src="<?= $baseScriptUrl ?>/common/img/logo.png" alt="TAG">
        <h2>Algo inesperado aconteceu</h2>
    </div>
    <div class="portal-card__body">
        <div class="portal-message portal-message--error" role="alert">
            <strong>Atenção! Erro <?= (int) $safe['code'] ?>, <?= CHtml::encode($safe['detail'] !== '' ? $safe['detail'] : $safe['title']) ?></strong>
            <p>
                Acesse o link para entrar em contato com nosso suporte:
                <a target="_blank" rel="noopener" href="https://tagbr.atlassian.net/servicedesk/customer/portal/3">Central de Atendimento TAG</a>
            </p>
        </div>
        <?php if ($safe['technical'] !== null) { ?>
            <div class="portal-technical">
                <p>Informações Técnicas:</p>
                <p><?= CHtml::encode(json_encode($safe['technical'])) ?></p>
            </div>
        <?php } ?>
        <button type="button" class="t-button-primary portal-form__submit" onclick="window.history.back();">Voltar</button>
    </div>
</main>
