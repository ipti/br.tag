import $ from 'jquery';
import { html, raw } from '../../../core/html.js';
import { validateCivilRegisterNumber } from './civil-register.js';
import { fieldSelector, FORM_DOCUMENTS, FORM_ENROLLMENT, FORM_IDENTIFICATION } from './form-ids.js';
import { isIntegratedCourseHoursRequired, isValidIntegratedCourseHours } from './integrated-course-hours.js';
import { readTransportState, validateTransportState } from './transport-rules.js';

export const SUBMIT_MESSAGES = Object.freeze({
    bfNis: 'O campo <b>NIS</b> é obrigatório para alunos participantes do Bolsa Família.',
    multiStage: 'Quando a turma é multiseriada o campo <b>Etapa de Ensino</b> é obrigatório.',
    integratedCourseHours:
        'Campo <b>Carga horária integralizada pelo aluno</b> é obrigatório, com limite de 4 dígitos.',
    fixName: 'Corrija o campo <b>Nome</b>.',
    fixResponsableCpf: 'Corrija o campo <b>CPF do Responsável</b>.',
    fixCpf: 'Corrija o campo <b>Nº do CPF</b>.',
    fixTerm: 'Corrija o campo <b>Nº do Termo</b>.',
    fixRegister: 'Corrija o campo <b>Nº da matrícula (Registro Civil - Certidão Nova)</b>.',
    reqName: 'Campo <b>Nome</b> é obrigatório.',
    reqBirthday: 'Campo <b>Data de Nascimento</b> é obrigatório.',
    reqSex: 'Campo <b>Sexo</b> é obrigatório.',
    reqColorRace: 'Campo <b>Cor / Raça</b> é obrigatório.',
    reqFiliation: 'Campo <b>Filiação</b> é obrigatório.',
    reqNationality: 'Campo <b>Nacionalidade</b> é obrigatório.',
    reqNation: 'Campo <b>País de origem</b> é obrigatório.',
    reqUf: 'Campo <b>Estado</b> é obrigatório.',
    reqCity: 'Campo <b>Cidade</b> é obrigatório.',
    reqResidenceZone: 'Campo <b>Localização / Zona de residência</b> é obrigatório.',
    reqDeficiencyType:
        'Como o campo <b>Deficiência</b> foi preenchido, deve-se preencher pelo menos um <b>Tipo de deficiência</b>.',
    reqResources:
        'Quando o campo <b>Tipos de Deficiência</b> (exceto Altas Habilidades / Super Dotação) for preenchido, o campo <b>Recursos requeridos em avaliações do INEP (Prova Brasil, SAEB, outros)</b> se torna obrigatório. Selecione ao menos uma opção.',
    urbanSettlement:
        "Quando o campo <b>Localização / Zona de residência</b> é selecionado 'Urbano', o campo <b>Localização Diferenciada</b> não pode ser uma área de assentamento.",
    reqFiliationName:
        "Quando o campo <b>Filiação</b> é selecionado como 'Pai e/ou Mãe', pelo menos um dos campos <b>Nome Completo da Filiação</b> ou <b>Nome Completo do Pai</b> devem ser preenchidos.",
    invalidCivilRegister: 'Informe um <b>Nº de matrícula (Registro Civil - Certidão nova)</b> válido.',
});

/**
 * @typedef {object} StudentSubmitState
 * @property {boolean} bfParticipator
 * @property {string} nis
 * @property {boolean} isMultiStage
 * @property {string} enrollmentStage
 * @property {boolean} integratedCourseHoursRequired
 * @property {string} integratedCourseHours
 * @property {boolean} errorNameVisible
 * @property {boolean} responsableCpfError
 * @property {boolean} errorCpfVisible
 * @property {boolean} errorTermVisible
 * @property {boolean} registerErrorVisible
 * @property {string} name
 * @property {string} birthday
 * @property {string} sex
 * @property {string} colorRace
 * @property {string} filiation
 * @property {string} filiation1
 * @property {string} filiation2
 * @property {string} nationality
 * @property {string} nation
 * @property {string} uf
 * @property {string} city
 * @property {string} residenceZone
 * @property {string} diffLocation
 * @property {boolean} hasDeficiency
 * @property {boolean} hasCheckedDeficiency
 * @property {boolean} hasNonGiftedDeficiency
 * @property {boolean} hasCheckedResource
 * @property {import('./transport-rules.js').TransportState} transport
 * @property {string} civilRegisterNumber
 * @property {string} civilRegisterBirthday
 */

/**
 * Avalia todas as regras de envio do formulário do aluno na ordem exata do legado.
 *
 * @param {StudentSubmitState} state
 * @returns {string[]}
 */
