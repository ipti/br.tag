import $ from 'jquery';
import { applyMask } from '../../../components/mask.js';
import { existsStudentWithCPF, validateCivilRegisterEnrollmentNumber } from '../../../legacy-bridge/student-checks.js';
import { STUDENT_GETCITIES, STUDENT_GETNOTARYOFFICE, url } from '../../../routes/student.js';
import { clearFieldError, showFieldError } from '../../../ui/form-errors.js';
import { isValidDate, stringToDate, validateCpf, validateRG } from '../../../validators/index.js';
import { validateCivilRegisterNumber } from './civil-register.js';
import { fieldSelector, FORM_DOCUMENTS, FORM_IDENTIFICATION } from './form-ids.js';
import { createSelectOptionsLoader } from './select-options.js';

export const DOCUMENTS_MESSAGES = Object.freeze({
    cpfInvalid: 'Informe um CPF válido. Deve possuir apenas números.',
    cpfDuplicate: 'Cpf do estudante já cadastrado no sistema.',
    rgInvalid: 'Informe um RG válido.',
    docDateInvalid:
        'Informe uma data válida no formato Dia/Mês/Ano. Não pode ser superior a data de nascimento do aluno.',
});

/**
 * Sincroniza a exibição entre o campo CPF (`#cpfStudents`) e a justificativa (`#cpfReasonStudents`).
 *
 * @param {HTMLElement} root
 * @returns {void}
 */
function syncCpfReasonVisibility(root) {
    const $root = $(root);
    if ($root.find('#show-cpf-reason').is(':checked')) {
        $root.find('#cpfReasonStudents').hide();
        $root.find('#cpfStudents').show();
    } else {
        $root.find('#cpfReasonStudents').show();
        $root.find('#cpfStudents').hide();
    }
}

/**
 * Inicializa os handlers de documentos do aluno (CPF, RG, certidão antiga/nova, datas de documento,
 * responsável e combos de cidade/cartório via `getcities?rt=1` e `getnotaryoffice`).
 *
 * @param {HTMLElement} root elemento `[data-page="student/student-form"]`
 * @returns {void}
 */
