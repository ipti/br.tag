import $ from 'jquery';
import { applyMask } from '../../../components/mask.js';
import { html, raw } from '../../../core/html.js';
import { validateCivilCertificationTermNumber, validateNamePerson } from '../../../legacy-bridge/student-checks.js';
import { clearFieldError, clearFieldWarning, showFieldError } from '../../../ui/form-errors.js';
import {
    isValidDate,
    isValidYear,
    stringToDate,
    validateCns,
    validateCpf,
    validateNis,
} from '../../../validators/index.js';
import { fieldSelector, FORM_DOCUMENTS, FORM_IDENTIFICATION } from './form-ids.js';

export const IDENTIFICATION_MESSAGES = Object.freeze({
    nis: 'Apenas números são aceitos. Deve possuir 11 números',
    phone: 'Apenas números são aceitos. Deve possuir de 10 a 11 números.',
    cpf: 'Informe um CPF válido. Deve possuir apenas números.',
    cns: 'Apenas números são aceitos. Deve possuir 15 números',
    date: 'Informe uma data válida no formato Dia/Mês/Ano.',
    equalFiliation: 'O campo não deve ser igual à outra filiação.',
    similarShow: 'Cadastro(s) similar(es) encontrado(s), verifique com atenção os dados. Clique para exibir registros',
    similarHide: 'Cadastro(s) similar(es) encontrado(s), verifique com atenção os dados. Clique para ocultar registros',
});

/**
 * Alterna a exibição da lista `#registrosSimilares` e o tooltip de `#similarMessage`
 * (substitui a função global `displayRecords()` e o `onclick` inline em `#warningNameIcon`).
 *
 * @param {HTMLElement} root
 * @returns {void}
 */
export function toggleSimilarRecords(root) {
    const $root = $(root);
    const $records = $root.find('#registrosSimilares');
    const $tooltipBox = $root.find('#similarMessage');

    if ($records.css('display') === 'none') {
        $records.css('display', 'block');
        $tooltipBox.attr('data-original-title', IDENTIFICATION_MESSAGES.similarHide);
    } else {
        $records.css('display', 'none');
        $tooltipBox.attr('data-original-title', IDENTIFICATION_MESSAGES.similarShow);
    }
}

/**
 * Valida uma data da aba de identificação/filiação no `focusout`.
 *
 * @param {HTMLInputElement} field
 * @returns {boolean}
 */
export function validateIdentificationDateField(field) {
    const value = field.value;
    if (value === '') {
        clearFieldError(field);
        return true;
    }

    const parts = stringToDate(value);
    const valid = isValidDate(value) && parts !== undefined && isValidYear(parts.year);

    if (!valid) {
        showFieldError(field, IDENTIFICATION_MESSAGES.date);
        return false;
    }

    clearFieldError(field);
    return true;
}

/**
 * Sincroniza visibilidade dos campos de filiação (`.js-disabled-finputs` e `.js-visibility-fname`).
 * Nota: mantém o comportamento atual do legado em que `simple` não é aplicado (pergunta 12 do épico).
 *
 * @param {HTMLElement} root
 * @returns {void}
 */
export function syncFiliationFields(root) {
    const $root = $(root);
    const filiationValue = String($root.find(fieldSelector(FORM_IDENTIFICATION, 'filiation')).val() ?? '');

    $root.find('.js-disabled-finputs').hide();
    if (filiationValue === '1') {
        $root.find('.js-disabled-finputs').show();
        $root.find(fieldSelector(FORM_IDENTIFICATION, 'filiation_1')).closest('.js-visibility-fname').show();
        $root.find(fieldSelector(FORM_IDENTIFICATION, 'filiation_2')).closest('.js-visibility-fname').show();
    } else {
        $root.find('.js-finput-clear').val('');
        $root
            .find(fieldSelector(FORM_IDENTIFICATION, 'filiation_1'))
            .closest('.js-visibility-fname')
            .css('display', 'block');
        $root
            .find(fieldSelector(FORM_IDENTIFICATION, 'filiation_2'))
            .closest('.js-visibility-fname')
            .css('display', 'block');
    }
}

/**
 * Renderiza o bloco de aviso de cadastros similares (`#StudentIdentification_name_warn`),
 * preservando o HTML já escapado devolvido por `validateNamePerson`.
 *
 * @param {HTMLInputElement} field
 * @param {string} rawWarningHtml
 * @returns {void}
 */
function renderSimilarWarningHtml(field, rawWarningHtml) {
    clearFieldWarning(field);
    const spanId = `${field.id}_warn`;
    $(field)
        .parent()
        .append(html`<span id="${spanId}" class="warning"><br />${raw(rawWarningHtml.replace(',', ''))}</span>`);
    $(field).parent().find('#registrosSimilares').css('margin', '5px 0px 0px 1px');
}

