import $ from 'jquery';
import { html, raw } from '../../core/html.js';
import { post } from '../../core/http.js';
import { onPage } from '../../core/page.js';
import { url } from '../../core/url.js';
import { DEFAULT_CLASSDIARY, DEFAULT_GETDATES, DEFAULT_GETMONTHS } from '../../routes/classdiary.js';

/**
 * Resposta de `DefaultController::actionGetMonths`.
 *
 * @typedef {object} MonthsResponse
 * @property {boolean} valid
 * @property {string} [error]
 * @property {Array<{ id: string, name: string }>} [months]
 */

/**
 * Dia retornado por `DefaultController::actionGetDates`.
 *
 * @typedef {object} ScheduleDayItem
 * @property {number | string} day
 * @property {string} date
 * @property {string} week_day
 */

/**
 * Resposta de `DefaultController::actionGetDates`.
 *
 * @typedef {object} DatesResponse
 * @property {boolean} valid
 * @property {string} [error]
 * @property {ScheduleDayItem[]} [scheduleDays]
 * @property {number | string} [classroom_fk]
 * @property {number | string} [stage_fk]
 * @property {number | string} [discipline_fk]
 * @property {string | null} [discipline_name]
 * @property {string} [classroom_name]
 */

/**
 * Monta o cartão HTML (escapado) de um dia de aula com link para `classDiary`.
 *
 * @param {ScheduleDayItem} day
 * @param {DatesResponse} result
 * @param {string} selectedOptionText
 * @returns {string}
 */
export function classDayCard(day, result, selectedOptionText) {
    const href = url(DEFAULT_CLASSDIARY, {
        classroomFk: result.classroom_fk ?? '',
        stageFk: result.stage_fk ?? '',
        disciplineFk: result.discipline_fk ?? '',
        disciplineName: result.discipline_name ?? '',
        classroomName: result.classroom_name ?? '',
        date: day.date,
    });

    // prettier-ignore
    return html`<div class="column clearfix no-grow"><a href="${href}" class="t-cards"><div class="t-cards-content"><div class="t-tag-primary t-margin-none--left">${selectedOptionText}</div><div class="t-cards-title">${day.date}</div><div class="t-cards-text clear-margin--left">${day.week_day}</div></div></a></div>`;
}

/**
 * Página de dias de aula do Diário de Classe (`classdiary/default/classDays`):
 * carrega os meses do calendário escolar da turma e, ao escolher um mês, lista os cartões de dia.
 *
 * @param {HTMLElement} root elemento raiz `[data-page="classdiary/class-days"]`
 * @param {string} [search] query string da URL (padrão: `document.location.search`)
 * @returns {void}
 */
export function initClassdiaryClassDays(root, search = document.location.search) {
    const $root = $(root);
    const params = new URLSearchParams(search);
    const classroomFk = params.get('classroomFk') ?? '';
    const disciplineFk = params.get('disciplineFk') ?? '';

    const monthSelect = $root.find('select.js-months');
    const loading = $root.find('.loading-frequency');
    const subtitle = $root.find('.js-subtitle');
    const daysContainer = $root.find('.js-days-cards');

    let datesRequestSeq = 0;

    /** @returns {Promise<void>} */
    async function loadMonths() {
        loading.css('display', 'inline-block');
        monthSelect.prop('disabled', true);

        /** @type {MonthsResponse} */
        let data;
        try {
            data = /** @type {MonthsResponse} */ (
                await post(url(DEFAULT_GETMONTHS), { classroom: classroomFk })
            );
        } catch {
            return; // o core/http já exibe o toast de erro
        } finally {
            loading.hide();
            monthSelect.prop('disabled', false);
        }

        if (!data || !data.valid) {
            return;
        }

        const options = [
            new Option('Selecione o Mês/Ano', ''),
            ...(data.months ?? []).map((item) => new Option(item.name, item.id)),
        ];
        if (monthSelect[0]) {
            monthSelect[0].replaceChildren(...options);
        }
        monthSelect.val('').trigger('change.select2');
        monthSelect.select2();
    }

    /**
     * @param {string} monthValue formato `YYYY-M`
     * @returns {Promise<void>}
     */
    async function loadDates(monthValue) {
        const [year = '', month = ''] = monthValue.split('-');
        const seq = ++datesRequestSeq;

        /** @type {DatesResponse} */
        let result;
        try {
            result = /** @type {DatesResponse} */ (
                await post(url(DEFAULT_GETDATES), {
                    year,
                    month,
                    classroom: classroomFk,
                    discipline: disciplineFk,
                })
            );
        } catch {
            return; // o core/http já exibe o toast de erro
        }

        if (seq !== datesRequestSeq) {
            return;
        }

        const selectedOptionText = monthSelect.find('option:selected').text();
        if (result && Array.isArray(result.scheduleDays) && result.scheduleDays.length > 0) {
            const cards = result.scheduleDays.map((day) => raw(classDayCard(day, result, selectedOptionText)));
            subtitle.show();
            daysContainer.html(html`${cards}`);
        } else {
            subtitle.hide();
            daysContainer.empty();
        }
    }

    $root.on('change', 'select.js-months', (event) => {
        const value = $(event.currentTarget).val();
        void loadDates(typeof value === 'string' ? value : '');
    });

    void loadMonths();
}

onPage('classdiary/class-days', (root) => initClassdiaryClassDays(root));
