<div id="mainPage" class="main">
    <?php
    $this->setPageTitle('TAG - ' . Yii::t('default', 'Update StudentEnrollment'));
    $title = Yii::t('default', 'Update StudentEnrollment');
    $contextDesc = Yii::t('default', 'Available actions that may be taken on StudentEnrollment.');
    $this->menu = [
        [
            'label' => Yii::t('default', 'Create a new StudentEnrollment'),
            'url' => ['create'],
            'description' => Yii::t('default', 'This action create a new StudentEnrollment')],
        [
            'label' => Yii::t('default', 'List StudentEnrollment'),
            'url' => ['index'],
            'description' => Yii::t('default', 'This action list all Student Enrollments, you can search, delete and update')],
    ];
    ?>

    <div class="twoColumn">
        
        <div class="columnone student-enrollment-update-col">
            <?php
             echo $this->renderPartial('_form', [
                 'model' => $model,
                 'modelStudentIdentification' => $modelStudentIdentification,
                 'transoption' => $transoption,
                 'classrooms' => $classrooms,
                 'title' => $title]);
    ?>       
        </div>
        <div class="columntwo">
        </div>
    </div>
</div>