export function collectSubmitErrors(state) {
    /** @type {string[]} */
    const errors = [];

    if (state.bfParticipator && state.nis === '') {
        errors.push(SUBMIT_MESSAGES.bfNis);
    }
    if (state.isMultiStage && state.enrollmentStage === '') {
        errors.push(SUBMIT_MESSAGES.multiStage);
    }
    if (state.integratedCourseHoursRequired && !isValidIntegratedCourseHours(state.integratedCourseHours)) {
        errors.push(SUBMIT_MESSAGES.integratedCourseHours);
    }

    if (state.errorNameVisible) {
        errors.push(SUBMIT_MESSAGES.fixName);
    }
    if (state.responsableCpfError) {
        errors.push(SUBMIT_MESSAGES.fixResponsableCpf);
    }
    if (state.errorCpfVisible) {
        errors.push(SUBMIT_MESSAGES.fixCpf);
    }
    if (state.errorTermVisible) {
        errors.push(SUBMIT_MESSAGES.fixTerm);
    }
    if (state.registerErrorVisible) {
        errors.push(SUBMIT_MESSAGES.fixRegister);
    }

    if (state.name === '') {
        errors.push(SUBMIT_MESSAGES.reqName);
    }
    if (state.birthday === '') {
        errors.push(SUBMIT_MESSAGES.reqBirthday);
    }
    if (state.sex === '') {
        errors.push(SUBMIT_MESSAGES.reqSex);
    }
    if (state.colorRace === '') {
        errors.push(SUBMIT_MESSAGES.reqColorRace);
    }
    if (state.filiation === '') {
        errors.push(SUBMIT_MESSAGES.reqFiliation);
    }
    if (state.nationality === '') {
        errors.push(SUBMIT_MESSAGES.reqNationality);
    }
    if (state.nation === '') {
        errors.push(SUBMIT_MESSAGES.reqNation);
    }

    if (state.nationality === '1' && state.uf === '') {
        errors.push(SUBMIT_MESSAGES.reqUf);
    }
    if (state.nationality === '1' && state.city === '') {
        errors.push(SUBMIT_MESSAGES.reqCity);
    }
    if (state.residenceZone === '') {
        errors.push(SUBMIT_MESSAGES.reqResidenceZone);
    }

    if (state.hasDeficiency && !state.hasCheckedDeficiency) {
        errors.push(SUBMIT_MESSAGES.reqDeficiencyType);
    }
    if (state.hasNonGiftedDeficiency && !state.hasCheckedResource) {
        errors.push(SUBMIT_MESSAGES.reqResources);
    }
    if (state.residenceZone === '1' && state.diffLocation === '1') {
        errors.push(SUBMIT_MESSAGES.urbanSettlement);
    }
    if (state.filiation === '1' && state.filiation1 === '' && state.filiation2 === '') {
        errors.push(SUBMIT_MESSAGES.reqFiliationName);
    }

    errors.push(...validateTransportState(state.transport));

    const civilRegCheck = validateCivilRegisterNumber(state.civilRegisterNumber, {
        birthday: state.civilRegisterBirthday,
    });
    if (!civilRegCheck.valid) {
        errors.push(SUBMIT_MESSAGES.invalidCivilRegister);
    }

    return errors;
}

/**
 * Lê o estado completo do formulário do aluno a partir de `root`.
 *
 * @param {HTMLElement} root
 * @returns {StudentSubmitState}
 */
