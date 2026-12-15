<div id="mainPage" class="main">
    <?php
    $this->setPageTitle('TAG - ' . Yii::t('default', 'Classrooms'));

    $contextDesc = Yii::t('default', 'Available actions that may be taken on Classroom.');
    $this->menu = [
        ['label' => Yii::t('default', 'Create a new Classroom'), 'url' => ['create'], 'description' => Yii::t('default', 'This action create a new Classroom')],
    ];

    $cs = Yii::app()->getClientScript();

    ?>

    <div class="row">
        <div class="column clearfix">
            <h1><?php echo Yii::t('default', 'Classrooms') ?></h1>
            <div class="t-buttons-container">
                <a class="t-button-primary" rel="noopener" href="<?php echo Yii::app()->createUrl('classroom/default/create') ?>"> Adicionar
                    turma</a>
                <div class="mobile-row">
                    <a class="t-button-secondary"
                       href="<?php echo Yii::app()->createUrl('schoolreport/reports/numberstudentsperclassroomreport') ?>"
                       target="_blank" rel="noopener">Relatório Alunos/Turma</a>
                    <a class="t-button-secondary"
                       href="<?php echo Yii::app()->createUrl('schoolreport/reports/instructorsperclassroomreport') ?>"
                       target="_blank" rel="noopener">Relatório Professores/Turma</a>
                </div>
            </div>
        </div>
    </div>

    <div class="tag-inner">
        <div class="t-dropdown pull-right responsive-menu">
            <a class="t-dropdown__toggle dropdown-toggle" data-toggle="dropdown" href="#">
                Menu
                <span class="t-dropdown__caret"></span>
            </a>
            <ul class="t-dropdown__menu dropdown-menu">
                <li><a href="<?php echo Yii::app()->createUrl('classroom/default/create') ?>" class=""><i></i> Adicionar
                        turma</a></li>
                <li><a href="<?php echo Yii::app()->createUrl('schoolreport/reports/numberstudentsperclassroomreport') ?>"
                       class=""><i></i>Relatório Alunos/Turma</a></li>
                <li><a href="<?php echo Yii::app()->createUrl('schoolreport/reports/instructorsperclassroomreport') ?>"
                       class=""><i></i>Relatório Professores/Turma</a></li>
            </ul>
        </div>
        <div class="">
            <?php if (Yii::app()->user->hasFlash('success')): ?>
                <div class="alert alert-success">
                    <?php echo Yii::app()->user->getFlash('success') ?>
                </div>
            <?php elseif (Yii::app()->user->hasFlash('error')): ?>
                <div class="alert alert-error">
                    <?php echo Yii::app()->user->getFlash('error') ?>
                </div>
            <?php else: ?>
                <div class="alert no-show"></div>
            <?php endif; ?>
            <div class="classroom-list-panel">
                <div>
                    <?php
                    $columns = [];
    array_push(
        $columns,
        [
            'name' => 'id',
            'type' => 'raw',
            'value' => '$data->id',
        ]
    );
    array_push(
        $columns,
        [
            'name' => 'name',
            'type' => 'raw',
            'value' => 'CHtml::link($data->name,Yii::app()->createUrl("classroom/default/update",array("id"=>$data->id)))',
            'htmlOptions' => ['width' => '400px', 'class' => 'link-update-grid-view'],
        ]
    );
    array_push(
        $columns,
        [
            'name' => 'enrollmentsCount',
            'header' => 'Mat. Ativas / Total',
            'value' => '$data->activeEnrollmentsCount ."/". $data->enrollmentsCount',
        ]
    );
    array_push(
        $columns,
        [
            'name' => 'edcensoStageVsModalityFk',
            'header' => 'Etapa',
            'value' => '$data->edcensoStageVsModalityFk->name',
            'htmlOptions' => ['width' => '400px'],
        ]
    );
    array_push(
        $columns,
        [
            'name' => 'capacity',
            'header' => 'Capacidade',
            'value' => '$data->capacity',
        ]
    );
    array_push(
        $columns,
        [
            'header' => 'Horário',
            'value' => '$data->initial_hour.":".$data->initial_minute." - ".$data->final_hour.":".$data->final_minute',
            'htmlOptions' => ['width' => '200px'],
            'filter' => false
        ]
    );
    array_push(
        $columns,
        [
            'header' => 'Ações',
            'class' => 'CButtonColumn',
            'template' => '{update}{delete}',
            'buttons' => [
                'update' => [
                    'imageUrl' => Yii::app()->theme->baseUrl . '/img/editar.svg',

                ],
                'delete' => [
                    'imageUrl' => Yii::app()->theme->baseUrl . '/img/deletar.svg',
                ]
            ],
            'updateButtonOptions' => ['class' => 'update classroom-action-edit'],
            'afterDelete' => 'function(link, success, data){
                                data = JSON.parse(data);
                                data.valid
                                    ? $(".alert").addClass("alert-success").removeClass("alert-error").removeClass("no-show").text(data.message)
                                    : $(".alert").removeClass("alert-success").addClass("alert-error").removeClass("no-show").text(data.message);
                            }',
            'htmlOptions' => ['width' => '100px', 'class' => 'classroom-actions-col'],
        ]
    );

    $this->widget('zii.widgets.grid.CGridView', [
        'dataProvider' => $dataProvider,
        'enablePagination' => false,
        'enableSorting' => false,
        'itemsCssClass' => 'js-tag-table tag-table-primary table table-condensed
                        table-striped table-hover table-primary table-vertical-center checkboxs',
        // 'afterAjaxUpdate' => 'function(id, data){initDatatable()}', // causava erro
        'columns' => $columns,
    ]);
    ?>
                </div>
            </div>
        </div>
        <div class="t-menu-item__link">
            <a href="<?php echo Yii::app()->createUrl('wizard/configuration/classroom'); ?>"><?php echo Yii::t('default', 'Reaproveitamento de Turmas') . ' ' . (Yii::app()->user->year - 1) ?></a>
        </div>
    </div>
</div>


