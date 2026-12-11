import $ from 'jquery';
import { html, raw } from '../../core/html.js';
import { post } from '../../core/http.js';
import { onPage } from '../../core/page.js';
import { url } from '../../core/url.js';
import { CLASSES_GETFREQUENCY, CLASSES_SAVEFREQUENCY } from '../../routes/classdiary.js';
import { initClassroomFilters } from './shared/classroom-filters.js';
import { buildEnrollmentStatusLabel } from './shared/enrollment-badge.js';
import { initJustificationModal } from './shared/justification-modal.js';

/**
 * Dia de aula retornado por `ClassesController::actionGetFrequency`.
 *
 * @typedef {object} ScheduleDaySummary
 * @property {number | string} day
 * @property {string} date
 */

/**
 * Célula de aula de um aluno retornada por `ClassesController::actionGetFrequency`.
 *
 * @typedef {object} InstructorScheduleCell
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
 * @typedef {object} InstructorStudentRow
 * @property {number | string} studentId
 * @property {string} studentName
 * @property {number | string | null} status
 * @property {string | null} statusLabel
 * @property {InstructorScheduleCell[]} schedules
 */

/**
 * Resposta de `ClassesController::actionGetFrequency` para o professor.
 *
 * @typedef {object} InstructorFrequencyResponse
 * @property {boolean} valid
 * @property {boolean} [isMinor]
 * @property {string} [error]
 * @property {ScheduleDaySummary[]} [scheduleDays]
 * @property {InstructorStudentRow[]} [students]
 */

/**
 * Monta o HTML escapado do acordeão por dia de aula da tela de frequência do professor.
 *
 * @param {InstructorFrequencyResponse} data
 * @param {{ classroomId: string, month: string, year: string }} meta
 * @returns {string}
 */
export function buildInstructorAccordionHtml(data, meta) {
    const isMinor = Boolean(data.isMinor);
    const students = data.students ?? [];
    const scheduleDays = data.scheduleDays ?? [];

    const dayBlocks = scheduleDays.map((scheduleDay) => {
        const dia = String(scheduleDay.day);

        const studentLines = students.map((student) => {
            const badge = raw(buildEnrollmentStatusLabel(student.status, student.statusLabel));
            const checkboxItems = student.schedules
                .filter((sched) => String(sched.day) === dia)
                .map((sched) => {
                    const isDisabled = !sched.available || !sched.valid;
                    const disabledAttr = isDisabled ? raw(' disabled') : '';
                    const checkedAttr = sched.fault ? raw(' checked') : '';
                    const hideIconClass = !sched.fault ? ' hide' : '';
                    const scheduleLabel = isMinor === false ? `${sched.schedule}°` : '';
                    const justificationAttrs =
                        sched.fault && sched.justification !== null
                            ? raw(html` data-toggle="tooltip" data-placement="left" title="${sched.justification}"`)
                            : '';

                    // prettier-ignore
                    return raw(
                        html`<span class="align-items--center"><a href="javascript:;" studentId="${student.studentId}" day="${dia}" data-toggle="tooltip" class="frequency-justification-icon${hideIconClass}" title=""><span class="t-icon-annotation icon-color"></span></a>${scheduleLabel}<span class="frequency-checkbox-container"${disabledAttr}><input class="frequency-checkbox" type="checkbox"${disabledAttr}${checkedAttr} classroomId="${meta.classroomId}" studentId="${student.studentId}" day="${sched.day}" month="${meta.month}" year="${meta.year}" schedule="${sched.schedule}" isMinor="${String(isMinor)}"${justificationAttrs} /></span></span>`,
                    );
                });

            // prettier-ignore
            return raw(
                html`<div class="justify-content--space-between t-padding-small--top t-padding-small--bottom"><div>${badge}${student.studentName}</div><div class="row">${checkboxItems}</div></div>`,
            );
        });

        // prettier-ignore
        return raw(
            html`<div class="ui-accordion-header justify-content--space-between"><div>Aula do dia ${scheduleDay.date}</div><div><span class="t-icon-down_arrow arrow"></span></div></div><div class="ui-accordion-content"><div>${studentLines}</div></div>`,
        );
    });

    return html`<div id="accordion" class="t-accordeon-secondary">${dayBlocks}</div>`;
}

/**
 * Página de frequência do professor (`classdiary/classes/frequency`, view `frequencyInstructor.php`).
 * Reaproveita os módulos `shared/` de filtros, modal de justificativa e badge de matrícula.
 *
 * @param {HTMLElement} root elemento raiz `[data-page="classdiary/frequency-instructor"]`
 * @returns {void}
 */
