<?php
/* @var $this ClassdiaryController */
/* @var $frequency array resultado do StudentService::getFrequency */
/* @var $classroom Classroom */
/* @var $discipline EdcensoDiscipline|null */
/* @var $date string DD/MM/AAAA */

// Mesma tabela do Diário de Classe do TAG (_frequencyElementMobile), com os
// links apontando para o Diário de Classe MACETE.
?>
<h2>Frequência</h2>
<?php if ($frequency['valid'] == true): ?>
    <div class="t-badge-info t-margin-none--left">
        <span class="t-info_positive t-badge-info__icon"></span>
        Para justificar falta e avaliação de Aluno clique no ícone "<span class="t-icon-annotation t-icon"></span>"
    </div>
    <table aria-label="Tabela de alunos" class="column clearfix tag-table-secondary js-table-frequency">
        <thead>
            <tr>
                <th class="text-align--left">Nome</th>
                <th class="text-align--right">Faltas</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($frequency['students'] as $student): ?>
                <tr>
                    <td>
                        <label class="t-badge-info t-margin-none--left <?php echo $student['status'] == '1' || $student['status'] == '' ? 'hide' : ''; ?>">
                            <?php echo CHtml::encode($student['statusLabel']); ?>
                        </label>
                        <?php echo CHtml::encode($student['studentName']); ?>
                    </td>
                    <td class="justify-content--end">
                        <?php foreach ($student['schedule'] as $schedule):
                            $isDisabled = (!$schedule['available'] || !$schedule['valid']) ? 'disabled' : '';
                            $studentUrl = MaceteRoutes::url(
                                MaceteRoutes::CLASSDIARY_STUDENT,
                                $this->contextParams($classroom, $discipline, $date) + [
                                    'studentId' => $student['studentId'],
                                    'schedule' => $schedule['schedule'],
                                ]
                            );
                            ?>
                            <a class="js-justification <?php echo $isDisabled; ?>" href="<?php echo $studentUrl; ?>"><span class="t-icon-annotation t-icon" style="margin:0px 5px 0px 10px;"></span></a><?php echo $frequency['isMinorEducation'] ? '' : $schedule['schedule'] . '°'; ?>
                            <input class="js-macete-frequency-checkbox" type="checkbox" <?php echo $isDisabled; ?>
                                <?php echo $schedule['fault'] ? 'checked' : ''; ?>
                                data-student-id="<?php echo (int) $student['studentId']; ?>"
                                data-schedule="<?php echo (int) $schedule['schedule']; ?>" />
                        <?php endforeach; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php else: ?>
    <div class="t-badge-critical">
        <span class="t-info_positive t-badge-critical__icon"></span><?php echo CHtml::encode($frequency['error']); ?>
    </div>
<?php endif; ?>
<style>
    .js-macete-diary .disabled {
        pointer-events: none;
        cursor: not-allowed;
    }
</style>
