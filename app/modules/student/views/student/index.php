<?php TFrontend::registerEntry('pages/student/student-list.js'); ?>
<div id="mainPage" class="main" data-page="student/student-list">
    <?= TFrontend::jsonScript('student-list-config', [
        'csrfTokenName' => Yii::app()->request->csrfTokenName,
        'csrfToken' => Yii::app()->request->csrfToken,
    ]) ?>
    <?php
$this->setPageTitle('TAG - ' . Yii::t('default', 'Student Identifications'));
$contextDesc = Yii::t('default', 'Available actions that may be taken on StudentIdentification.');
$this->menu = [
    ['label' => Yii::t('default', 'Create a new StudentIdentification'), 'url' => ['student/create'], 'description' => Yii::t('default', 'This action create a new StudentIdentification')],
];
$themeUrl = Yii::app()->theme->baseUrl;
$cs = Yii::app()->getClientScript();

?>

    <div class="row">
        <div class="column clearfix">
            <h1>
                <?php echo Yii::t('default', 'Student Identifications')?>
            </h1>
            <div class="t-buttons-container">
                <a class="t-button-primary" href="<?= CHtml::normalizeUrl(['create'])?>">
                    <?= Yii::t('default', 'Add')?>
                </a>
                <div class="mobile-row">
                    <a class="t-button-secondary" href="<?= CHtml::normalizeUrl(['create', 'simple' => 1])?>">
                        <?= Yii::t('default', 'Add (Fast)')?>
                    </a>
                    <a class="t-button-secondary"
                        href="<?= Yii::app()->createUrl('wizard/configuration/student')?>">Matrícula em Grupo</a>
                </div>
            </div>
        </div>
    </div>

    <div class="tag-inner">
        <?php if (Yii::app()->user->hasFlash('error')): ?>
        <div class="alert alert-error">
            <?php echo Yii::app()->user->getFlash('error')?>
        </div>
        <?php
    if (isset($buttons)) {
        echo $buttons;
    }
            ?>
        <br />
        <?php
        endif ?>
        <?php if (Yii::app()->user->hasFlash('success')): ?>
        <div class="alert alert-success">
            <?php echo Yii::app()->user->getFlash('success')?>
        </div>
        <?php
            if (isset($buttons)) {
                echo $buttons;
            }
            ?>
        <?php
        endif ?>
        <div class="student-table-panel">
            <div class="grid-view">
                <table id="student-identification-table"
                    class="display js-tag-table student-table
                    tag-table-primary table table-condensed table-striped table-hover table-primary table-vertical-center checkboxs"
                    aria-label="students table">
                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Nome</th>
                            <th>Filiação Principal</th>
                            <th>Data de Nascimento</th>
                            <th>CPF</th>
                            <th>ID INEP</th>
                            <th width="104px" class="student-actions-col">Ações</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
    <div class="columntwo">
    </div>
</div>