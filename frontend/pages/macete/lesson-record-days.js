import $ from 'jquery';
import { html, raw } from '../../core/html.js';
import { post } from '../../core/http.js';
import { onPage } from '../../core/page.js';
import { url } from '../../core/url.js';
import { LESSONSRECORD_DAY, LESSONSRECORD_GETDAYS, LESSONSRECORD_GETMONTHS } from '../../routes/macete.js';
import { REPORTS_MACETEDIARYREPORT } from '../../routes/schoolreport.js';

/**
 * Resposta de `LessonsrecordController::actionGetMonths`.
 *
 * @typedef {object} MonthsResponse
 * @property {boolean} valid
 * @property {string} [error]
 * @property {Array<{ month: number, year: number, label: string }>} [months]
 */

/**
 * Resposta de `LessonsrecordController::actionGetDays`.
 *
 * @typedef {object} DaysResponse
 * @property {boolean} valid
 * @property {string} [error]
 * @property {number | string} [classroom_fk]
 * @property {Array<{ date: string, weekDay: string, registered: boolean, records: unknown[] }>} [days]
 */

/**
 * Cartão de um dia letivo: a data, o dia da semana e se já há registro (e quantos), com o link para a lista do dia.
 *
 * @param {{ date: string, weekDay: string, registered: boolean, records: unknown[] }} day
 * @param {string | number} classroomId
 * @returns {string}
 */
export function dayCard(day, classroomId) {
    const badgeClass = day.registered ? 't-tag-brand' : 't-tag-warning';
    let badgeText = day.registered ? 'Registrada' : 'Pendente';
    if (day.records.length > 1) {
        badgeText += ` (${day.records.length})`;
    }
    const [year, month, dayOfMonth] = day.date.split('-');
    const formattedDate = `${dayOfMonth}/${month}/${year}`;
    const href = url(LESSONSRECORD_DAY, { classroomId, date: day.date });

    // prettier-ignore
    return html`<div class="column clearfix no-grow"><a class="t-cards" href="${href}"><div class="t-cards-content"><div><div class="${badgeClass}">${badgeText}</div><div class="t-tag-primary">${day.weekDay}</div></div><div class="t-cards-title">${formattedDate}</div></div></a></div>`;
}

/**
 * Página "Registrar aula": escolher a turma carrega os meses do calendário escolar; escolher o mês mostra os dias
 * letivos como cartões (com o botão de imprimir o relatório do mês).
 *
 * @param {HTMLElement} root elemento da página
 * @returns {void}
 */
export function initLessonRecordDays(root) {
    const $root = $(root);
    const monthSelect = $root.find('#macete-record-month');
    const errorBox = $root.find('#macete-record-error');
    const subtitle = $root.find('.js-macete-record-subtitle');
    const printLink = $root.find('#macete-record-print');
    const days = $root.find('#macete-record-days');

    /** @returns {void} */
    function resetMonths() {
        monthSelect.prop('disabled', true).html('<option value="">Selecione a turma primeiro</option>');
        days.empty();
        subtitle.addClass('hide');
        printLink.addClass('hide');
    }

    /**
     * @param {string} classroomId
     * @returns {Promise<void>}
     */
    async function loadMonths(classroomId) {
        resetMonths();
        errorBox.addClass('hide');

        if (!classroomId) {
            return;
        }

        /** @type {MonthsResponse} */
        let data;
        try {
            data = /** @type {MonthsResponse} */ (await post(url(LESSONSRECORD_GETMONTHS), { classroom: classroomId }));
        } catch {
            return; // o core/http já avisou a pessoa
        }

        if (!data.valid) {
            errorBox.removeClass('hide').text(data.error || 'Não foi possível carregar os meses.');
            return;
        }

        const options = [
            new Option('Selecione o mês', ''),
            ...(data.months ?? []).map((item) => new Option(item.label, `${item.month}-${item.year}`)),
        ];
        monthSelect[0].replaceChildren(...options);
        monthSelect.prop('disabled', false);
    }

    /**
     * @param {string} classroomId
     * @param {string} month
     * @param {string} year
     * @returns {Promise<void>}
     */
    async function loadDays(classroomId, month, year) {
        days.empty();
        subtitle.addClass('hide');
        errorBox.addClass('hide');
        printLink.addClass('hide');

        /** @type {DaysResponse} */
        let data;
        try {
            data = /** @type {DaysResponse} */ (
                await post(url(LESSONSRECORD_GETDAYS), { classroom: classroomId, month, year })
            );
        } catch {
            return; // o core/http já avisou a pessoa
        }

        if (!data.valid) {
            errorBox.removeClass('hide').text(data.error || 'Não há dias letivos nesse mês.');
            return;
        }

        const classroom = data.classroom_fk ?? classroomId;
        // O relatório recebe a palavra "null" como componente (não vazio): é assim que a tela sempre o chamou.
        const printUrl = url(REPORTS_MACETEDIARYREPORT, { classroomId: classroom, month, year, disciplineId: 'null' });
        printLink.attr('href', printUrl).removeClass('hide');

        days.append(html`${(data.days ?? []).map((day) => raw(dayCard(day, classroom)))}`);
        // pelo CSSOM, como o legado: um `style=` no HTML seria barrado por um CSP sem `unsafe-inline` (R8-FRONT-03)
        days.find('.t-cards-content > div:first-child').css({ display: 'flex', 'align-items': 'center' });

        subtitle.removeClass('hide');
    }

    $root.on('change', '#macete-record-classroom', (event) => {
        void loadMonths(String($(event.currentTarget).val() ?? ''));
    });

    $root.on('change', '#macete-record-month', (event) => {
        const classroomId = String($root.find('#macete-record-classroom').val() ?? '');
        const value = String($(event.currentTarget).val() ?? '');
        if (!classroomId || !value) {
            return;
        }
        const [month, year] = value.split('-');
        void loadDays(classroomId, month, year);
    });
}

onPage('macete/lesson-record-days', (root) => {
    initLessonRecordDays(root);
});