export function initFrequencyInstructor(root) {
    const $root = $(root);
    const classroomSelect = $root.find('#classroom');
    const monthSelect = $root.find('#month');
    const disciplineSelect = $root.find('#disciplines');
    const frequencyContainer = $root.find('#frequency-container');
    const requiredAlert = $root.find('.alert-required-fields');
    const incompleteAlert = $root.find('.alert-incomplete-data');
    const loading = $root.find('.loading-frequency');

    /**
     * @param {boolean} disabled
     * @returns {void}
     */
    function setControlsBusy(disabled) {
        if (disabled) {
            loading.css('display', 'inline-block');
            $root.find('.table-frequency, .table-frequency-head').css('opacity', 0.3).css('pointer-events', 'none');
        } else {
            loading.hide();
            $root
                .find('.table-frequency')
                .css('opacity', 1)
                .css('pointer-events', 'auto')
                .css('background-color', 'white');
            $root.find('.table-frequency-head').css('opacity', 1).css('pointer-events', 'auto');
        }
        $root.find('#classroom, #month, #disciplines, #classesSearch').prop('disabled', disabled);
    }

    /** @returns {Promise<void>} */
    async function load() {
        const classroomVal = String(classroomSelect.val() ?? '');
        const monthVal = String(monthSelect.val() ?? '');
        const disciplinesVisible = $root.find('.disciplines-container').css('display') !== 'none';
        const disciplineVal = String(disciplineSelect.val() ?? '');

        // Comportamento preservado do legado: compara `classroomVal !== 'Selecione a turma'`.
        if (classroomVal !== 'Selecione a turma' && monthVal !== '' && (!disciplinesVisible || disciplineVal !== '')) {
            requiredAlert.hide();
            incompleteAlert.hide();

            const [year = '', month = ''] = monthVal.split('-');
            setControlsBusy(true);

            /** @type {InstructorFrequencyResponse} */
            let data;
            try {
                // Comportamento preservado do legado: `getFrequency` sem `fundamentalMaior`.
                data = /** @type {InstructorFrequencyResponse} */ (
                    await post(url(CLASSES_GETFREQUENCY), {
                        classroom: classroomVal,
                        discipline: disciplineVal,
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
                incompleteAlert.text(data?.error ?? '').show();
                frequencyContainer.empty();
                return;
            }

            const accordionMarkup = buildInstructorAccordionHtml(data, {
                classroomId: classroomVal,
                month,
                year,
            });
            frequencyContainer.html(html`${raw(accordionMarkup)}`).show();
            $root.find('#accordion').accordion({
                collapsible: true,
                icons: null,
            });
        } else {
            requiredAlert.show();
            frequencyContainer.hide();
            incompleteAlert.hide();
        }
    }

    initClassroomFilters($root);

    initJustificationModal($root, {
        readInitialText: (_icon, checkbox) => checkbox.attr('title') ?? '',
        onSaved: (payload, $scope) => {
            const selector =
                `.frequency-checkbox[studentid="${payload.studentId}"][schedule="${payload.schedule}"]` +
                `[day="${payload.day}"][month="${payload.month}"][year="${payload.year}"]`;
            const wrapper = $scope.find(selector).parent().parent();
            const justification = wrapper.find('.frequency-justification-icon');

            if (payload.justification === '') {
                justification.attr('title', '').tooltip('hide');
            } else {
                wrapper.find('.frequency-checkbox').attr('title', payload.justification);
                justification.attr('title', payload.justification).tooltip({ container: 'body' });
            }
        },
    });

    $root.on('change', '.js-load-frequency', () => {
        void load();
    });

    $root.on('click', '.frequency-checkbox-container', (event) => {
        const container = $(event.currentTarget);
        if (event.target === event.currentTarget && !container.hasClass('disabled')) {
            const input = container.find('.frequency-checkbox');
            input.prop('checked', !input.is(':checked')).trigger('change');
        }
    });

    $root.on('change', '.frequency-checkbox', async (event) => {
        const checkbox = $(event.currentTarget);
        const monthVal = String(monthSelect.val() ?? '');
        const [year = '', month = ''] = monthVal.split('-');

        setControlsBusy(true);

        try {
            await post(url(CLASSES_SAVEFREQUENCY), {
                classroomId: checkbox.attr('classroomId') ?? '',
                day: checkbox.attr('day') ?? '',
                month,
                year,
                schedule: checkbox.attr('schedule') ?? '',
                studentId: checkbox.attr('studentId') ?? '',
                fault: checkbox.is(':checked') ? 1 : 0,
            });
        } catch {
            // Comportamento preservado do legado: `toggleClass('hide')` roda mesmo em erro de rede.
        } finally {
            checkbox.parent().parent().find('.frequency-justification-icon').toggleClass('hide');
            setControlsBusy(false);
        }
    });
}

onPage('classdiary/frequency-instructor', (root) => initFrequencyInstructor(root));
