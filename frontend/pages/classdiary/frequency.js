import $ from 'jquery';
import { html, raw } from '../../core/html.js';
import { post } from '../../core/http.js';
import { onPage } from '../../core/page.js';
import { url } from '../../core/url.js';
import { CLASSES_GETFREQUENCY, CLASSES_SAVEFREQUENCY } from '../../routes/classdiary.js';
import { initClassroomFilters } from './shared/classroom-filters.js';
import { buildEnrollmentStatusLabel, padZero } from './shared/enrollment-badge.js';
import { initJustificationModal } from './shared/justification-modal.js';

const EMPTY_JUSTIFICATION_ICON_HTML =
    '<a href="javascript:;" data-toggle="tooltip" class="frequency-justification-icon"><i class="fa fa-file-o"></i><i class="fa fa-file"></i></a>';

/**
 * Célula de aula de um aluno retornada por `ClassesController::actionGetFrequency`.
 *
 * @typedef {object} FrequencyScheduleCell
 * @property {number | string} day
 * @property {number | string} schedule
 * @property {boolean} available
 * @property {boolean} valid
 * @property {boolean} fault
 * @property {string | null} justification
 */

/**
 * Linha de aluno retornada por `ClassesController::actionGetFrequency`.
 *
 * @typedef {object} FrequencyStudentRow
 * @property {number | string} studentId
 * @property {string} studentName
 * @property {number | string | null} status
 * @property {string | null} statusLabel
 * @property {FrequencyScheduleCell[]} schedules
 */

/**
 * Resposta de `ClassesController::actionGetFrequency`.
 *
 * @typedef {object} FrequencyResponse
 * @property {boolean} valid
 * @property {string} [error]
 * @property {FrequencyStudentRow[]} [students]
 */

/**
 * Monta o HTML escapado da tabela de frequência mensal (gestor/coordenação).
 *
 * @param {FrequencyStudentRow[]} students
 * @param {{ classroomId: string, month: string, year: string, fundamentalMaior: number }} meta
 * @returns {string}
 */
export function buildFrequencyTableHtml(students, meta) {
    const firstSchedules = students[0]?.schedules ?? [];

    const dayHeaders = firstSchedules.map((sched) =>
        raw(html`<th>${padZero(sched.day, 2)}/${padZero(meta.month, 2)}/${meta.year}</th>`),
    );

    const generalCheckboxes = firstSchedules.map((sched) => {
        const disabledClass = !sched.available ? ' disabled' : '';
        const disabledAttr = !sched.available ? raw(' disabled') : '';
        // prettier-ignore
        return raw(
            html`<th class="frequency-checkbox-general frequency-checkbox-container${disabledClass}"><input class="frequency-checkbox" type="checkbox"${disabledAttr} classroomId="${meta.classroomId}" day="${sched.day}" month="${meta.month}" year="${meta.year}" schedule="${sched.schedule}"></th>`,
        );
    });

    const studentRows = students.map((student) => {
        const badge = raw(buildEnrollmentStatusLabel(student.status, student.statusLabel));
        const cells = student.schedules.map((schedule) => {
            let justificationIcon = '';
            if (schedule.fault) {
                if (schedule.justification !== null) {
                    // prettier-ignore
                    justificationIcon = html`<a href="javascript:;" data-toggle="tooltip" class="frequency-justification-icon" title="${schedule.justification}"><i class="fa fa-file-text-o"></i><i class="fa fa-file-text"></i></a>`;
                } else {
                    justificationIcon = EMPTY_JUSTIFICATION_ICON_HTML;
                }
            }

            const isDisabled = !schedule.available || !schedule.valid;
            const disabledClass = isDisabled ? ' disabled' : '';
            const disabledAttr = isDisabled ? raw(' disabled') : '';
            const checkedAttr = schedule.fault ? raw(' checked') : '';

            // prettier-ignore
            return raw(
                html`<td class="frequency-checkbox-student frequency-checkbox-container${disabledClass}"><input class="frequency-checkbox" type="checkbox"${disabledAttr}${checkedAttr} classroomId="${meta.classroomId}" studentId="${student.studentId}" day="${schedule.day}" month="${meta.month}" year="${meta.year}" schedule="${schedule.schedule}" fundamentalMaior="${meta.fundamentalMaior}">${raw(justificationIcon)}</td>`,
            );
        });

        // prettier-ignore
        return raw(
            html`<tr><td class="student-name sticky-column">${badge}${student.studentName}</td>${cells}</tr>`,
        );
    });

    // prettier-ignore
    return html`<div class="container-frequency-over"><table class="table-frequency table table-bordered table-striped table-hover"><thead class="t-accordion__head"><tr></tr><tr class="day-row sticky"><th class="sticky-column"></th>${dayHeaders}</tr><tr class="checkbox-row"><th class="checkbox-row sticky-column"></th>${generalCheckboxes}</tr></thead><tbody class="t-accordion__body">${studentRows}</tbody></table></div>`;
}

