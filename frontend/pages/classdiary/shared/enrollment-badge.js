import { html } from '../../../core/html.js';

/**
 * Completa à esquerda com zeros até `width` caracteres (substitui o global `window.pad` na página).
 *
 * @param {string | number} value
 * @param {number} [width]
 * @returns {string}
 */
export function padZero(value, width = 2) {
    return String(value).padStart(width, '0');
}

/**
 * Monta o rótulo escapado do status da matrícula do aluno na grade de frequência.
 * Oculta o badge quando `status == 1` (matriculado), preservando a regra do legado.
 *
 * @param {string | number | null | undefined} status
 * @param {string | null | undefined} label
 * @returns {string}
 */
export function buildEnrollmentStatusLabel(status, label) {
    const isEnrolled = status === 1 || status === '1';
    const hideClass = isEnrolled ? ' hide' : '';

    return html`<label class="t-badge-info t-margin-none--left${hideClass}">${label ?? ''}</label>`;
}
