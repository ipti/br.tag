<?php
/** @var DefaultController $this DefaultController */
$this->setPageTitle('TAG - ' . Yii::t('default', 'Diário de Classe'));
$this->breadcrumbs = [
    $this->module->id,
];
TFrontend::registerEntry('pages/classdiary/index.js');
?>
<div class="main" data-page="classdiary/index">
	<h1>Diário de Classe</h1>
	<div class="row wrap js-add-classrooms-cards">
	</div>
</div>
