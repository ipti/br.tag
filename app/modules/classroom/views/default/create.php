<div id="mainPage" class="main" data-page="classroom/form" data-config-id="classroom-form-config">
    <?php
    $this->setPageTitle('TAG - ' . Yii::t('default', 'Create a new Classroom'));
    $title = Yii::t('default', 'Create a new Classroom');
    $contextDesc = Yii::t('default', 'Available actions that may be taken on Classroom.');
    $this->menu = [
        ['label' => Yii::t('default', 'List Classroom'), 'url' => ['index'], 'description' => Yii::t('default', 'This action list all Classrooms, you can search, delete and update')],
    ];
    ?>
    <?php
    echo $this->renderPartial('_form', [
        'stages' => $stages,
        'gradeRules' => $gradeRules,
        'gradeRulesStages' => $gradeRulesStages,
        'modelClassroom' => $modelClassroom,
        'complementaryActivities' => $complementaryActivities,
        'modelTeachingData' => $modelTeachingData,
        'edcensoStageVsModalities' => $edcensoStageVsModalities,
        'modelEnrollments' => $modelEnrollments,
        'title' => $title]);
    ?>
</div>
