<?php
$baseUrl = Yii::app()->baseUrl;
$cs = Yii::app()->getClientScript();

$form = $this->beginWidget('CActiveForm', [
    'id' => 'classroom-form',
    'enableAjaxValidation' => false,
]);
?>


<div class="classroom-batch">
    <?php if (Yii::app()->user->hasFlash('success') && (!$modelClassroom->isNewRecord)): ?>
        <div class="alert alert-success">
            <?php echo Yii::app()->user->getFlash('success') ?>
        </div>
    <?php endif ?>
    <div class="classroom-batch-panel">

        <?php echo $form->errorSummary($modelClassroom); ?>


        <div class="form-horizontal">

            <div>
                <div id="students">
                    <div class="classroom-batch-row">
                        <div id="widget-StudentsList" class="classroom-students-panel">
                            <?php
                            if (!$modelClassroom->isNewRecord) { ?>
                                <table id="StudentsList" class="table table-bordered table-striped classroom-students-table">
                                    <sumary>Turma <?= CHtml::encode($modelClassroom->name) ?></sumary>
                                    <thead>
                                        <tr>
                                            <th>Nome</th>
                                            <th>Etapa Individual</th>
                                            <th>Situação da matrícula</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        if (isset($enrollments)) {
                                            foreach ($enrollments as $enr) {
                                                $namestg = $enr['id'] . '[edcenso_stage_vs_modality_fk]';
                                                $status = $enr['id'] . '[status]';
                                                echo '<tr><td>' . CHtml::encode($enr['studentName']) . '</a></td>';
                                                echo '<td>' . CHtml::dropDownList($namestg, $enr['stageId'], $optionsStage, ['class' => 'select-search-on t-field-select__input select2-container']) . '</td>';
                                                echo '<td>' . CHtml::dropDownList($status, $enr['status'], StudentEnrollment::getListStatus()) . '</td></tr>';
                                            }
                                            echo "<tr><th>Total:</th><td colspan='2'>" . count($enrollments) . '</td></tr>';
                                        } else {
                                            echo '<tr><th>Não há alunos matriculados.</th></tr>';
                                        } ?>
                                    </tbody>
                                    <tfooter>
                                        <?php
                                        echo '<tr><td colspan="3"><input value="Atualizar Todos" type="submit" class="t-button-primary classroom-batch-submit"><i></i></input></td></tr>'; ?>
                                    </tfooter>
                                </table>
                            <?php
                            } ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php $this->endWidget(); ?>
</div>
