<?php
$baseUrl = Yii::app()->baseUrl;
$cs = Yii::app()->getClientScript();

$form = $this->beginWidget('CActiveForm', array(
    'id' => 'classroom-form',
    'enableAjaxValidation' => false,
));
?>


<div class="innerLR">
    <?php if (Yii::app()->user->hasFlash('success') && (!$modelClassroom->isNewRecord)): ?>
        <div class="alert alert-success">
            <?php echo Yii::app()->user->getFlash('success') ?>
        </div>
    <?php endif ?>
    <div class="widget widget-tabs border-bottom-none">

        <?php echo $form->errorSummary($modelClassroom); ?>


        <div class="widget-body form-horizontal">

            <div>
                <div id="students">
                    <div class="row-fluid">
                        <div id="widget-StudentsList" class="widget" style="margin-top: 8px;">
                            <?php
                            if (!$modelClassroom->isNewRecord) {
                                $classroom = $modelClassroom->id;
                                $criteria = new CDbCriteria();
                                $criteria->alias = 'e';
                                $criteria->select = '*';
                                $criteria->join = 'JOIN student_identification s ON s.id = e.student_fk';
                                $criteria->condition = 'classroom_fk = :classroom_fk';
                                $criteria->params = [':classroom_fk' => (int) $classroom];
                                $criteria->order = 's.name';
                                $enrollments = StudentEnrollment::model()->findAll($criteria);
                                ?>
                                <style type="text/css" media="print">
                                    a[href]:after {
                                        content: "" !important;
                                    }
                                </style>
                                <table id="StudentsList" class="table table-bordered table-striped" style="display: table;">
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
                                                $namestg = $enr->id . '[edcenso_stage_vs_modality_fk]';
                                                $status = $enr->id . '[status]';
                                                echo "<tr><td>" . CHtml::encode($enr->studentFk->name) . "</a></td>";
                                                echo "<td>" . CHtml::dropDownList($namestg, $enr->edcenso_stage_vs_modality_fk, $optionsStage, ['class' => 'select-search-on t-field-select__input select2-container']) . "</td>";
                                                echo "<td>" . CHtml::dropDownList($status, $enr->status, StudentEnrollment::getListStatus()) . "</td></tr>";
                                            }
                                            echo "<tr><th>Total:</th><td colspan='2'>" . count($enrollments) . "</td></tr>";
                                        } else {
                                            echo "<tr><th>Não há alunos matriculados.</th></tr>";
                                        }
                                        ?>
                                    </tbody>
                                    <tfooter>
                                        <?php
                                        echo '<tr><td colspan="3"><input value="Atualizar Todos" type="submit" class="btn btn-icon btn-primary"><i></i></input></td></tr>';
                                        ?>
                                    </tfooter>
                                </table>
                            <?php } ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php $this->endWidget(); ?>
</div>
