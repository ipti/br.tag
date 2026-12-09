<?php if ($frequency['valid'] == true): ?>
    <div class="t-badge-info t-margin-none--left"><span class="t-info_positive t-badge-info__icon"></span>Para justificar
        falta e avaliação de Aluno clique no ícone "<span class="t-icon-annotation t-icon"></span>" </div>
    <table aria-label="Tabela de alunos" class="column clearfix tag-table-secondary js-table-frequency">
        <thead>
            <tr>
                <th class="text-align--left">
                    Nome
                </th>
                <th class="text-align--right">
                    Faltas
                </th>
            </tr>
        </thead>
        <tbody>

            <?php foreach ($frequency['students'] as $f):
                ?>
                    <tr>
                        <td>
                            <label class="t-badge-info t-margin-none--left <?= $f['status'] == '1' || $f['status'] == '' ? 'hide' : ''; ?>">
                                <?= CHtml::encode((string) $f['statusLabel']) ?>
                            </label>
                            <?php echo CHtml::encode((string) $f['studentName']); ?>
                        </td>
                        <td class='justify-content--end'>
                            <?php foreach ($f['schedule'] as $s):
                                $isDisabled = ((!$s['available'] || !$s['valid']) ? 'disabled' : '');
                                $urlLink = yii::app()->createUrl('classdiary/default/StudentClassDiary', ['studentId' => $f['studentId'], 'stageFk' => $stageFk, 'classroomId' => $classroomFk, 'schedule' => $s['schedule'], 'date' => $date, 'disciplineFk' => $disciplineFk, 'justification' => $s['justification']]);
                                ?>
                                <a class="<?= 'js-justification ' . $isDisabled ?>" href='<?= CHtml::encode($urlLink) ?>'><span class="t-icon-annotation t-icon"
                                        style="margin:0px 5px 0px 10px;"></span></a><?php echo $frequency['isMinorEducation'] ? '' : CHtml::encode((string) $s['schedule']) . '°' ?>
                                <input class='js-frequency-checkbox' id="<?php echo CHtml::encode((string) $f['studentId']) ?>" type='checkbox' <?= $isDisabled ?>
                                    <?php echo($s['fault'] ? 'checked' : '') ?> data-studentId='<?php echo CHtml::encode((string) $f['studentId']) ?>'
                                    data-classroom_id='<?php echo CHtml::encode((string) $classroomFk) ?>' data-stage_fk='<?php echo CHtml::encode((string) $stageFk) ?>'
                                    data-schedule='<?php echo CHtml::encode((string) $s['schedule']) ?>' />
                            <?php endforeach ?>
                        </td>
                    </tr>
                <?php endforeach ?>
        </tbody>
    </table>
<?php else : ?>
        <div class="t-badge-critical"><span class="t-info_positive t-badge-critical__icon"></span><?= CHtml::encode((string) $frequency['error']); ?>
        </div>
    <?php endif ?>
    <style>
        .disabled {
            pointer-events: none;
            cursor: not-allowed;
        }
    </style>