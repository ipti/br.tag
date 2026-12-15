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
                                    <tr><th>Nome</th><th>Tipo de Matrícula</th><th>Situação na Série</th></tr>
                                </thead>
                                <tbody>
                                     <?php
                                     if (isset($enrollments)) {
                                         foreach ($enrollments as $enr) {
                                             $optionsAdt = ['0' => 'MI', '1' => 'MC', '4' => 'MR', '3' => 'MT'];
                                             $optionsCss = ['0' => 'N', '1' => 'P', '2' => 'R'];
                                             $namecss = $enr['id'] . '[current_stage_situation]';
                                             $nameadt = $enr['id'] . '[admission_type]';
                                             echo '<tr><td>' . CHtml::encode($enr['studentName']) . '</a></td><td>' . CHtml::dropDownList($nameadt, $enr['admissionType'], $optionsAdt) . '</td>';
                                             echo '<td>' . CHtml::dropDownList($namecss, $enr['currentStageSituation'], $optionsCss) . '</td></tr>';
                                         }
                                         echo '<tr><th>Total:</th><td>' . count($enrollments) . '</td></tr>';
                                     } else {
                                         echo '<tr><th>Não há alunos matriculados.</th></tr>';
                                     } ?>
                                </tbody>
                                <tfooter>
                                    <?php
                                    echo '<tr><td><input value="Atualizar Todos" type="submit" class="t-button-primary classroom-batch-submit"><i></i></input></td></tr>'; ?>
                                </tfooter>
                            </table>
                            <?php
                            }?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php $this->endWidget(); ?>
</div>

