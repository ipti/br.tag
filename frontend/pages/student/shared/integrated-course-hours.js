import $ from 'jquery';
import { fieldSelector, FORM_ENROLLMENT } from './form-ids.js';

export const CENSO_2026_TECHNICAL_PROFESSIONAL_STAGE_IDS = Object.freeze(['39', '40', '67', '68', '73', '75']);
export const CENSO_2026_PROFESSIONAL_COURSE_TYPES = Object.freeze(['1', '2']);

/**
 * @typedef {object} CourseHoursContext
 * @property {string} classroomCourse
 * @property {string} classroomStage
 * @property {string} classroomAssociatedStage
 * @property {string} enrollmentStage
 * @property {string} enrollmentAssociatedStage
 */

/**
 * Determina se a carga horária integralizada (Censo 2026) é obrigatória a partir dos atributos da turma e etapa.
 *
 * @param {CourseHoursContext} ctx
 * @returns {boolean}
 */
export function isIntegratedCourseHoursRequiredFromValues(ctx) {
    if (CENSO_2026_PROFESSIONAL_COURSE_TYPES.includes(String(ctx.classroomCourse))) {
        return true;
    }

    const stageIds = [
        ctx.classroomStage,
        ctx.classroomAssociatedStage,
        ctx.enrollmentStage,
        ctx.enrollmentAssociatedStage,
    ].map(String);

    return stageIds.some((stageId) => CENSO_2026_TECHNICAL_PROFESSIONAL_STAGE_IDS.includes(stageId));
}

/**
 * Valida a carga horária integralizada: inteiro entre 1 e 9999.
 *
 * @param {unknown} rawValue
 * @returns {boolean}
 */
export function isValidIntegratedCourseHours(rawValue) {
    if (rawValue === '' || rawValue === null || rawValue === undefined) {
        return false;
    }
    const parsed = Number(rawValue);
    return Number.isInteger(parsed) && parsed >= 1 && parsed <= 9999;
}

/**
 * Lê um atributo da `<option>` selecionada de um `<select>` dentro de `root`.
 *
 * @param {HTMLElement} root
 * @param {string} selector
 * @param {string} attributeName
 * @returns {string}
 */
function selectedOptionAttribute(root, selector, attributeName) {
    return $(root).find(selector).find(':selected').attr(attributeName) ?? '';
}

/**
 * Verifica no DOM se a carga horária integralizada é obrigatória para a matrícula atual.
 *
 * @param {HTMLElement} root
 * @returns {boolean}
 */
export function isIntegratedCourseHoursRequired(root) {
    const classroomSel = fieldSelector(FORM_ENROLLMENT, 'classroom_fk');
    const stageSel = fieldSelector(FORM_ENROLLMENT, 'edcenso_stage_vs_modality_fk');

    return isIntegratedCourseHoursRequiredFromValues({
        classroomCourse: selectedOptionAttribute(root, classroomSel, 'data-course'),
        classroomStage: selectedOptionAttribute(root, classroomSel, 'data-stage'),
        classroomAssociatedStage: selectedOptionAttribute(root, classroomSel, 'data-associated-stage'),
        enrollmentStage: String($(root).find(stageSel).val() ?? ''),
        enrollmentAssociatedStage: selectedOptionAttribute(root, stageSel, 'data-associated-stage'),
    });
}

/**
 * Exibe ou oculta `.js-integrated-course-hours-container` conforme a obrigatoriedade e visibilidade
 * de `.new-enrollment-form`.
 *
 * @param {HTMLElement} root
 * @returns {void}
 */
export function toggleIntegratedCourseHours(root) {
    const $root = $(root);
    const required = isIntegratedCourseHoursRequired(root);
    const isNewEnrollmentVisible = $root.find('.new-enrollment-form').css('display') !== 'none';

    if (required && isNewEnrollmentVisible) {
        $root.find('.js-integrated-course-hours-container').show();
    } else {
        $root.find(fieldSelector(FORM_ENROLLMENT, 'integrated_course_hours')).val('');
        $root.find('.js-integrated-course-hours-container').hide();
    }
}

/**
 * Formata uma data no padrão `DD/MM/YYYY`.
 *
 * @param {Date} date
 * @returns {string}
 */
function formatTodayBr(date) {
    const d = String(date.getDate()).padStart(2, '0');
    const m = String(date.getMonth() + 1).padStart(2, '0');
    return `${d}/${m}/${date.getFullYear()}`;
}

/**
 * Inicializa o botão `#new-enrollment-button` ("Adicionar Matrícula") e o controle de exibição da
 * carga horária integralizada (Censo 2026).
 *
 * @param {HTMLElement} root elemento `[data-page="student/student-form"]`
 * @param {{ nowProvider?: () => Date }} [options]
 * @returns {void}
 */
export function initIntegratedCourseHours(root, options = {}) {
    const $root = $(root);
    const nowProvider = options.nowProvider ?? (() => new Date());
    const classroomSel = fieldSelector(FORM_ENROLLMENT, 'classroom_fk');
    const stageSel = fieldSelector(FORM_ENROLLMENT, 'edcenso_stage_vs_modality_fk');
    const enrollmentDateSel = fieldSelector(FORM_ENROLLMENT, 'enrollment_date');

    $root.on('click', '#new-enrollment-button', (event) => {
        event.preventDefault();
        const $formRows = $root.find('.new-enrollment-form');
        const $button = $root.find('#new-enrollment-button');

        if ($formRows.css('display') === 'none') {
            $formRows.show();
            $button.text('Fechar formulário');
            toggleIntegratedCourseHours(root);

            const $dateField = $root.find(enrollmentDateSel);
            if (String($dateField.val() ?? '') === '') {
                $dateField.val(formatTodayBr(nowProvider()));
            }
        } else {
            $formRows.hide();
            $button.text('Adicionar Matrícula');
            toggleIntegratedCourseHours(root);
        }
    });

    $root.on('change', `${classroomSel}, ${stageSel}`, () => {
        toggleIntegratedCourseHours(root);
    });

    toggleIntegratedCourseHours(root);
}