/**
 * Página de frequência do gestor/coordenação/leitor (`classdiary/classes/frequency`).
 *
 * @param {HTMLElement} root elemento raiz `[data-page="classdiary/frequency"]`
 * @returns {void}
 */
export function initFrequency(root) {
    const $root = $(root);
    const classroomSelect = $root.find('#classroom');
    const monthSelect = $root.find('#month');
    const disciplineSelect = $root.find('#disciplines');
    const frequencyContainer = $root.find('#frequency-container');
    const alertBox = $root.find('.alert-incomplete-data');
    const loading = $root.find('.loading-frequency');

    /**
     * @param {boolean} disabled
     * @returns {void}
     */
    function setControlsBusy(disabled) {
        if (disabled) {
            loading.css('display', 'inline-block');
            $root.find('.table-frequency').css('opacity', 0.3).css('pointer-events', 'none');
        } else {
            loading.hide();
            $root.find('.table-frequency').css('opacity', 1).css('pointer-events', 'auto');
        }
        $root.find('#classroom, #month, #disciplines, #classesSearch').prop('disabled', disabled);
    }

    /** @returns {Promise<void>} */
    async function load() {
        alertBox.hide();
        const fundamentalMaior = Number(classroomSelect.find('option:selected').attr('fundamentalmaior'));
        const monthVal = String(monthSelect.val() ?? '');
        const [year = '', month = ''] = monthVal.split('-');
        const classroomId = String(classroomSelect.val() ?? '');
        const discipline = String(disciplineSelect.val() ?? '');

        setControlsBusy(true);

        /** @type {FrequencyResponse} */
        let data;
        try {
            data = /** @type {FrequencyResponse} */ (
                await post(url(CLASSES_GETFREQUENCY), {
                    classroom: classroomId,
                    discipline,
                    fundamentalMaior,
                    month,
                    year,
                })
            );
        } catch {
            return; // o core/http já exibe o toast de erro
        } finally {
            setControlsBusy(false);
        }

        if (!data || !data.valid) {
            frequencyContainer.hide();
            alertBox.text(data?.error ?? '').show();
            return;
        }

        const students = data.students ?? [];
        const tableMarkup = buildFrequencyTableHtml(students, {
            classroomId,
            month,
            year,
            fundamentalMaior,
        });
        frequencyContainer.html(html`${raw(tableMarkup)}`).show();

        $root.find('.frequency-checkbox-general').each((_, headerCell) => {
            const generalCheckbox = $(headerCell).find('.frequency-checkbox');
            const day = generalCheckbox.attr('day') ?? '';
            const allDay = $root.find(`.frequency-checkbox-student .frequency-checkbox[day="${day}"]`);
            const checkedDay = $root.find(`.frequency-checkbox-student .frequency-checkbox[day="${day}"]:checked`);
            generalCheckbox.prop('checked', allDay.length > 0 && checkedDay.length === allDay.length);
        });

        $root.find('[data-toggle="tooltip"]').tooltip({ container: 'body' });
    }

    initClassroomFilters($root);

    initJustificationModal($root, {
        readInitialText: (icon) => icon.attr('data-original-title') ?? '',
        onSaved: (payload, $scope) => {
            const selector =
                `.table-frequency tbody .frequency-checkbox[studentid="${payload.studentId}"]` +
                `[day="${payload.day}"][month="${payload.month}"][year="${payload.year}"]`;
            const justification = $scope.find(selector).parent().find('.frequency-justification-icon');
            if (payload.justification === '') {
                justification.html('<i class="fa fa-file-o"></i><i class="fa fa-file"></i>');
                justification.attr('data-original-title', '').tooltip('hide');
            } else {
                justification.html('<i class="fa fa-file-text-o"></i><i class="fa fa-file-text"></i>');
                justification.attr('data-original-title', payload.justification).tooltip({ container: 'body' });
            }
        },
    });

    $root.on('change', '#month, #disciplines', () => {
        const hasMonth = String(monthSelect.val() ?? '') !== '';
        const disciplinesVisible = $root.find('.disciplines-container').css('display') !== 'none';
        const hasDiscipline = String(disciplineSelect.val() ?? '') !== '';
        if (hasMonth && (!disciplinesVisible || hasDiscipline)) {
            void load();
        } else {
            frequencyContainer.hide();
            alertBox.hide();
        }
    });

    $root.on('click', '.frequency-checkbox-container', (event) => {
        const container = $(event.currentTarget);
        const input = container.find('.frequency-checkbox');
        if (event.target === event.currentTarget && !container.hasClass('disabled') && !input.prop('disabled')) {
            input.prop('checked', !input.is(':checked')).trigger('change');
        }
    });

    $root.on('change', '.frequency-checkbox', async (event) => {
        const checkbox = $(event.currentTarget);
        const studentId = checkbox.attr('studentId');
        const day = checkbox.attr('day') ?? '';
        const schedule = checkbox.attr('schedule') ?? '';
        const isChecked = checkbox.is(':checked');

        /** @type {Record<string, string | number | undefined>} */
        const payload = {
            classroomId: checkbox.attr('classroomId') ?? '',
            day,
            month: checkbox.attr('month') ?? '',
            year: checkbox.attr('year') ?? '',
            schedule,
            fault: isChecked ? 1 : 0,
        };
        if (studentId !== undefined) {
            payload.studentId = studentId;
        }

        setControlsBusy(true);

        try {
            await post(url(CLASSES_SAVEFREQUENCY), payload);
        } catch {
            // Comportamento preservado do legado: o `complete` atualiza a grade mesmo em erro de rede.
        } finally {
            if (studentId === undefined) {
                const dayCheckboxes = $root.find(
                    `.table-frequency tbody .frequency-checkbox[day="${day}"][schedule="${schedule}"]`,
                );
                dayCheckboxes.prop('checked', isChecked);
                if (isChecked) {
                    dayCheckboxes.each((_, el) => {
                        const cell = $(el).parent();
                        if (!cell.find('.frequency-justification-icon').length) {
                            cell.append(
                                '<a href="javascript:;" data-toggle="tooltip" class="frequency-justification-icon"><i class="fa fa-file-o"></i><i class="fa fa-file"></i></a>',
                            );
                        }
                    });
                } else {
                    dayCheckboxes.parent().find('.frequency-justification-icon').remove();
                }
            } else if (isChecked) {
                checkbox
                    .parent()
                    .append(
                        '<a href="javascript:;" data-toggle="tooltip" class="frequency-justification-icon"><i class="fa fa-file-o"></i><i class="fa fa-file"></i></a>',
                    );
            } else {
                checkbox.parent().find('.frequency-justification-icon').remove();
            }

            setControlsBusy(false);
        }
    });
}

onPage('classdiary/frequency', (root) => initFrequency(root));
