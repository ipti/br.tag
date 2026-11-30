<?php
/* @var $this DefaultController */

// Um bloco por ano letivo (o ano corrente abre expandido); cada aluno é um card com os atalhos de frequência e notas.
$enrollmentsByYear = array_reverse(Yii::app()->user->enrollments, true);
?>

<div class="portal-years">
<?php foreach ($enrollmentsByYear as $year => $enrolls) {
    $current = ($year == date('Y'));
    $statusText = $current ? 'Cursando' : 'Concluído';
    $statusClass = $current ? 't-badge-info' : 't-badge-success'; ?>
    <details class="portal-year"<?= $current ? ' open' : '' ?>>
        <summary class="portal-year__title">Ano <?= (int) $year ?></summary>
        <div class="portal-year__cards">
        <?php foreach ($enrolls as $eid => $info) { ?>
            <article class="t-cards portal-student">
                <div class="t-cards-content">
                    <div class="t-cards-title"><?= CHtml::encode(ucwords(strtolower($info['name']))) ?></div>
                    <div class="t-cards-text clear-margin--left">Turma: <?= CHtml::encode($info['classroom_name']) ?></div>
                    <span class="<?= $statusClass ?> portal-student__status"><?= $statusText ?></span>
                    <div class="portal-student__links">
                        <a class="t-button-secondary" href="<?= Yii::app()->createUrl('schoolreport/default/frequency', ['eid' => $eid]) ?>">Frequência</a>
                        <a class="t-button-secondary" href="<?= Yii::app()->createUrl('schoolreport/default/grades', ['eid' => $eid]) ?>">Notas</a>
                    </div>
                </div>
            </article>
        <?php } ?>
        </div>
    </details>
<?php
} ?>
</div>
