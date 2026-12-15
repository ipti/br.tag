import $ from 'jquery';
import { applyMask } from '../../components/mask.js';
import { html, raw } from '../../core/html.js';
import { get, post } from '../../core/http.js';
import { onPage } from '../../core/page.js';
import { ENROLLMENT_CHECKENROLLMENTDELETE, ENROLLMENT_DELETE, url } from '../../routes/student.js';
import { confirmDialog } from '../../ui/dialog.js';
import { clearFieldError, showFieldError } from '../../ui/form-errors.js';
import { toast } from '../../ui/toast.js';
import { isValidDate, isValidYear, stringToDate } from '../../validators/date.js';
import { bindStageModalitySelect } from './shared/stage-modality.js';
import { readTransportState, syncPublicTransportVisibility, validateTransportState } from './shared/transport-rules.js';

export const ENROLLMENT_DATE_ERROR_MESSAGE =
    'Informe uma data válida no formato Dia/Mês/Ano. Não pode ser superior a data atual.';

const DATE_FIELD_SELECTORS =
    '[name="StudentEnrollment[enrollment_date]"], #StudentEnrollment_enrollment_date, #StudentEnrollment_school_readmission_date, #StudentEnrollment_class_transfer_date';

/**
 * @typedef {object} EnrollmentFormOptions
 * @property {() => void} [onReload] Hook opcional para testes (padrão: `() => window.location.reload()`).
 * @property {() => void} [onScrollTop] Hook opcional para testes.
 */

/**
 * Valida uma data de matrícula (`enrollment_date`, `school_readmission_date` ou `class_transfer_date`) no `focusout`.
 *
 * @param {HTMLInputElement} field
 * @returns {boolean}
 */
export function validateEnrollmentDateField(field) {
    const value = field.value;
    if (value === '') {
        clearFieldError(field);
        return true;
    }

    const parts = stringToDate(value);
    const valid = isValidDate(value) && parts !== undefined && isValidYear(parts.year);

    if (!valid) {
        showFieldError(field, ENROLLMENT_DATE_ERROR_MESSAGE);
        return false;
    }

    clearFieldError(field);
    return true;
}

/**
 * Exibe ou oculta `#transferDiv` e `#readmissionDiv` conforme `#StudentEnrollment_status` (`'13'` = reintegração).
 *
 * @param {HTMLElement} root
 * @returns {void}
 */
export function manageTransferredStudentFields(root) {
    const $root = $(root);
    const currentStatus = String($root.find('#StudentEnrollment_status').val() ?? '');
    const isReintegration = currentStatus === '13';

    $root.find('#transferDiv').toggleClass('hide', !isReintegration);
    $root.find('#readmissionDiv').toggleClass('hide', !isReintegration);
}

/**
 * Habilita ou desabilita todos os `:input` dentro de `container`.
 *
 * @param {HTMLElement} container
 * @param {boolean} disabled
 * @returns {void}
 */
function setInputsDisabled(container, disabled) {
    $(container)
        .find(':input')
        .each((_, el) => {
            $(el).prop('disabled', disabled);
        });
}

/**
 * Coleta as mensagens de validação do envio do formulário de matrícula (`.save-enrollment`).
 *
 * @param {HTMLElement} root
 * @returns {string[]}
 */
export function collectEnrollmentSubmitErrors(root) {
    const $root = $(root);
    /** @type {string[]} */
    const errors = [];

    const enrollmentDateVal = String(
        $root.find('[name="StudentEnrollment[enrollment_date]"], #StudentEnrollment_enrollment_date').first().val() ??
            '',
    );
    if (enrollmentDateVal === '') {
        errors.push('Preencha o campo "Data de Ingresso na Escola" ');
    }

    const isMulti = $root.find('#StudentEnrollment_classroom_fk').find(':selected').data('ismulti');
    const stageVal = String($root.find('#StudentEnrollment_edcenso_stage_vs_modality_fk').val() ?? '');
    if (String(isMulti) === '1' && stageVal === '') {
        errors.push('Quando a turma é multiseriada o campo <b>Etapa de Ensino</b> é obrigatório.');
    }

    errors.push(...validateTransportState(readTransportState(root)));

    return errors;
}

/**
 * Reabilita os campos do formulário `#student` (caso estejam bloqueados) e submete o `<form>` mais próximo.
 *
 * @param {HTMLElement} triggerEl
 * @returns {void}
 */
function submitClosestForm(triggerEl) {
    $('#student input').removeAttr('disabled');
    $('#student select').removeAttr('disabled').trigger('change.select2');
    $(triggerEl).closest('form').trigger('submit');
}

/**
 * Inicializa o formulário de matrícula (usado tanto em `enrollment/_form.php` quanto na aba
 * `#student-enrollment` de `student/_form.php`).
 *
 * @param {HTMLElement} root elemento `[data-page="student/enrollment-form"]`
 * @param {EnrollmentFormOptions} [options]
 * @returns {void}
 */
