<div class="span6 row-fluid control-group btn btn-primary widget innerLR" style="color: red" onclick="save()"></div>
<div data-class="row-fluid btn-danger" class="not-span6 widgetry button btnish innerLRish span-6"></div>
<style>.example { color: red; }</style>
<script>
const route = '?r=student/save';
alert('ready');
</script>
<script type="application/json">{"fixture": true}</script>
<script type="text/x-template"><span>Modelo</span></script>
<script src="fixture.js"></script>
<?php
Yii::app()->clientScript->registerScript('fixture', 'ready()');
Yii::app()->clientScript->registerScriptFile('fixture.js');
echo CHtml::tag('a', ['class' => 'span3 btn-small', 'onclick' => 'save()']);