/**
 * Inicializa os handlers de identificação e filiação do formulário do aluno (fatia L1–223 do legado).
 *
 * @param {HTMLElement} root elemento `[data-page="student/student-form"]`
 * @returns {void}
 */
export function initFormIdentification(root) {
    const $root = $(root);

    const nameSel = fieldSelector(FORM_IDENTIFICATION, 'name');
    const nisSel = fieldSelector(FORM_IDENTIFICATION, 'nis');
    const phoneSel = fieldSelector(FORM_IDENTIFICATION, 'responsable_telephone');
    const responsableCpfSel = fieldSelector(FORM_IDENTIFICATION, 'responsable_cpf');
    const filiation1CpfSel = fieldSelector(FORM_IDENTIFICATION, 'filiation_1_cpf');
    const filiation2CpfSel = fieldSelector(FORM_IDENTIFICATION, 'filiation_2_cpf');
    const termSel = fieldSelector(FORM_DOCUMENTS, 'civil_certification_term_number');
    const cnsSel = fieldSelector(FORM_DOCUMENTS, 'cns');
    const birthdaySel = fieldSelector(FORM_IDENTIFICATION, 'birthday');
    const filiation1BirthdaySel = fieldSelector(FORM_IDENTIFICATION, 'filiation_1_birthday');
    const filiation2BirthdaySel = fieldSelector(FORM_IDENTIFICATION, 'filiation_2_birthday');
    const filiationSel = fieldSelector(FORM_IDENTIFICATION, 'filiation');
    const filiation1Sel = fieldSelector(FORM_IDENTIFICATION, 'filiation_1');
    const filiation2Sel = fieldSelector(FORM_IDENTIFICATION, 'filiation_2');

    // Máscaras de telefone, CPFs e datas (idempotentes via `applyMask`).
    const phoneInput = root.querySelector(phoneSel);
    if (phoneInput instanceof HTMLInputElement) {
        applyMask(phoneInput, 'phone');
    }
    root.querySelectorAll(`${responsableCpfSel}, ${filiation1CpfSel}, ${filiation2CpfSel}`).forEach((el) => {
        if (el instanceof HTMLInputElement) {
            applyMask(el, 'cpf');
        }
    });
    root.querySelectorAll(`${birthdaySel}, ${filiation1BirthdaySel}, ${filiation2BirthdaySel}`).forEach((el) => {
        if (el instanceof HTMLInputElement) {
            applyMask(el, 'date');
        }
    });

    // Nome do aluno + busca de cadastros similares.
    $root.on('focusout', nameSel, (event) => {
        const field = event.currentTarget;
        if (!(field instanceof HTMLInputElement)) {
            return;
        }

        field.value = field.value.toUpperCase();
        const $errorIcon = $root.find('#errorNameIcon');
        const $warnIcon = $root.find('#warningNameIcon');
        const $tooltipBox = $root.find('#similarMessage');

        $warnIcon.css('cursor', 'auto').css('display', 'none');
        $errorIcon.css('display', 'none');
        $tooltipBox.attr('data-original-title', '');
        clearFieldWarning(field);
        clearFieldError(field);

        validateNamePerson(field.value, (ret) => {
            const valid = Boolean(ret[0]);
            const message = ret[1] != null ? String(ret[1]) : null;
            const extraHtml = ret[2] != null ? String(ret[2]) : null;

            if (!valid && field.value !== '') {
                clearFieldWarning(field);
                $warnIcon.css('display', 'none');
                if (extraHtml !== null) {
                    renderSimilarWarningHtml(field, extraHtml);
                    $warnIcon.css('cursor', 'pointer').css('display', 'inline-block');
                    $tooltipBox.attr('data-original-title', message ?? '');
                } else {
                    $errorIcon.css('display', 'inline-block');
                    $tooltipBox.attr('data-original-title', message ?? '');
                }
            } else {
                $errorIcon.css('display', 'none');
                clearFieldError(field);
                if (valid && field.value !== '' && message !== null) {
                    if (extraHtml !== null) {
                        renderSimilarWarningHtml(field, extraHtml);
                        $warnIcon.css('cursor', 'pointer').css('display', 'inline-block');
                        $tooltipBox.attr('data-original-title', message);
                    } else {
                        $errorIcon.css('display', 'inline-block');
                        $tooltipBox.attr('data-original-title', message);
                    }
                } else {
                    clearFieldWarning(field);
                    $warnIcon.css('display', 'none');
                }
            }
        });
    });

    // Clique no ícone de aviso de nome parecido (substitui `onclick="displayRecords()"`).
    $root.on('click', '#warningNameIcon', () => {
        toggleSimilarRecords(root);
    });

    // Botão de limpar data de nascimento (substitui `onclick` inline com datepicker).
    $root.on('click', '[data-clear-date]', (event) => {
        event.preventDefault();
        const targetSelector = $(event.currentTarget).attr('data-clear-date') ?? '';
        if (targetSelector === '') {
            return;
        }

        const $target = $root.find(targetSelector);
        if ($target.length === 0) {
            return;
        }

        const jqTarget = /** @type {any} */ ($target);
        if (typeof jqTarget.datepicker === 'function') {
            jqTarget.datepicker('setDate', null);
        } else {
            $target.val('');
        }

        const el = $target[0];
        if (el instanceof HTMLInputElement) {
            clearFieldError(el);
        }
    });

    // NIS.
    $root.on('focusout', nisSel, (event) => {
        const field = event.currentTarget;
        if (!(field instanceof HTMLInputElement)) {
            return;
        }
        if (field.value !== '' && !validateNis(field.value)) {
            showFieldError(field, IDENTIFICATION_MESSAGES.nis);
        } else {
            clearFieldError(field);
        }
    });

    // Telefone do responsável.
    $root.on('focusout', phoneSel, (event) => {
        const field = event.currentTarget;
        if (!(field instanceof HTMLInputElement)) {
            return;
        }
        const digits = field.value.replace(/\D/g, '');
        if (digits.length !== 11 && digits.length !== 10) {
            showFieldError(field, IDENTIFICATION_MESSAGES.phone);
        } else {
            clearFieldError(field);
        }
    });

    // CPFs (responsável, filiação 1 e filiação 2).
    // `showFieldError` cria `#<id>_error` (ex.: `#StudentIdentification_responsable_cpf_error`),
    // preservando o contrato verificado por `.save-student`.
    $root.on('focusout', `${responsableCpfSel}, ${filiation1CpfSel}, ${filiation2CpfSel}`, (event) => {
        const field = event.currentTarget;
        if (!(field instanceof HTMLInputElement)) {
            return;
        }
        const state = validateCpf(field.value.replace(/\D/g, ''));
        if (!state.valid) {
            showFieldError(field, IDENTIFICATION_MESSAGES.cpf);
        } else {
            clearFieldError(field);
        }
    });

    // Nº do termo da certidão civil.
    $root.on('focusout', termSel, (event) => {
        const field = event.currentTarget;
        if (!(field instanceof HTMLInputElement)) {
            return;
        }
        const $tooltipBox = $root.find('#termMessage');
        const $errorIcon = $root.find('#errorTermIcon');
        clearFieldError(field);
        $errorIcon.css('display', 'none');
        $tooltipBox.attr('data-original-title', '');

        validateCivilCertificationTermNumber(field.value, (ret) => {
            if (!ret[0] && field.value !== '') {
                $errorIcon.css('display', 'inline-block');
                $tooltipBox.attr('data-original-title', String(ret[1] ?? ''));
            } else {
                clearFieldError(field);
                $errorIcon.css('display', 'none');
                $tooltipBox.attr('data-original-title', '');
            }
        });
    });

    // CNS.
    $root.on('focusout', cnsSel, (event) => {
        const field = event.currentTarget;
        if (!(field instanceof HTMLInputElement)) {
            return;
        }
        if (!validateCns(field.value)) {
            showFieldError(field, IDENTIFICATION_MESSAGES.cns);
        } else {
            clearFieldError(field);
        }
    });

    // Datas (nascimento do aluno e das filiações).
    $root.on('focusout', `${birthdaySel}, ${filiation1BirthdaySel}, ${filiation2BirthdaySel}`, (event) => {
        if (event.currentTarget instanceof HTMLInputElement) {
            validateIdentificationDateField(event.currentTarget);
        }
    });

    // Filiação (visibilidade dos campos).
    $root.on('change', filiationSel, () => {
        syncFiliationFields(root);
    });
    syncFiliationFields(root);

    // Nomes de filiação 1 e 2 (maiúsculas, formato e diferença entre os dois).
    $root.on('focusout', `${filiation1Sel}, ${filiation2Sel}`, (event) => {
        const field = event.currentTarget;
        if (!(field instanceof HTMLInputElement)) {
            return;
        }
        field.value = field.value.toUpperCase();
        clearFieldError(field);

        validateNamePerson(field.value, (ret) => {
            if (!ret[0]) {
                $(field).attr('value', '');
                showFieldError(field, String(ret[1] ?? ''));
                return;
            }

            const v1 = String($root.find(filiation1Sel).val() ?? '');
            const v2 = String($root.find(filiation2Sel).val() ?? '');
            if (v1 !== '' && v2 !== '' && v1 === v2) {
                $(field).attr('value', '');
                showFieldError(field, IDENTIFICATION_MESSAGES.equalFiliation);
            } else {
                clearFieldError(field);
            }
        });
    });
}