export function initStudentEnrollmentForm(root, options = {}) {
    const $root = $(root);
    const onReload = options.onReload ?? (() => window.location.reload());
    const onScrollTop =
        options.onScrollTop ??
        (() => {
            $('html, body').animate({ scrollTop: 0 }, 'fast');
        });

    // Máscaras de data (aplica de forma idempotente em todos os campos de data presentes em `root`).
    root.querySelectorAll(DATE_FIELD_SELECTORS).forEach((el) => {
        if (el instanceof HTMLInputElement) {
            applyMask(el, 'date');
        }
    });

    $root.on('focusout', DATE_FIELD_SELECTORS, (event) => {
        if (event.currentTarget instanceof HTMLInputElement) {
            validateEnrollmentDateField(event.currentTarget);
        }
    });

    // Transporte escolar público.
    $root.on('change', '#StudentEnrollment_public_transport', () => {
        syncPublicTransportVisibility(root);
    });
    syncPublicTransportVisibility(root);

    // Campos de transferência/rematrícula quando status = 13.
    $root.on('change', '#StudentEnrollment_status', () => {
        manageTransferredStudentFields(root);
    });
    manageTransferredStudentFields(root);

    // Etapa -> Modalidade (substitui o `'ajax'` inline de CHtml::dropDownList).
    bindStageModalitySelect(root);

    // Na aba `#student-enrollment` do formulário de aluno, desabilita os demais campos até escolher turma.
    if (root.id === 'student-enrollment') {
        setInputsDisabled(root, true);
        $root.find('#StudentEnrollment_classroom_fk').prop('disabled', false);
        $root.on('change', 'select#StudentEnrollment_classroom_fk', (event) => {
            const select2Val = /** @type {{ val?: unknown }} */ (/** @type {unknown} */ (event)).val;
            const currentVal = String(select2Val ?? $(event.currentTarget).val() ?? '');
            if (currentVal === '') {
                setInputsDisabled(root, true);
                $root.find('#StudentEnrollment_classroom_fk').prop('disabled', false);
            } else {
                setInputsDisabled(root, false);
            }
        });
    }

    // Exclusão de matrícula (presente na aba `#student-enrollment` de `student/_form.php`).
    $root.on('click', '#delete-enrollment', async (event) => {
        event.preventDefault();
        const enrollmentId = $(event.currentTarget).attr('enrollment') ?? '';
        if (enrollmentId === '') {
            return;
        }

        try {
            const rawData = await get(url(ENROLLMENT_CHECKENROLLMENTDELETE, { enrollmentId }));
            const payload = /** @type {{ block?: boolean, message?: string }} */ (
                typeof rawData === 'string' ? JSON.parse(rawData) : rawData
            );
            const message = String(payload?.message ?? '');

            if (payload?.block) {
                toast.error(message);
                return;
            }

            const confirmed = await confirmDialog({
                title: 'Excluir matrícula',
                message,
                confirmText: 'Excluir',
                cancelText: 'Cancelar',
                variant: 'danger',
            });
            if (!confirmed) {
                return;
            }

            await post(url(ENROLLMENT_DELETE, { id: enrollmentId }));
            toast.success('Matrícula excluída com sucesso!');
            onReload();
        } catch {
            // `core/http` já exibe o toast de erro.
        }
    });

    // Validação e envio do formulário de matrícula (`enrollment/_form.php`).
    $root.on('click', '.save-enrollment', (event) => {
        const trigger = /** @type {HTMLElement} */ (event.currentTarget);
        const $form = $(trigger).closest('form');
        const $errorBox = $form.find('.enrollment-error');
        const errors = collectEnrollmentSubmitErrors(root);

        if (errors.length > 0) {
            onScrollTop();
            $errorBox
                .addClass('alert-error')
                .removeClass('alert-warning')
                .html(html`${raw(`${errors.join('<br>')}<br>`)}`)
                .show();
            return;
        }

        const classroomVal = String($root.find('#StudentEnrollment_classroom_fk').val() ?? '');
        const classroomSchoolLabel = $root
            .find('#StudentEnrollment_classroom_fk option:selected')
            .closest('optgroup')
            .attr('label');
        const selectedSchoolLabel = $('#SchoolIdentification_inep_id option:selected').text();

        if (classroomVal !== '' && classroomSchoolLabel !== undefined && classroomSchoolLabel !== selectedSchoolLabel) {
            $errorBox
                .addClass('alert-warning')
                .removeClass('alert-error')
                .html(
                    html`Você está atualizando a matrícula de um aluno que está em uma turma diferente da escola
                        selecionada, <b>${selectedSchoolLabel}</b>. É isso mesmo que você deseja?
                        <span class="yes-update">SIM</span> ou <span class="no-update">NÃO</span>.`,
                )
                .show();
            return;
        }

        $errorBox.hide();
        submitClosestForm(trigger);
    });

    $root.on('click', '.yes-update', (event) => {
        submitClosestForm(/** @type {HTMLElement} */ (event.currentTarget));
    });

    $root.on('click', '.no-update', (event) => {
        $(event.currentTarget).closest('form').find('.enrollment-error').hide();
    });
}

onPage('student/enrollment-form', initStudentEnrollmentForm);
