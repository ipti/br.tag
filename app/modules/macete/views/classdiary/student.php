<?php
/* @var $this ClassdiaryController */
/* @var $student StudentIdentification */
/* @var $classroom Classroom */
/* @var $discipline EdcensoDiscipline|null */
/* @var $date string DD/MM/AAAA */
/* @var $hasFault bool */
/* @var $justification string */
/* @var $observation string */

$this->setPageTitle('TAG - Diário de Classe MACETE');
$form = $this->beginWidget('CActiveForm', [
    'id' => 'macete-student-class-diary',
    'enableAjaxValidation' => false,
]);
?>

<div class="main">
    <div class="row">
        <div class="column">
            <h1><?php echo CHtml::encode($student->name); ?></h1>
            <h2><?php echo CHtml::encode($classroom->name) . ' - ' . $date; ?></h2>
        </div>
        <div class="column align-items--center justify-content--end">
            <a class="t-button-secondary" href="<?php echo MaceteRoutes::url(MaceteRoutes::CLASSDIARY_DIARY, $this->contextParams($classroom, $discipline, $date)); ?>">Voltar</a>
        </div>
    </div>
    <hr class="row t-separator">
    <div class="row">
        <div class="column is-half clearfix">
            <div class="t-field-tarea clear-margin--bottom">
                <?php echo CHtml::label('Justificativa de falta', 'justification'); ?>
                <?php echo CHtml::textArea('justification', $justification, array_merge(
    ['maxlength' => 500],
    $hasFault ? [] : ['disabled' => 'disabled', 'title' => 'Só é possível justificar quando o aluno tem falta neste horário.']
)); ?>
            </div>
        </div>
    </div>
    <hr class="row t-separator">
    <div class="row">
        <div class="column is-half clearfix">
            <h3>Avaliação Individual do Aluno</h3>
            <div class="t-field-tarea">
                <?php echo CHtml::label('Observação', 'student_observation'); ?>
                <?php echo CHtml::textArea('student_observation', $observation, ['maxlength' => 500]); ?>
            </div>
        </div>
    </div>
    <div class="mobile-row">
        <?php echo CHtml::submitButton('Salvar', ['class' => 't-button-primary clear-margin--all']); ?>
    </div>
</div>

<?php $this->endWidget(); ?>
