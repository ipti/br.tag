<?php
/* @var $this ClassdiaryController */
/* @var $classroom Classroom */
/* @var $discipline EdcensoDiscipline|null */
/* @var $date string DD/MM/AAAA */
/* @var $plans MaceteLessonPlan[] */
/* @var $records MaceteLessonRecord[] */
/* @var $frequency array resultado do StudentService::getFrequency */

$this->setPageTitle('TAG - Diário de Classe MACETE');
$baseScriptUrl = $this->module->baseScriptUrl;
$themeUrl = Yii::app()->theme->baseUrl;
$cs = Yii::app()->getClientScript();
$cs->registerCssFile($themeUrl . '/css/quill.snow.css?v=' . TAG_VERSION);
$cs->registerScriptFile($themeUrl . '/js/quill.min.js?v=' . TAG_VERSION, CClientScript::POS_END);
$cs->registerScriptFile($baseScriptUrl . '/macete.js?v=' . TAG_VERSION, CClientScript::POS_END);
$cs->registerScriptFile($baseScriptUrl . '/rich-text.js?v=' . TAG_VERSION, CClientScript::POS_END);
$cs->registerScriptFile($baseScriptUrl . '/class-diary.js?v=' . TAG_VERSION, CClientScript::POS_END);

$context = $this->contextParams($classroom, $discipline, $date);
$diaryUrl = MaceteRoutes::url(MaceteRoutes::CLASSDIARY_DIARY, $context);
?>

<div class="main js-macete-diary"
    data-save-record-url="<?php echo MaceteRoutes::url(MaceteRoutes::CLASSDIARY_SAVERECORD, $context); ?>"
    data-save-frequency-url="<?php echo MaceteRoutes::url(MaceteRoutes::CLASSDIARY_SAVEFREQUENCY, $context); ?>">
    <div class="row">
        <div class="column">
            <h1><?php echo CHtml::encode($classroom->name) . ' - ' . $date; ?></h1>
            <?php if ($discipline !== null): ?>
                <h2><?php echo CHtml::encode($discipline->name); ?></h2>
            <?php endif; ?>
        </div>
        <div class="column align-items--center justify-content--end">
            <a class="t-button-secondary" href="<?php echo MaceteRoutes::url(MaceteRoutes::CLASSDIARY_DAYS, $this->contextParams($classroom, $discipline)); ?>">Voltar</a>
        </div>
    </div>

    <?php if (Yii::app()->user->hasFlash('success')): ?>
        <div class="alert alert-success"><?php echo Yii::app()->user->getFlash('success'); ?></div>
    <?php endif; ?>
    <div class="alert alert-error js-validate hide"></div>

    <hr class="t-separator">
    <h2>Conteúdo ministrado em sala de aula</h2>

    <?php if (!empty($records)): ?>
        <table aria-label="Aulas ministradas" class="tag-table-secondary">
            <thead>
                <tr>
                    <th class="text-align--left">Plano MACETE</th>
                    <th class="text-align--left">Anotações de Aula</th>
                    <th class="text-align--left">Habilidades</th>
                    <th class="text-align--right">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($records as $record): ?>
                    <tr>
                        <td><?php echo $record->lessonPlanFk !== null ? CHtml::encode($record->lessonPlanFk->name) : ''; ?></td>
                        <td><?php echo MaceteRichTextSanitizer::sanitize((string) $record->executed_content); ?></td>
                        <td><?php echo CHtml::encode($record->getAbilityCodes()); ?></td>
                        <td class="text-align--right">
                            <a href="<?php echo MaceteRoutes::url(MaceteRoutes::LESSONSRECORD_UPDATE, ['id' => $record->id, 'returnUrl' => $diaryUrl]); ?>" title="Editar">
                                <img src="<?php echo $themeUrl; ?>/img/editar.svg" alt="Editar">
                            </a>
                            <a href="#" class="js-macete-delete-record" title="Excluir"
                                data-url="<?php echo MaceteRoutes::url(MaceteRoutes::LESSONSRECORD_DELETE, ['id' => $record->id]); ?>"
                                data-redirect="<?php echo $diaryUrl; ?>">
                                <img src="<?php echo $themeUrl; ?>/img/deletar.svg" alt="Excluir">
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <div class="t-badge-info t-margin-none--left">
            <span class="t-info_positive t-badge-info__icon"></span>
            Nenhuma aula registrada neste dia ainda.
        </div>
    <?php endif; ?>

    <div class="row">
        <div class="column t-buttons-container clearfix">
            <a class="clear-margin--all t-button-secondary js-new-class-content">Nova Aula</a>
        </div>
    </div>

    <div class="hide js-add-new-class-content-form">
        <h2>Adicionar aula</h2>
        <?php if (empty($plans)): ?>
            <div class="t-badge-critical">
                <span class="t-info_positive t-badge-critical__icon"></span>
                Você não tem planos MACETE para esta etapa<?php echo $discipline !== null ? ' e componente' : ''; ?> neste ano letivo.
                Cadastre um plano em Plano MACETE.
            </div>
        <?php else: ?>
            <div class="row">
                <div class="column is-two-fifths clearfix t-field-select">
                    <label class="t-field-select__label--required" for="macete-diary-plan">Plano MACETE</label>
                    <?php echo CHtml::dropDownList(
    'planId',
    '',
    CHtml::listData($plans, 'id', 'name'),
    [
        'id' => 'macete-diary-plan',
        'class' => 'select-search-on t-field-select__input js-macete-diary-plan',
        'prompt' => 'Selecione um plano',
        'style' => 'width: 100%;',
    ]
); ?>
                </div>
            </div>
            <div class="row">
                <div class="column is-two-fifths t-field-tarea clearfix">
                    <label class="t-field-tarea__label--required" for="macete-diary-content">Anotações de Aula</label>
                    <textarea id="macete-diary-content" class="t-field-tarea__input js-macete-diary-content" rows="8"
                        placeholder="Registre o conteúdo efetivamente trabalhado."></textarea>
                </div>
            </div>
            <div class="row">
                <div class="column is-two-fifths clearfix t-field-select">
                    <label class="t-field-select__label">Habilidades BNCC registradas</label>
                    <input type="hidden" class="js-macete-ability-search t-field-select__input">
                    <div class="courseplan-abilities-selected js-macete-abilities-selected"></div>
                </div>
            </div>
            <div class="row">
                <div class="column t-buttons-container clearfix">
                    <a class="clear-margin--all t-button-primary js-macete-save-record">Salvar Aula Ministrada</a>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <hr class="t-separator">
    <div class="row">
        <div class="column">
            <?php $this->renderPartial('_frequency', [
                'frequency' => $frequency,
                'classroom' => $classroom,
                'discipline' => $discipline,
                'date' => $date,
            ]); ?>
        </div>
    </div>
</div>
