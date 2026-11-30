<?php
/* @var $this ClassdiaryController */
/* @var $classroom Classroom */
/* @var $discipline EdcensoDiscipline|null */
/* @var $months array[] [month, year, label] */

$this->setPageTitle('TAG - Diário de Classe MACETE');
$cs = Yii::app()->getClientScript();
$cs->registerScriptFile($this->module->baseScriptUrl . '/class-diary-days.js?v=' . TAG_VERSION, CClientScript::POS_END);
?>

<div class="main js-macete-diary-days"
    data-days-url="<?php echo MaceteRoutes::url(MaceteRoutes::CLASSDIARY_GETDAYS, $this->contextParams($classroom, $discipline)); ?>"
    data-diary-url="<?php echo MaceteRoutes::url(MaceteRoutes::CLASSDIARY_DIARY, $this->contextParams($classroom, $discipline)); ?>">
    <div class="row">
        <div class="column">
            <h1><?php echo CHtml::encode($classroom->name); ?></h1>
            <?php if ($discipline !== null): ?>
                <h2><?php echo CHtml::encode($discipline->name); ?></h2>
            <?php endif; ?>
        </div>
        <div class="column align-items--center justify-content--end">
            <a class="t-button-secondary" href="<?php echo MaceteRoutes::url(MaceteRoutes::CLASSDIARY_INDEX); ?>">Voltar</a>
        </div>
    </div>

    <hr class="row t-separator" />
    <?php if (empty($months)): ?>
        <div class="t-badge-critical">
            <span class="t-info_positive t-badge-critical__icon"></span>
            A turma está sem Calendário Escolar vinculado.
        </div>
    <?php else: ?>
        <div class="t-filter-bar">
            <div class="t-filters is-one-quarter t-field-text clear-margin--bottom">
                <div class="t-field-select">
                    <label class="t-field-select__label--required">Mês/Ano</label>
                    <select class="t-field-select__input select-search-on js-months">
                        <option value="">Selecione o Mês/Ano</option>
                        <?php foreach ($months as $month): ?>
                            <option value="<?php echo $month['year'] . '-' . $month['month']; ?>"><?php echo CHtml::encode($month['label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    <?php endif; ?>
    <hr class="row t-separator" />

    <div class="js-subtitle hide">
        <h3>Selecione uma data para preencher o diário</h3>
    </div>
    <div class="t-badge-critical js-days-error hide"></div>
    <div class="row wrap js-days-cards"></div>
</div>
