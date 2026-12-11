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
 * Item recebido por `formatSelection` / `formatResult` do select2 3.4.5.
 *
 * @typedef {object} Select2CourseClassState
 * @property {string} [text]
 * @property {Element | ArrayLike<Element>} [element]
 */

/**
 * Monta o texto da `<option>` para busca no select2.
 * Os campos estruturados também vão em `data-*` para evitar truncamento quando há `|` no texto (#1420).
 *
 * @param {CourseClassItem} courseClass
 * @returns {string}
 */
export function optionLabel(courseClass) {
    return `${courseClass.cpname}|${courseClass.order}|${courseClass.content}|${courseClass.edname ?? ''}`;
}

/**
 * Cria o elemento `<option>` via DOM (sem concatenação de HTML) preservando os atributos legados
 * e expondo `data-plan-name`, `data-order` e `data-content` para formatação segura no select2.
 *
 * @param {CourseClassItem} courseClass
 * @returns {HTMLOptionElement}
 */
export function buildCourseClassOption(courseClass) {
    const option = new Option(optionLabel(courseClass), String(courseClass.id));
    option.setAttribute('disciplineid', String(courseClass.edid ?? ''));
    option.setAttribute('disciplinename', String(courseClass.edname ?? ''));
    option.setAttribute('data-plan-name', String(courseClass.cpname ?? ''));
    option.setAttribute('data-order', String(courseClass.order ?? ''));
    option.setAttribute('data-content', String(courseClass.content ?? ''));
    return option;
}

/**
 * Extrai o elemento DOM subjacente de `state.element` (select2 3.4.5 passa um objeto jQuery `[el]`).
 *
 * @param {Select2CourseClassState} state
 * @returns {Element | null}
 */
function unwrapOptionElement(state) {
    const raw = state?.element;
    if (!raw) {
        return null;
    }
    if (typeof Element !== 'undefined' && raw instanceof Element) {
        return raw;
    }
    if (typeof raw === 'object' && '0' in raw && raw[0] instanceof Element) {
        return raw[0];
    }
    return null;
}

/**
 * Lê `planName`, `order` e `content` dos atributos `data-*` do `<option>` (imune a `|` no texto),
 * com fallback para `split('|')` quando o chamador fornece apenas `{ text }`.
 *
 * @param {Select2CourseClassState} state
 * @returns {{ isOptgroup: boolean, label: string, planName: string, order: string, content: string }}
 */
function extractCourseClassFields(state) {
    const el = unwrapOptionElement(state);
    if (el && el.tagName === 'OPTGROUP') {
        return {
            isOptgroup: true,
            label: el.getAttribute('label') ?? String(state.text ?? ''),
            planName: '',
            order: '',
            content: '',
        };
    }

    if (el && el.hasAttribute('data-content')) {
        return {
            isOptgroup: false,
            label: '',
            planName: el.getAttribute('data-plan-name') ?? '',
            order: el.getAttribute('data-order') ?? '',
            content: el.getAttribute('data-content') ?? '',
        };
    }

    const textArray = String(state.text ?? '').split('|');
    if (textArray.length === 1) {
        return {
            isOptgroup: true,
            label: textArray[0] ?? '',
            planName: '',
            order: '',
            content: '',
        };
    }

    return {
        isOptgroup: false,
        label: '',
        planName: textArray[0] ?? '',
        order: textArray[1] ?? '',
        content: textArray[2] ?? '',
    };
}

/**
 * Formata um item selecionado no select2, escapando todos os campos vindos do banco.
 *
 * @param {Select2CourseClassState} state
 * @returns {string}
 */
export function formatSelection(state) {
    const { planName, order, content } = extractCourseClassFields(state);

    // prettier-ignore
    return html`<div class="text-align--left"><b>Aula:</b> "${order}" <b>Plano de Aula:</b> ${planName} <br><b>Conteúdo:</b> ${content}</div>`;
}

/**
 * Formata cada item da lista suspensa no select2, escapando os dados do banco.
 *
 * @param {Select2CourseClassState} data
 * @returns {string}
 */
export function formatResult(data) {
    const fields = extractCourseClassFields(data);
    if (fields.isOptgroup) {
        return html`<div class="course-classes-optgroup"><b>${fields.label}</b></div>`;
    }

    // prettier-ignore
    return html`<div class="course-classes-option"><div><b>Plano de Aula:</b> <span>${fields.planName}</span></div><div><b>Aula ${fields.order}</b> - ${fields.content}</div></div>`;
}
