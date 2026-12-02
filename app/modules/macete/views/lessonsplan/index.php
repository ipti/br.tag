<?php
/* @var $this LessonsplanController */
/* @var $dataProvider CActiveDataProvider */
/* @var $stages array */
/* @var $disciplines array */
/* @var $templateStages array */
/* @var $templateDisciplines array */
/* @var $filters array */

TFrontend::registerEntry('pages/macete/lesson-plan-index.js');

$this->setPageTitle('TAG - Planos MACETE');
?>

<div id="mainPage" class="main" data-page="macete/lesson-plan-index">
    <div class="row-fluid">
        <div class="span12">
            <h1>Planos MACETE</h1>
            <div class="t-buttons-container">
                <a class="t-button-primary" href="<?php echo MaceteRoutes::url(MaceteRoutes::LESSONSPLAN_CREATE); ?>">
                    Novo plano
                </a>
                <a class="t-button-secondary" href="<?php echo MaceteRoutes::url(MaceteRoutes::LESSONSRECORD_INDEX); ?>">
                    Registrar aula
                </a>
                <a class="t-button-secondary" href="#" data-toggle="modal" data-target="#js-macete-use-template">
                    Usar modelo
                </a>
                <?php if (TagUtils::checkAccess(TRole::ADMIN)): ?>
                    <a class="t-button-secondary" href="<?php echo MaceteRoutes::url(MaceteRoutes::TEMPLATES_INDEX); ?>">
                        Gerenciar modelos
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if (Yii::app()->user->hasFlash('success')): ?>
        <div class="alert alert-success"><?php echo Yii::app()->user->getFlash('success'); ?></div>
    <?php endif; ?>
    <?php if (Yii::app()->user->hasFlash('error')): ?>
        <div class="alert alert-error"><?php echo Yii::app()->user->getFlash('error'); ?></div>
    <?php endif; ?>

    <form method="get" class="mobile-row align-items--end">
        <input type="hidden" name="r" value="macete/lessonsplan/index">
        <div class="column t-field-select clearleft is-one-quarter">
            <?php echo CHtml::label('Etapa', 'stage', ['class' => 't-field-select__label']); ?>
            <?php echo CHtml::dropDownList(
    'stage',
    $filters['stage'],
    CHtml::listData($stages, 'id', 'name'),
    [
        'class' => 'select-search-on t-field-select__input',
        'prompt' => 'Todas as etapas',
    ]
); ?>
        </div>
        <div class="column t-field-select is-one-quarter">
            <?php echo CHtml::label('Componente', 'discipline', ['class' => 't-field-select__label']); ?>
            <?php echo CHtml::dropDownList(
                'discipline',
                $filters['discipline'],
                CHtml::listData($disciplines, 'id', 'name'),
                [
                    'class' => 'select-search-on t-field-select__input',
                    'prompt' => 'Todos os componentes',
                ]
            ); ?>
        </div>
        <div class="column t-buttons-container">
            <button type="submit" class="t-button-primary">Filtrar</button>
            <a class="t-button-secondary" href="<?php echo MaceteRoutes::url(MaceteRoutes::LESSONSPLAN_INDEX); ?>">Limpar</a>
        </div>
    </form>

    <div class="tag-inner">
        <div class="widget clearmargin">
            <div class="widget-body">
                <?php $this->widget('zii.widgets.grid.CGridView', [
                    'dataProvider' => $dataProvider,
                    'enablePagination' => false,
                    'enableSorting' => false,
                    'ajaxUpdate' => false,
                    'itemsCssClass' => 'js-tag-table tag-table-primary tag-table table table-condensed table-striped table-hover table-primary table-vertical-center',
                    'columns' => [
                        [
                            'header' => 'Plano',
                            'name' => 'name',
                            'type' => 'raw',
                            'value' => 'CHtml::link(CHtml::encode($data->name), MaceteRoutes::url(MaceteRoutes::LESSONSPLAN_UPDATE, ["id" => $data->id]))',
                            'htmlOptions' => ['width' => '18%', 'class' => 'link-update-grid-view'],
                        ],
                        [
                            'header' => 'Código',
                            'name' => 'code',
                            'value' => 'CHtml::encode($data->code)',
                            'htmlOptions' => ['width' => '8%'],
                        ],
                        [
                            'header' => 'Tema',
                            'name' => 'theme',
                            'value' => '$data->theme',
                            'htmlOptions' => ['width' => '18%'],
                        ],
                        [
                            'header' => 'Professor',
                            'name' => 'users_fk',
                            'value' => '$data->usersFk !== null ? $data->usersFk->name : ""',
                            'htmlOptions' => ['width' => '14%'],
                        ],
                        [
                            'header' => 'Etapas',
                            'name' => 'edcenso_stage_vs_modality_fk',
                            'value' => '$data->getStageNames()',
                            'htmlOptions' => ['width' => '14%'],
                        ],
                        [
                            'header' => 'Componente',
                            'name' => 'edcenso_discipline_fk',
                            'value' => '$data->getDisciplineNames()',
                            'htmlOptions' => ['width' => '12%'],
                        ],
                        [
                            'header' => 'Habilidades',
                            'type' => 'raw',
                            'value' => 'CHtml::encode($data->getAbilityCodes())',
                            'htmlOptions' => ['width' => '10%'],
                        ],
                        [
                            'header' => 'Acoes',
                            'class' => 'CButtonColumn',
                            'template' => '{update}{record}{delete}',
                            'buttons' => [
                                'update' => [
                                    'imageUrl' => Yii::app()->theme->baseUrl . '/img/editar.svg',
                                    'url' => 'MaceteRoutes::url(MaceteRoutes::LESSONSPLAN_UPDATE, ["id" => $data->id])',
                                ],
                                'record' => [
                                    'imageUrl' => Yii::app()->theme->baseUrl . '/img/buttonIcon/start.svg',
                                    'url' => 'MaceteRoutes::url(MaceteRoutes::LESSONSRECORD_INDEX)',
                                    'options' => ['title' => 'Registrar aula'],
                                ],
                                'delete' => [
                                    'imageUrl' => Yii::app()->theme->baseUrl . '/img/deletar.svg',
                                    'url' => 'MaceteRoutes::url(MaceteRoutes::LESSONSPLAN_DELETE, ["id" => $data->id])',
                                ],
                            ],
                            'updateButtonOptions' => ['style' => 'margin-right: 12px;'],
                            'deleteButtonOptions' => ['style' => 'cursor: pointer; margin-left: 12px;'],
                            'htmlOptions' => ['width' => '90px', 'style' => 'text-align: center'],
                        ],
                    ],
                ]); ?>
            </div>
        </div>
    </div>

    <div class="modal fade t-modal-container larger scrollable-body" id="js-macete-use-template" tabindex="-1" role="dialog">
        <div class="modal-dialog" role="document">
            <div class="t-modal__header">
                <h4 class="t-title">Usar plano modelo</h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <img src="<?php echo Yii::app()->theme->baseUrl; ?>/img/Close.svg" alt="">
                </button>
            </div>
            <div class="t-modal__body">
                <div class="js-macete-template-loading">Carregando modelos...</div>
                <div class="js-macete-template-empty hide">Nenhum plano modelo cadastrado ainda.</div>
                <div class="js-macete-template-search hide">
                    <div class="mobile-row">
                        <div class="column clearleft is-one-quarter">
                            <div class="t-field-text">
                                <label class="t-field-text__label" for="js-macete-template-code">Código do plano</label>
                                <input type="text" id="js-macete-template-code" class="t-field-text__input" placeholder="Ex.: MAT-001" autocomplete="off">
                            </div>
                        </div>
                        <div class="column">
                            <div class="t-field-text">
                                <label class="t-field-text__label" for="js-macete-template-text">Pesquisar</label>
                                <input type="text" id="js-macete-template-text" class="t-field-text__input" placeholder="Digite palavras do título ou do tema" autocomplete="off">
                            </div>
                        </div>
                    </div>
                    <div class="mobile-row">
                        <div class="column clearleft t-field-select">
                            <label class="t-field-select__label" for="js-macete-template-stage">Etapa</label>
                            <?php echo CHtml::dropDownList(
                                'js-macete-template-stage',
                                '',
                                CHtml::listData($templateStages, 'id', 'name'),
                                [
                                    'id' => 'js-macete-template-stage',
                                    'class' => 't-field-select__input',
                                    'prompt' => 'Todas as etapas',
                                ]
                            ); ?>
                        </div>
                        <div class="column t-field-select">
                            <label class="t-field-select__label" for="js-macete-template-discipline">Componente</label>
                            <?php echo CHtml::dropDownList(
                                'js-macete-template-discipline',
                                '',
                                CHtml::listData($templateDisciplines, 'id', 'name'),
                                [
                                    'id' => 'js-macete-template-discipline',
                                    'class' => 't-field-select__input',
                                    'prompt' => 'Todos os componentes',
                                ]
                            ); ?>
                        </div>
                    </div>
                    <p class="js-macete-template-count"></p>
                </div>
            </div>
            <div class="t-modal__body t-modal__scroll js-macete-template-list hide">
                <table class="tag-table tag-table-primary">
                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Tema da aula</th>
                            <th>Etapa</th>
                            <th>Componente</th>
                        </tr>
                    </thead>
                    <tbody class="macete-template-results js-macete-template-results"></tbody>
                </table>
            </div>
            <div class="t-modal__body t-modal__footer row reverse">
                <div class="t-buttons-container justify-content--center">
                    <button type="button" class="t-button-secondary" data-dismiss="modal">Cancelar</button>
                </div>
                <div class="t-buttons-container justify-content--center">
                    <button type="button" class="t-button-primary js-macete-use-template-confirm hide">
                        Usar este modelo
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
