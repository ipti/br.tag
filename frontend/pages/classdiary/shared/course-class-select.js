import { html } from '../../../core/html.js';

/**
 * Aula de plano de curso retornada por `DefaultController::actionGetClassesContents`.
 *
 * @typedef {object} CourseClassItem
 * @property {number | string} id
 * @property {string} cpname
 * @property {number | string} order
 * @property {string} content
 * @property {number | string | null} [edid]
 * @property {string | null} [edname]
 */

/**
 * Monta o texto da `<option>` no formato `plano|ordem|conteúdo|disciplina`.
 * Preserva o separador `|` do legado (entradas contendo `|` no conteúdo sofrem o mesmo split).
 *
 * @param {CourseClassItem} courseClass
 * @returns {string}
 */
export function optionLabel(courseClass) {
    return `${courseClass.cpname}|${courseClass.order}|${courseClass.content}|${courseClass.edname ?? ''}`;
}

/**
 * Cria o elemento `<option>` via DOM (sem concatenação de HTML) preservando os atributos legados.
 *
 * @param {CourseClassItem} courseClass
 * @returns {HTMLOptionElement}
 */
export function buildCourseClassOption(courseClass) {
    const option = new Option(optionLabel(courseClass), String(courseClass.id));
    option.setAttribute('disciplineid', String(courseClass.edid ?? ''));
    option.setAttribute('disciplinename', String(courseClass.edname ?? ''));
    return option;
}

/**
 * Formata um item selecionado no select2 de `#coursePlan`, escapando todos os campos vindos do banco.
 *
 * @param {{ text?: string }} state
 * @returns {string}
 */
export function formatSelection(state) {
    const textArray = String(state.text ?? '').split('|');
    const planName = textArray[0] ?? '';
    const order = textArray[1] ?? '';
    const content = textArray[2] ?? '';

    // prettier-ignore
    return html`<div class="text-align--left"><b>Aula:</b> "${order}" <b>Plano de Aula:</b> ${planName} <br><b>Conteúdo:</b> ${content}</div>`;
}

/**
 * Formata cada item da lista suspensa no select2 de `#coursePlan`, escapando os dados do banco.
 *
 * @param {{ text?: string }} data
 * @returns {string}
 */
export function formatResult(data) {
    const textArray = String(data.text ?? '').split('|');
    if (textArray.length === 1) {
        return html`<div class="course-classes-optgroup"><b>${textArray[0] ?? ''}</b></div>`;
    }

    const planName = textArray[0] ?? '';
    const order = textArray[1] ?? '';
    const content = textArray[2] ?? '';

    // prettier-ignore
    return html`<div class="course-classes-option"><div><b>Plano de Aula:</b> <span>${planName}</span></div><div><b>Aula ${order}</b> - ${content}</div></div>`;
}
