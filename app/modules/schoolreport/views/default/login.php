<?php
/* @var $this DefaultController */
/* @var $model LoginForm */

$baseScriptUrl = Yii::app()->controller->module->baseScriptUrl;
?>

<main class="portal-card portal-card--login">
    <div class="portal-card__header">
        <img src="<?= $baseScriptUrl ?>/common/img/logo.png" alt="TAG">
        <h2>Acesso ao Boletim Escolar</h2>
    </div>
    <div class="portal-card__body">
        <?php
        $form = $this->beginWidget('CActiveForm', [
            'id' => 'LoginForm',
            'enableAjaxValidation' => false,
            'htmlOptions' => ['class' => 'portal-form'],
        ]);
        ?>
            <label class="portal-field">
                <span>CPF do responsável</span>
                <input class="t-field-text" maxlength="11" type="text" name="LoginForm[username]" placeholder="CPF" inputmode="numeric" autocomplete="username">
            </label>
            <label class="portal-field">
                <span>Senha</span>
                <input class="t-field-text" type="password" name="LoginForm[password]" placeholder="Senha" autocomplete="current-password">
            </label>
            <input type="submit" class="t-button-primary portal-form__submit" value="Acessar"/>
            <?php if ($model->hasErrors()) { ?>
                <div class="portal-message portal-message--error" role="alert"><?= $form->errorSummary($model); ?></div>
            <?php } ?>
        <?php $this->endWidget(); ?>
    </div>
</main>