export function readSubmitState(root) {
    const $root = $(root);
    /**
     * @param {string} sel
     * @returns {string}
     */
    const val = (sel) => String($root.find(sel).val() ?? '');

    return {
        bfParticipator: $root.find(fieldSelector(FORM_IDENTIFICATION, 'bf_participator')).is(':checked'),
        nis: val(fieldSelector(FORM_DOCUMENTS, 'nis')),
        isMultiStage:
            String($root.find(fieldSelector(FORM_ENROLLMENT, 'classroom_fk')).find(':selected').data('ismulti')) ===
            '1',
        enrollmentStage: val(fieldSelector(FORM_ENROLLMENT, 'edcenso_stage_vs_modality_fk')),
        integratedCourseHoursRequired: isIntegratedCourseHoursRequired(root),
        integratedCourseHours: val(fieldSelector(FORM_ENROLLMENT, 'integrated_course_hours')),
        errorNameVisible: $root.find('#errorNameIcon').css('display') === 'inline-block',
        responsableCpfError: $root.find('#StudentIdentification_responsable_cpf_error').length > 0,
        errorCpfVisible: $root.find('#errorCPFIcon').css('display') === 'inline-block',
        errorTermVisible: $root.find('#errorTermIcon').css('display') === 'inline-block',
        registerErrorVisible: $root.find('#registerIcon').css('display') === 'inline-block',
        name: val(fieldSelector(FORM_IDENTIFICATION, 'name')),
        birthday:
            val('[name="StudentIdentification[birthday]"]') ||
            val('#initial_date_picker') ||
            val(fieldSelector(FORM_IDENTIFICATION, 'birthday')),
        sex: val(fieldSelector(FORM_IDENTIFICATION, 'sex')),
        colorRace: val(fieldSelector(FORM_IDENTIFICATION, 'color_race')),
        filiation: val(fieldSelector(FORM_IDENTIFICATION, 'filiation')),
        filiation1: val(fieldSelector(FORM_IDENTIFICATION, 'filiation_1')),
        filiation2: val(fieldSelector(FORM_IDENTIFICATION, 'filiation_2')),
        nationality: val(fieldSelector(FORM_IDENTIFICATION, 'nationality')),
        nation: val(fieldSelector(FORM_IDENTIFICATION, 'edcenso_nation_fk')),
        uf: val(fieldSelector(FORM_IDENTIFICATION, 'edcenso_uf_fk')),
        city: val(fieldSelector(FORM_IDENTIFICATION, 'edcenso_city_fk')),
        residenceZone: val(fieldSelector(FORM_DOCUMENTS, 'residence_zone')),
        diffLocation: val(fieldSelector(FORM_DOCUMENTS, 'diff_location')),
        hasDeficiency: $root.find(fieldSelector(FORM_IDENTIFICATION, 'deficiency')).is(':checked'),
        hasCheckedDeficiency: $root.find('.deficiencies-container input[type=checkbox]:checked').length > 0,
        hasNonGiftedDeficiency: $root
            .find('.deficiencies-container input[type=checkbox]')
            .not(fieldSelector(FORM_IDENTIFICATION, 'deficiency_type_gifted'))
            .is(':checked'),
        hasCheckedResource: $root.find('.resources-container input[type=checkbox]:checked').length > 0,
        transport: readTransportState(root),
        civilRegisterNumber: val(fieldSelector(FORM_DOCUMENTS, 'civil_register_enrollment_number')),
        civilRegisterBirthday: val('#initial_date_picker'),
    };
}

const UNMASK_SELECTORS = Object.freeze([
    fieldSelector(FORM_IDENTIFICATION, 'responsable_telephone'),
    fieldSelector(FORM_IDENTIFICATION, 'responsable_cpf'),
    fieldSelector(FORM_IDENTIFICATION, 'filiation_1_cpf'),
    fieldSelector(FORM_IDENTIFICATION, 'filiation_2_cpf'),
    fieldSelector(FORM_DOCUMENTS, 'civil_register_enrollment_number'),
    fieldSelector(FORM_DOCUMENTS, 'cpf'),
    fieldSelector(FORM_DOCUMENTS, 'cep'),
]);

/**
 * Inicializa o envio do formulário do aluno (`.save-student`): valida regras, exibe `.student-alert`
 * em caso de erro ou remove máscaras, reabilita campos e submete o `<form>`.
 *
 * @param {HTMLElement} root elemento `[data-page="student/student-form"]`
 * @param {{ onScrollTop?: () => void }} [options]
 * @returns {void}
 */
export function initFormSubmit(root, options = {}) {
    const $root = $(root);
    const onScrollTop =
        options.onScrollTop ??
        (() => {
            $('html, body').animate({ scrollTop: 0 }, 'fast');
        });

    $root.on('click', '.save-student', (event) => {
        const $form = $(event.currentTarget).closest('form');
        const $alert = $form.find('.student-alert');
        const errors = collectSubmitErrors(
            root instanceof HTMLElement ? readSubmitState(root) : readSubmitState($form[0]),
        );

        if (errors.length > 0) {
            onScrollTop();
            $alert
                .addClass('alert-error')
                .removeClass('alert-warning')
                .removeClass('alert-success')
                .html(html`${raw(`${errors.join('<br>')}<br>`)}`)
                .show();
            return;
        }

        $alert.hide();

        for (const sel of UNMASK_SELECTORS) {
            const $field = /** @type {any} */ ($root.find(sel));
            if (typeof $field.unmask === 'function') {
                $field.unmask();
            }
        }

        $root.find('input').removeAttr('disabled');
        $root.find('select').removeAttr('disabled').trigger('change.select2');
        $form.trigger('submit');
    });
}
