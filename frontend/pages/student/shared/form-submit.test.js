import $ from 'jquery';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { loadPlugins } from '../../../components/testing/plugins.js';
import { applyMask } from '../../../components/mask.js';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { collectSubmitErrors, initFormSubmit, SUBMIT_MESSAGES } from './form-submit.js';
import { TRANSPORT_MESSAGES } from './transport-rules.js';

/**
 * Cria um estado válido base para testar cada regra isoladamente.
 *
 * @param {Partial<import('./form-submit.js').StudentSubmitState>} [overrides]
 * @returns {import('./form-submit.js').StudentSubmitState}
 */
function validState(overrides = {}) {
    return {
        bfParticipator: false,
        nis: '',
        isMultiStage: false,
        enrollmentStage: '',
        integratedCourseHoursRequired: false,
        integratedCourseHours: '',
        errorNameVisible: false,
        responsableCpfError: false,
        errorCpfVisible: false,
        errorTermVisible: false,
        registerErrorVisible: false,
        name: 'MARIA SILVA',
        birthday: '15/03/2015',
        sex: '2',
        colorRace: '1',
        filiation: '1',
        filiation1: 'ANA SILVA',
        filiation2: '',
        nationality: '1',
        nation: '76',
        uf: '28',
        city: '2800308',
        residenceZone: '1',
        diffLocation: '7',
        hasDeficiency: false,
        hasCheckedDeficiency: false,
        hasNonGiftedDeficiency: false,
        hasCheckedResource: false,
        transport: {
            publicTransport: false,
            responsibleGovernment: '',
            hasAnyVehicle: false,
            allRoadVehiclesChecked: false,
            allWaterwayVehiclesChecked: false,
        },
        civilRegisterNumber: '',
        civilRegisterBirthday: '15/03/2015',
        ...overrides,
    };
}