export function initFormDocuments(root) {
    const $root = $(root);

    const cpfSel = fieldSelector(FORM_DOCUMENTS, 'cpf');
    const rgSel = fieldSelector(FORM_DOCUMENTS, 'rg_number');
    const civilRegisterSel = fieldSelector(FORM_DOCUMENTS, 'civil_register_enrollment_number');
    const civilCertSel = fieldSelector(FORM_DOCUMENTS, 'civil_certification');
    const rgDateSel = fieldSelector(FORM_DOCUMENTS, 'rg_number_expediction_date');
    const certDateSel = fieldSelector(FORM_DOCUMENTS, 'civil_certification_date');
    const responsableSel = fieldSelector(FORM_IDENTIFICATION, 'responsable');
    const notaryUfSel = fieldSelector(FORM_DOCUMENTS, 'notary_office_uf_fk');
    const notaryCitySel = fieldSelector(FORM_DOCUMENTS, 'notary_office_city_fk');
    const notaryOfficeSel = fieldSelector(FORM_DOCUMENTS, 'edcenso_notary_office_fk');

    // Máscaras idempotentes.
    const cpfInput = root.querySelector(cpfSel);
    if (cpfInput instanceof HTMLInputElement) {
        applyMask(cpfInput, 'cpf');
    }
    const civilRegisterInput = root.querySelector(civilRegisterSel);
    if (civilRegisterInput instanceof HTMLInputElement) {
        applyMask(civilRegisterInput, 'civilRegister');
    }
    root.querySelectorAll(`${rgDateSel}, ${certDateSel}`).forEach((el) => {
        if (el instanceof HTMLInputElement) {
            applyMask(el, 'dateOptional');
        }
    });

    // Toggle "Aluno possui CPF?" (`#show-cpf-reason`) e carga inicial.
    $root.on('change', '#show-cpf-reason', () => {
        syncCpfReasonVisibility(root);
    });
    syncCpfReasonVisibility(root);
    if (String($root.find(cpfSel).val() ?? '') !== '') {
        $root.find('#show-student-cpf-box').hide();
    }

    // CPF do estudante: formato + duplicidade no servidor (`#errorCPFIcon` é verificado por `.save-student`).
    $root.on('focusout', cpfSel, (event) => {
        const field = event.currentTarget;
        if (!(field instanceof HTMLInputElement)) {
            return;
        }
        const $tooltipBox = $root.find('#cpfMessage');
        const $errorIcon = $root.find('#errorCPFIcon');
        clearFieldError(field);
        $errorIcon.css('display', 'none');
        $tooltipBox.attr('data-original-title', '');

        const digits = field.value.replace(/\D/g, '');
        const state = validateCpf(digits);
        if (!state.valid) {
            showFieldError(field, DOCUMENTS_MESSAGES.cpfInvalid);
        } else {
            clearFieldError(field);
        }

        const studentId = new URLSearchParams(globalThis.location?.search ?? '').get('id') ?? '';
        existsStudentWithCPF(digits, studentId, (ret) => {
            if (!ret[0] && field.value !== '') {
                $errorIcon.css('display', 'inline-block');
                showFieldError(field, DOCUMENTS_MESSAGES.cpfDuplicate);
            } else {
                clearFieldError(field);
                $errorIcon.css('display', 'none');
                $tooltipBox.attr('data-original-title', '');
            }
        });
    });

    // RG.
    $root.on('focusout', rgSel, (event) => {
        const field = event.currentTarget;
        if (!(field instanceof HTMLInputElement)) {
            return;
        }
        field.value = field.value.toUpperCase();
        if (!validateRG(field.value)) {
            showFieldError(field, DOCUMENTS_MESSAGES.rgInvalid);
        } else {
            clearFieldError(field);
        }
    });

    // Matrícula da certidão nova (32 dígitos + duplicidade no servidor; `#registerIcon` é verificado por `.save-student`).
    $root.on('focusout', civilRegisterSel, (event) => {
        const field = event.currentTarget;
        if (!(field instanceof HTMLInputElement)) {
            return;
        }
        field.value = field.value.toUpperCase();
        const $tooltipBox = $root.find('#registerMessage');
        const $errorIcon = $root.find('#registerIcon');

        const birthday = String($root.find('#initial_date_picker').val() ?? '');
        const localCheck = validateCivilRegisterNumber(field.value, { birthday });
        if (!localCheck.valid) {
            $errorIcon.css('display', 'inline-block');
            $tooltipBox.attr('data-original-title', localCheck.message ?? '');
        } else {
            clearFieldError(field);
            $errorIcon.css('display', 'none');
            $tooltipBox.attr('data-original-title', '');
        }

        validateCivilRegisterEnrollmentNumber(field.value, (ret) => {
            if (!ret[0] && field.value !== '') {
                $errorIcon.css('display', 'inline-block');
                $tooltipBox.attr('data-original-title', String(ret[1] ?? ''));
            } else if (localCheck.valid) {
                clearFieldError(field);
                $errorIcon.css('display', 'none');
                $tooltipBox.attr('data-original-title', '');
            }
        });
    });

    // Tipo de certidão civil (antiga = 1, nova = 2, vazio = oculta ambos).
    $root.on('change', civilCertSel, (event) => {
        const val = String($(event.currentTarget).val() ?? '');
        const $oldDocs = $root.find('.js-hidden-oldDocuments-fields');
        const $newDoc = $root.find('.js-hidden-newDocument-field');

        if (val === '') {
            $oldDocs.attr('disabled', 'disabled').hide();
            $newDoc.attr('disabled', 'disabled').hide();
        } else {
            $oldDocs.removeAttr('disabled').show();
            $newDoc.removeAttr('disabled').show();
            if (val === '2') {
                $oldDocs.val('').attr('disabled', 'disabled').hide();
            } else {
                $newDoc.attr('disabled', 'disabled').hide();
            }
        }
    });

    // Datas de expedição do RG e da certidão civil (não podem ser anteriores ao nascimento).
    $root.on('focusout', `${rgDateSel}, ${certDateSel}`, (event) => {
        const field = event.currentTarget;
        if (!(field instanceof HTMLInputElement)) {
            return;
        }
        const documentDate = stringToDate(field.value);
        const birthdayStr = String($root.find('[name="StudentIdentification[birthday]"]').val() ?? '');
        const birthday = stringToDate(birthdayStr);
        const isBeforeBirthday =
            birthday?.asianStr != null && documentDate?.asianStr != null && birthday.asianStr > documentDate.asianStr;

        if (!isValidDate(field.value) || isBeforeBirthday) {
            showFieldError(field, DOCUMENTS_MESSAGES.docDateInvalid);
        } else {
            clearFieldError(field);
        }
    });

    // Responsável (valor '2' exibe `#responsable_name`).
    $root.on('change', responsableSel, (event) => {
        if (String($(event.currentTarget).val() ?? '') === '2') {
            $root.find('#responsable_name').show();
        } else {
            $root.find('#responsable_name').hide();
        }
    });

    // UF do cartório -> Cidades do cartório (`getcities?rt=1`).
    const notaryCitySelect = root.querySelector(notaryCitySel);
    const loadNotaryCities =
        notaryCitySelect instanceof HTMLSelectElement ? createSelectOptionsLoader(notaryCitySelect) : null;

    $root.on('change', `select${notaryUfSel}`, async (event) => {
        if (!loadNotaryCities) {
            return;
        }
        const ufValue = String($(event.currentTarget).val() ?? '');
        await loadNotaryCities(url(STUDENT_GETCITIES, { rt: 1 }), {
            StudentDocumentsAndAddress: { notary_office_uf_fk: ufValue },
        });
    });

    // Cidade do cartório -> Cartórios (`getnotaryoffice`).
    const notaryOfficeSelect = root.querySelector(notaryOfficeSel);
    const loadNotaryOffices =
        notaryOfficeSelect instanceof HTMLSelectElement ? createSelectOptionsLoader(notaryOfficeSelect) : null;

    $root.on('change', `select${notaryCitySel}`, async (event) => {
        if (!loadNotaryOffices) {
            return;
        }
        const cityValue = String($(event.currentTarget).val() ?? '');
        await loadNotaryOffices(url(STUDENT_GETNOTARYOFFICE), {
            StudentDocumentsAndAddress: { notary_office_city_fk: cityValue },
        });
    });
}
