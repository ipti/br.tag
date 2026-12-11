<?php
/** @var DefaultController $this DefaultController */
$this->setPageTitle('TAG - ' . Yii::t('default', 'Diário de Classe'));
$this->breadcrumbs = [
    $this->module->id,
];
TFrontend::registerEntry('pages/classdiary/class-days.js');
?>
<div class="main" data-page="classdiary/class-days">
<h1><?php echo CHtml::encode((string) $classroomName); ?></h1>
<h2><?php echo CHtml::encode((string) ($disciplineName ?? '')); ?></h2>

    <hr class="row t-separator" />
    <div class="t-filter-bar">
        <div class="t-filters is-one-quarter t-field-text clear-margin--bottom">
            <div class="t-field-select">
                <label class="t-field-select__label--required">Mês/Ano</label>
                <select class="t-field-select__input js-months">
                    <option value="">Selecione um mês</option>
                </select>
            </div>
        </div>
    </div>
    <hr class="row t-separator" />
    <div class="js-subtitle hide">
        <h3>Selecione uma data para preencher o diário</h3>
    </div>
    <div class="row wrap js-days-cards">

    </div>
</div>