describe('student/shared/form-submit.js', () => {
    beforeAll(() => {
        loadPlugins();
    });

    afterEach(() => {
        document.body.replaceChildren();
    });

    it('collectSubmitErrors retorna vazio para estado válido e valida todas as regras na ordem do legado', () => {
        expect(collectSubmitErrors(validState())).toEqual([]);

        const allErrors = collectSubmitErrors(
            validState({
                bfParticipator: true,
                nis: '',
                isMultiStage: true,
                enrollmentStage: '',
                integratedCourseHoursRequired: true,
                integratedCourseHours: '0',
                errorNameVisible: true,
                responsableCpfError: true,
                errorCpfVisible: true,
                errorTermVisible: true,
                registerErrorVisible: true,
                name: '',
                birthday: '',
                sex: '',
                colorRace: '',
                filiation: '',
                nationality: '',
                nation: '',
                residenceZone: '',
                hasDeficiency: true,
                hasCheckedDeficiency: false,
                hasNonGiftedDeficiency: true,
                hasCheckedResource: false,
                transport: {
                    publicTransport: true,
                    responsibleGovernment: '',
                    hasAnyVehicle: false,
                    allRoadVehiclesChecked: true,
                    allWaterwayVehiclesChecked: true,
                },
                civilRegisterNumber: '12345',
            }),
        );

        expect(allErrors).toEqual([
            SUBMIT_MESSAGES.bfNis,
            SUBMIT_MESSAGES.multiStage,
            SUBMIT_MESSAGES.integratedCourseHours,
            SUBMIT_MESSAGES.fixName,
            SUBMIT_MESSAGES.fixResponsableCpf,
            SUBMIT_MESSAGES.fixCpf,
            SUBMIT_MESSAGES.fixTerm,
            SUBMIT_MESSAGES.fixRegister,
            SUBMIT_MESSAGES.reqName,
            SUBMIT_MESSAGES.reqBirthday,
            SUBMIT_MESSAGES.reqSex,
            SUBMIT_MESSAGES.reqColorRace,
            SUBMIT_MESSAGES.reqFiliation,
            SUBMIT_MESSAGES.reqNationality,
            SUBMIT_MESSAGES.reqNation,
            SUBMIT_MESSAGES.reqResidenceZone,
            SUBMIT_MESSAGES.reqDeficiencyType,
            SUBMIT_MESSAGES.reqResources,
            TRANSPORT_MESSAGES.missingResponsible,
            TRANSPORT_MESSAGES.missingVehicle,
            TRANSPORT_MESSAGES.allRoadVehicles,
            TRANSPORT_MESSAGES.allWaterwayVehicles,
            SUBMIT_MESSAGES.invalidCivilRegister,
        ]);

        // Regras condicionais específicas (nacionalidade 1 sem UF/cidade, urbano+assentamento, filiação 1 sem nomes).
        expect(
            collectSubmitErrors(
                validState({
                    nationality: '1',
                    uf: '',
                    city: '',
                    residenceZone: '1',
                    diffLocation: '1',
                    filiation: '1',
                    filiation1: '',
                    filiation2: '',
                }),
            ),
        ).toEqual([
            SUBMIT_MESSAGES.reqUf,
            SUBMIT_MESSAGES.reqCity,
            SUBMIT_MESSAGES.urbanSettlement,
            SUBMIT_MESSAGES.reqFiliationName,
        ]);
    });

    it('initFormSubmit bloqueia envio com erro e, quando válido, remove máscaras, reabilita campos e submete', () => {
        setBody(
            document,
            `
            <form id="student">
                <div class="student-alert" style="display:none;"></div>
                <input id="StudentIdentification_name" type="text" value="" />
                <input id="initial_date_picker" name="StudentIdentification[birthday]" type="text" value="15/03/2015" />
                <select id="StudentIdentification_sex"><option value="2" selected>F</option></select>
                <select id="StudentIdentification_color_race"><option value="1" selected>Branca</option></select>
                <select id="StudentIdentification_filiation"><option value="0" selected>Não</option></select>
                <select id="StudentIdentification_nationality"><option value="2" selected>Naturalizado</option></select>
                <select id="StudentIdentification_edcenso_nation_fk" disabled><option value="76" selected>BR</option></select>
                <select id="StudentDocumentsAndAddress_residence_zone"><option value="1" selected>Urbana</option></select>
                <input id="StudentDocumentsAndAddress_cpf" type="text" value="52998224725" />
                <input id="StudentDocumentsAndAddress_cep" type="text" value="49000000" />
                <button type="button" class="save-student">Salvar</button>
            </form>`,
        );

        const form = /** @type {HTMLElement} */ (document.getElementById('student'));
        const cpf = /** @type {HTMLInputElement} */ (document.getElementById('StudentDocumentsAndAddress_cpf'));
        const cep = /** @type {HTMLInputElement} */ (document.getElementById('StudentDocumentsAndAddress_cep'));
        applyMask(cpf, 'cpf');
        applyMask(cep, 'cep');

        const submitSpy = vi.fn((e) => e.preventDefault());
        $(form).on('submit', submitSpy);
        const scrollSpy = vi.fn();

        initFormSubmit(form, { onScrollTop: scrollSpy });

        // Com nome vazio -> não envia, exibe alerta.
        $(form).find('.save-student').trigger('click');
        expect(submitSpy).not.toHaveBeenCalled();
        expect(scrollSpy).toHaveBeenCalledTimes(1);
        expect($(form).find('.student-alert').text()).toContain('Campo Nome é obrigatório.');

        // Preenche nome -> envia sem erro, remove máscaras e reabilita select disabled.
        $('#StudentIdentification_name').val('MARIA SILVA');
        $(form).find('.save-student').trigger('click');

        expect(submitSpy).toHaveBeenCalledTimes(1);
        expect(
            /** @type {HTMLSelectElement} */ (document.getElementById('StudentIdentification_edcenso_nation_fk'))
                .disabled,
        ).toBe(false);
        expect($.data(cpf, 'mask')).toBeUndefined();
        expect($.data(cep, 'mask')).toBeUndefined();
    });
});
