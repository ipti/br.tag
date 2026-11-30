<?php

$baseScriptUrl = Yii::app()->controller->module->baseScriptUrl;
$cs = Yii::app()->getClientScript();
//$cs->registerScriptFile($baseScriptUrl . '/common/js/grades.js?v='.TAG_VERSION, CClientScript::POS_END);
//$cs->registerScript("vars", "var getGradesUrl = '".Yii::app()->createUrl("schoolreport/default/getGrades", ['eid'=>$eid])."'", CClientScript::POS_BEGIN);
//$cs->registerCssFile($baseScriptUrl . '/common/css/grades.css');

?>

<table id="grades" class="tag-table tag-table-primary portal-table">
    <thead>
    <tr>
        <th id="discipline" class="left aligned">Componente curricular/eixo</th>
        <th class="center aligned">Jan</th>
        <th class="center aligned">Fev</th>
        <th class="center aligned">Mar</th>
        <th class="center aligned">Abr</th>
        <th class="center aligned">Mai</th>
        <th class="center aligned">Jun</th>
        <th class="center aligned">Jul</th>
        <th class="center aligned">Ago</th>
        <th class="center aligned">Set</th>
        <th class="center aligned">Out</th>
        <th class="center aligned">Nov</th>
        <th class="center aligned">Dec</th>
    </tr>
    </thead>
    <tbody>
    <?php foreach ($frequency as $did => $f) {
        $dName = $f['name'];
        $months = $f['months'];
        echo "<tr did='" . (int) $did . "'>"
                        . "<td class='left aligned'>" . CHtml::encode($dName) . '</td>';
        foreach ($months as $month => $m) {
            $badge = '';
            if (isset($m['faults'], $m['classes'])) {
                $faults = $m['faults'];
                $classes = $m['classes'];
                $presence = $classes - $faults;
                $percent = ceil($presence / $classes * 1000) / 10;
                if ($percent >= 90) {
                    $badge = 't-badge-success';
                }
                if ($percent >= 75 && $percent < 90) {
                    $badge = 't-badge-info';
                }
                if ($percent >= 50 && $percent < 75) {
                    $badge = 't-badge-warning';
                }
                if ($percent < 50) {
                    $badge = 't-badge-critical';
                }
                $percent .= '%';
            } else {
                $percent = '-';
            }

            echo "<td class='center aligned'><span class='$badge'>$percent</span></td>";
        }
        echo '</tr>';
    }
?>
    </tbody>
</table>
