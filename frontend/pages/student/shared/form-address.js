import $ from 'jquery';
import { applyMask } from '../../../components/mask.js';
import { STUDENT_GETCITIES, url } from '../../../routes/student.js';
import { clearFieldError, showFieldError } from '../../../ui/form-errors.js';
import {
    validateCep,
    validateStudentAddress,
    validateStudentAddressComplement,
    validateStudentAddressNeighborhood,
    validateStudentAddressNumber,
} from '../../../validators/index.js';
import { fieldSelector, FORM_DOCUMENTS } from './form-ids.js';
import { createSelectOptionsLoader } from './select-options.js';

export const ADDRESS_MESSAGES = Object.freeze({
    text: 'O campo aceita somente caracteres de A a Z, 0 a 9, ª, º, espaço e -. Tamanho mínimo: 1.',
    cep: 'Informe um CEP cadastrado nos correios. Apenas números são aceitos. Deve possuir no máximo 8 caracteres.',
});

/**
 * Inicializa as validações de endereço, CEP e o carregamento de cidades (`getcities?rt=2`).
 *
 * @param {HTMLElement} root elemento `[data-page="student/student-form"]`
 * @returns {void}
 */
export function initFormAddress(root) {
    const $root = $(root);

    const addressFields = [
        { selector: fieldSelector(FORM_DOCUMENTS, 'address'), validate: validateStudentAddress },
        { selector: fieldSelector(FORM_DOCUMENTS, 'number'), validate: validateStudentAddressNumber },
        { selector: fieldSelector(FORM_DOCUMENTS, 'complement'), validate: validateStudentAddressComplement },
        { selector: fieldSelector(FORM_DOCUMENTS, 'neighborhood'), validate: validateStudentAddressNeighborhood },
    ];

    for (const { selector, validate } of addressFields) {
        $root.on('focusout', selector, (event) => {
            const field = event.currentTarget;
            if (!(field instanceof HTMLInputElement)) {
                return;
            }
            field.value = field.value.toUpperCase();
            if (!validate(field.value)) {
                showFieldError(field, ADDRESS_MESSAGES.text);
            } else {
                clearFieldError(field);
            }
        });
    }

    const cepSel = fieldSelector(FORM_DOCUMENTS, 'cep');
    const cepInput = root.querySelector(cepSel);
    if (cepInput instanceof HTMLInputElement) {
        applyMask(cepInput, 'cep');
    }

    $root.on('focusout', cepSel, (event) => {
        const field = event.currentTarget;
        if (!(field instanceof HTMLInputElement)) {
            return;
        }
        if (!validateCep(field.value.replace(/\D/g, ''))) {
            showFieldError(field, ADDRESS_MESSAGES.cep);
        } else {
            clearFieldError(field);
        }
    });

    const ufSel = fieldSelector(FORM_DOCUMENTS, 'edcenso_uf_fk');
    const citySelect = root.querySelector(fieldSelector(FORM_DOCUMENTS, 'edcenso_city_fk'));
    const loadCities = citySelect instanceof HTMLSelectElement ? createSelectOptionsLoader(citySelect) : null;

    $root.on('change', `select${ufSel}`, async (event) => {
        if (!loadCities) {
            return;
        }
        const ufValue = String($(event.currentTarget).val() ?? '');
        await loadCities(url(STUDENT_GETCITIES, { rt: 2 }), {
            StudentDocumentsAndAddress: { edcenso_uf_fk: ufValue },
        });
    });
}
