// Troca de etapa de ensino no formulário da turma: busca os componentes curriculares e os calendários da etapa e
// preenche o diálogo de professor e o select de calendário. Vem do `functions.js` (POST `updateDisciplinesAndCalendars`)
// e do `_initialization.js` (POST `getGradesRulesClassroom`, que preenche a estrutura de avaliação).
import $ from 'jquery';
import { html, raw } from '../../../core/html.js';
import { post } from '../../../core/http.js';
import { sanitize } from '../../../core/sanitize.js';
import { url } from '../../../core/url.js';
import { DEFAULT_GETGRADESRULESCLASSROOM, DEFAULT_UPDATEDISCIPLINESANDCALENDARS } from '../../../routes/classroom.js';

const STAGE_FIELD = '#Classroom_edcenso_stage_vs_modality_fk';

/**
 * @param {unknown} value
 * @returns {value is Record<string, unknown>}
 */
function isRecord(value) {
    return value !== null && typeof value === 'object' && !Array.isArray(value);
}

/**
 * Aplica a resposta do servidor (`{ disciplines: [{id, name}], calendars: [{id, title}] }`) à tela. Os nomes entram como
 * texto (`new Option`), nunca como HTML. Preserva o legado: na troca, só os itens criados nesta sessão (`.li-discipline`)
 * que a etapa nova não tem são removidos; sem matriz curricular, todos saem e a lista "sem instrutores" é esvaziada.
 *
 * @param {import('./state.js').FormContext} ctx
 * @param {unknown} data
 * @returns {void}
 */
export function applyStageOptions(ctx, data) {
    const { $root, $dialog } = ctx;
    if (!isRecord(data) || !Array.isArray(data.disciplines) || !Array.isArray(data.calendars)) {
        return;
    }

    const $disciplines = $dialog.find('#Disciplines');
    if (data.disciplines.length) {
        $dialog.find('.no-curricular-matrix-error').hide();
        const ids = data.disciplines.map((item) => item.id);
        $disciplines[0].replaceChildren(
            ...data.disciplines.map((item) => new Option(String(item.name), String(item.id))),
        );
        $root.find('.li-discipline').each((_, element) => {
            if (!ids.includes($(element).attr('discipline'))) {
                $(element).remove();
            }
        });
    } else {
        $dialog.find('.no-curricular-matrix-error').show();
        $disciplines.empty();
        $root.find('.li-discipline').remove();
        $root.find('#DisciplinesWithoutInstructors').empty();
    }

    const $calendars = $root.find('#Calendars');
    if (data.calendars.length) {
        $calendars[0].replaceChildren(
            new Option('Selecione um Calendário', ''),
            ...data.calendars.map((item) => new Option(String(item.title), String(item.id))),
        );
        const selectedOption = $calendars.attr('selectedOption');
        const $options = $calendars.find('option');
        const target =
            selectedOption === ''
                ? $options.first()
                : $options.filter((_, option) => option.getAttribute('value') === selectedOption);
        target.prop('selected', true).trigger('change.select2');
    } else {
        $calendars.empty();
    }
}

/**
 * Busca os componentes e calendários da etapa escolhida. Enquanto espera, a etapa fica desabilitada (salvo a que já nasce
 * com `.disabled-field`) e o ícone de carregamento aparece.
 *
 * @param {import('./state.js').FormContext} ctx
 * @returns {Promise<void>}
 */
export async function loadStageOptions(ctx) {
    const { $root } = ctx;
    const $stage = $root.find(STAGE_FIELD);
    const $loading = $root.find('.loading-disciplines');

    $stage.attr('disabled', 'disabled');
    $loading.css('display', 'inline-block');
    try {
        /** @type {unknown} */
        let response;
        try {
            response = await post(url(DEFAULT_UPDATEDISCIPLINESANDCALENDARS), { id: $stage.val() });
        } catch {
            return; // o core/http já avisou a pessoa
        }
        applyStageOptions(ctx, response);
    } finally {
        if (!$stage.hasClass('disabled-field')) {
            $stage.removeAttr('disabled');
        }
        $loading.hide();
    }
}

/**
 * Preenche a estrutura de avaliação (`#gradeRules`) com as regras da turma e as disponíveis. O servidor já devolve os
 * nomes com o HTML escapado (`CHtml::encode`), então cada nome passa pelo DOMPurify e entra como HTML, como no legado.
 *
 * @param {import('./state.js').FormContext} ctx
 * @returns {Promise<void>}
 */
export async function loadGradeRules(ctx) {
    const classroomId = new URLSearchParams(window.location.search).get('id');
    /** @type {unknown} */
    let response;
    try {
        response = await post(url(DEFAULT_GETGRADESRULESCLASSROOM), { classroom_id: classroomId });
    } catch {
        return; // o core/http já avisou a pessoa
    }
    if (!isRecord(response) || !Array.isArray(response.selected) || !Array.isArray(response.available)) {
        return;
    }

    // Há ids repetidos na página (a estrutura por etapa também usa `gradeRules`): só o primeiro é o desta lista.
    const element = ctx.$root[0].querySelector('#gradeRules');
    if (!element) {
        return;
    }
    const $grades = $(element);

    $grades.empty();
    for (const option of response.selected) {
        $grades.append(
            html`<option value="${option.id}" selected="selected">${raw(sanitize(String(option.name)))}</option>`,
        );
    }
    $grades.append('<option value="">Selecione a Regra de Avaliação</option>');
    for (const option of response.available) {
        $grades.append(html`<option value="${option.id}">${raw(sanitize(String(option.name)))}</option>`);
    }
    $grades.select2();
}

/**
 * Liga a troca de etapa e dispara a primeira carga (a etapa já escolhida na edição).
 *
 * @param {import('./state.js').FormContext} ctx
 * @returns {void}
 */
export function initStage(ctx) {
    const { $root } = ctx;

    $root.on('change', STAGE_FIELD, (event) => {
        if ($(event.currentTarget).val() !== '') {
            void loadStageOptions(ctx);
        }
    });

    void loadGradeRules(ctx);
    if ($root.find(STAGE_FIELD).val() !== '') {
        void loadStageOptions(ctx);
    }
}
