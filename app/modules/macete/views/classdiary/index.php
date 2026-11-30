<?php
/* @var $this ClassdiaryController */
/* @var $classrooms array[] turmas/componentes do professor */
/* @var $minorSchoolingClassrooms array[] turmas de frequência unificada (sem componente) */

$this->setPageTitle('TAG - Diário de Classe MACETE');
?>

<div class="main">
    <h1>Diário de Classe MACETE</h1>

    <?php if (empty($classrooms) && empty($minorSchoolingClassrooms)): ?>
        <div class="t-badge-info t-margin-none--left">
            <span class="t-info_positive t-badge-info__icon"></span>
            Nenhuma turma vinculada ao seu usuário neste ano letivo.
        </div>
    <?php endif; ?>

    <div class="row wrap">
        <?php foreach ($classrooms as $classroom): ?>
            <div class="column clearfix no-grow">
                <a href="<?php echo MaceteRoutes::url(MaceteRoutes::CLASSDIARY_DAYS, [
                    'classroomId' => $classroom['id'],
                    'disciplineId' => $classroom['edcenso_discipline_fk'],
                ]); ?>" class="t-cards">
                    <div class="t-cards-content">
                        <div class="t-tag-primary"><?php echo CHtml::encode($classroom['discipline_name']); ?></div>
                        <div class="t-cards-title"><?php echo CHtml::encode($classroom['name']); ?></div>
                        <div class="t-cards-text clear-margin--left"><?php echo CHtml::encode($classroom['stage_name']); ?></div>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>

        <?php foreach ($minorSchoolingClassrooms as $classroom): ?>
            <div class="column clearfix no-grow">
                <a href="<?php echo MaceteRoutes::url(MaceteRoutes::CLASSDIARY_DAYS, [
                    'classroomId' => $classroom['id'],
                ]); ?>" class="t-cards">
                    <div class="t-cards-content">
                        <div class="t-cards-title"><?php echo CHtml::encode($classroom['name']); ?></div>
                        <div class="t-cards-text clear-margin--left"><?php echo CHtml::encode($classroom['stage_name']); ?></div>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
</div>
