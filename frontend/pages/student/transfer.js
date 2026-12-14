import $ from 'jquery';
import { initMask } from '../../components/mask.js';
import { post } from '../../core/http.js';
import { onPage } from '../../core/page.js';
import { STUDENT_GETTRANSFERCLASSROOMS, url } from '../../routes/student.js';
import { clearFieldError, showFieldError } from '../../ui/form-errors.js';
import { isValidDate, isValidYear, stringToDate } from '../../validators/date.js';

export const DATE_ERROR_MESSAGE = 'Informe uma data válida no formato Dia/Mês/Ano.';

/**
 * Interpreta as `<option>` devolvidas por `StudentController::actionGetTransferClassrooms`
 * usando `DOMParser` e `new Option`, mantendo o texto como texto puro (sem decodificação HTML nem `.html()`).
 *
 * @param {unknown} rawHtml resposta bruta do servidor
 * @returns {HTMLOptionElement[]}
 */
export function parseClassroomOptions(rawHtml) {
    if (typeof rawHtml !== 'string' || rawHtml.trim() === '') {
        return [];
    }

    const parsedDoc = new DOMParser().parseFromString(`<select>${rawHtml}</select>`, 'text/html');
    const select = parsedDoc.querySelector('select');
    if (!select) {
        return [];
    }

    return Array.from(select.options, (option) => new Option(option.textContent ?? '', option.value));
}

/**
 * Valida o campo de data de transferência no `focusout` com a mesma regra da ponte legada
 * (data válida no calendário e ano entre 1900 e o ano corrente).
 *
 * @param {HTMLInputElement} field campo `#StudentEnrollment_transfer_date`
 * @returns {boolean} `true` quando vazio ou válido; `false` quando inválido
 */
export function validateTransferDateField(field) {
    const value = field.value;
    if (value === '') {
        clearFieldError(field);
        return true;
    }

    const parts = stringToDate(value);
    const valid = isValidDate(value) && parts !== undefined && isValidYear(parts.year);

    if (!valid) {
        showFieldError(field, DATE_ERROR_MESSAGE);
        return false;
    }

    clearFieldError(field);
    return true;
}

/**
 * Inicializa a página de transferência de aluno:
 * - aplica a máscara declarativa (`[data-tag-mask]`) e valida a data de transferência no `focusout`;
 * - ao mudar a escola de destino, busca as turmas disponíveis via `core/http` e preenche o select como texto puro.
 *
 * @param {HTMLElement} root elemento `[data-page="student/transfer"]`
 * @returns {void}
 */
export function initStudentTransfer(root) {
    const $root = $(root);
    let requestSeq = 0;

    root.querySelectorAll('[data-tag-mask]').forEach(initMask);

    $root.on('focusout', '#StudentEnrollment_transfer_date', (event) => {
        if (event.currentTarget instanceof HTMLInputElement) {
            validateTransferDateField(event.currentTarget);
        }
    });

    $root.on('change', '.js-select-school-classroom', async () => {
        const schoolInput = root.querySelector('#StudentEnrollment_school_inep_id_fk');
        const classroomSelect = root.querySelector('#StudentEnrollment_classroom_fk');
        if (!(schoolInput instanceof HTMLSelectElement) || !(classroomSelect instanceof HTMLSelectElement)) {
            return;
        }

        const schoolId = schoolInput.value;
        const currentSeq = ++requestSeq;

        try {
            const response = await post(url(STUDENT_GETTRANSFERCLASSROOMS), { inep_id: schoolId });
            if (currentSeq !== requestSeq) {
                return;
            }

            const options = parseClassroomOptions(response);
            classroomSelect.replaceChildren(...options);
            $(classroomSelect).prop('disabled', false).trigger('change');
        } catch {
            // `core/http` já exibe o toast de erro; mantém o estado atual do select.
        }
    });
}

onPage('student/transfer', (root) => {
    initStudentTransfer(root);
});
