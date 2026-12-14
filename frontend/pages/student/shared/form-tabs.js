import $ from 'jquery';
import { initFormTabs } from './tabs.js';

export const STUDENT_FORM_TABS = Object.freeze([
    'tab-student-identify',
    'tab-student-affiliation',
    'tab-student-documents',
    'tab-student-address',
    'tab-student-enrollment',
    'tab-student-health',
]);

/**
 * @typedef {object} StudentFormTabsOptions
 * @property {boolean} [isUpdate]
 * @property {() => void} [onScrollTop]
 */

/**
 * Inicializa as 6 abas do formulário de aluno reaproveitando `shared/tabs.js`,
 * configura a visibilidade inicial de `.last` (flex em `update`, none em `create`)
 * e exibe `.tab-student` e `.tab-content`.
 *
 * Nota: preserva o comportamento legado em que o ramo `?simple=1` (5 abas / `changeTabNumber`)
 * nunca executa (pergunta 12 do épico).
 *
 * @param {HTMLElement} root elemento `[data-page="student/student-form"]`
 * @param {StudentFormTabsOptions} [options]
 * @returns {import('./tabs.js').FormTabsController}
 */
export function initStudentFormTabs(root, options = {}) {
    const $root = $(root);
    const isUpdate = options.isUpdate ?? globalThis.location.search.includes('update');

    $root.find('.last').css('display', isUpdate ? 'flex' : 'none');
    $root.find('.tab-student').show();
    $root.find('.tab-content').show();

    return initFormTabs(root, {
        tabs: STUDENT_FORM_TABS,
        isUpdate,
        onScrollTop: options.onScrollTop,
    });
}
