import $ from 'jquery';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { loadPlugins } from '../../../components/testing/plugins.js';
import { validateCivilCertificationTermNumber, validateNamePerson } from '../../../legacy-bridge/student-checks.js';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { IDENTIFICATION_MESSAGES, initFormIdentification } from './form-identification.js';

vi.mock('../../../legacy-bridge/student-checks.js', () => ({
    validateNamePerson: vi.fn(),
    validateCivilCertificationTermNumber: vi.fn(),
}));

const mockedValidateName = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (validateNamePerson));
const mockedValidateTerm = /** @type {import('vitest').Mock} */ (
    /** @type {unknown} */ (validateCivilCertificationTermNumber)
);

const IDENTIFICATION_DOM = `
<form id="student" data-page="student/student-form">
    <div class="t-field-text">
        <input id="StudentIdentification_name" type="text" value="" />
        <span id="similarMessage" data-original-title="">
            <img id="warningNameIcon" style="display: none;" alt="aviso" />
            <img id="errorNameIcon" style="display: none;" alt="erro" />
        </span>
    </div>
    <div class="t-field-text">
        <input id="StudentIdentification_birthday" type="text" value="10/03/2015" />
        <a href="#" data-clear-date="#StudentIdentification_birthday">Limpar</a>
    </div>
    <div class="t-field-text"><input id="StudentIdentification_nis" type="text" value="" /></div>
    <div class="t-field-text"><input id="StudentIdentification_responsable_telephone" type="text" value="" /></div>
    <div class="t-field-text"><input id="StudentIdentification_responsable_cpf" type="text" value="" /></div>
    <div class="t-field-text"><input id="StudentIdentification_filiation_1_cpf" type="text" value="" /></div>
    <div class="t-field-text"><input id="StudentIdentification_filiation_2_cpf" type="text" value="" /></div>
    <div class="t-field-text"><input id="StudentDocumentsAndAddress_cns" type="text" value="" /></div>
    <div class="t-field-text">
        <input id="StudentDocumentsAndAddress_civil_certification_term_number" type="text" value="" />
        <span id="termMessage" data-original-title="">
            <img id="errorTermIcon" style="display: none;" alt="erro" />
        </span>
    </div>
    <select id="StudentIdentification_filiation">
        <option value="0" selected>Não declarado</option>
        <option value="1">Mãe e/ou Pai</option>
    </select>
    <div class="js-disabled-finputs">
        <div class="js-visibility-fname t-field-text">
            <input id="StudentIdentification_filiation_1" class="js-finput-clear" type="text" value="" />
        </div>
        <div class="js-visibility-fname t-field-text">
            <input id="StudentIdentification_filiation_2" class="js-finput-clear" type="text" value="" />
        </div>
        <div class="t-field-text"><input id="StudentIdentification_filiation_1_birthday" type="text" value="" /></div>
        <div class="t-field-text"><input id="StudentIdentification_filiation_2_birthday" type="text" value="" /></div>
    </div>
</form>`;

describe('student/shared/form-identification.js', () => {
    beforeAll(() => {
        loadPlugins();
    });

    beforeEach(() => {
        mockedValidateName.mockReset();
        mockedValidateTerm.mockReset();
        setBody(document, IDENTIFICATION_DOM);
        initFormIdentification(/** @type {HTMLElement} */ (document.getElementById('student')));
    });

    afterEach(() => {
        document.body.replaceChildren();
    });

    it('converte nome para maiúsculas, exibe erro (#errorNameIcon) e alterna lista de similares no clique', () => {
        const nameInput = /** @type {HTMLInputElement} */ (document.getElementById('StudentIdentification_name'));

        // Caso 1: formato inválido -> marca #errorNameIcon como inline-block (contrato com .save-student).
        mockedValidateName.mockImplementationOnce((_name, cb) => cb([false, 'Nome inválido']));
        nameInput.value = 'joao 123';
        $(nameInput).trigger('focusout');

        expect(nameInput.value).toBe('JOAO 123');
        expect($('#errorNameIcon').css('display')).toBe('inline-block');
        expect($('#similarMessage').attr('data-original-title')).toBe('Nome inválido');

        // Caso 2: nome parecido -> exibe #warningNameIcon e alterna #registrosSimilares ao clicar.
        mockedValidateName.mockImplementationOnce((_name, cb) =>
            cb([
                true,
                IDENTIFICATION_MESSAGES.similarShow,
                '<p style="display: none;" id="registrosSimilares"><a href="/student/1">JOAO SILVA</a><br></p>',
            ]),
        );
        nameInput.value = 'joao silva';
        $(nameInput).trigger('focusout');

        expect($('#errorNameIcon').css('display')).toBe('none');
        expect($('#warningNameIcon').css('display')).toBe('inline-block');
        expect($('#registrosSimilares').css('display')).toBe('none');

        $('#warningNameIcon').trigger('click');
        expect($('#registrosSimilares').css('display')).toBe('block');
        expect($('#similarMessage').attr('data-original-title')).toBe(IDENTIFICATION_MESSAGES.similarHide);

        $('#warningNameIcon').trigger('click');
        expect($('#registrosSimilares').css('display')).toBe('none');
        expect($('#similarMessage').attr('data-original-title')).toBe(IDENTIFICATION_MESSAGES.similarShow);
    });

    it('valida NIS, telefone, CPFs (preservando #StudentIdentification_responsable_cpf_error), CNS e termo duplicado', () => {
        const nis = /** @type {HTMLInputElement} */ (document.getElementById('StudentIdentification_nis'));
        nis.value = '123';
        $(nis).trigger('focusout');
        expect(document.getElementById('StudentIdentification_nis_error')?.textContent).toBe(
            IDENTIFICATION_MESSAGES.nis,
        );

        const phone = /** @type {HTMLInputElement} */ (
            document.getElementById('StudentIdentification_responsable_telephone')
        );
        expect($.data(phone, 'mask')).toBeDefined();
        phone.value = '79123';
        $(phone).trigger('focusout');
        expect(document.getElementById('StudentIdentification_responsable_telephone_error')?.textContent).toBe(
            IDENTIFICATION_MESSAGES.phone,
        );

        const respCpf = /** @type {HTMLInputElement} */ (
            document.getElementById('StudentIdentification_responsable_cpf')
        );
        expect($.data(respCpf, 'mask')).toBeDefined();
        respCpf.value = '111.111.111-11';
        $(respCpf).trigger('focusout');
        expect(document.getElementById('StudentIdentification_responsable_cpf_error')?.textContent).toBe(
            IDENTIFICATION_MESSAGES.cpf,
        );

        const cns = /** @type {HTMLInputElement} */ (document.getElementById('StudentDocumentsAndAddress_cns'));
        cns.value = '12345';
        $(cns).trigger('focusout');
        expect(document.getElementById('StudentDocumentsAndAddress_cns_error')?.textContent).toBe(
            IDENTIFICATION_MESSAGES.cns,
        );

        const term = /** @type {HTMLInputElement} */ (
            document.getElementById('StudentDocumentsAndAddress_civil_certification_term_number')
        );
        mockedValidateTerm.mockImplementationOnce((_val, cb) =>
            cb([false, 'Nº de certidão já vinculada com cadastro de aluno existente.']),
        );
        term.value = '123456';
        $(term).trigger('focusout');
        expect($('#errorTermIcon').css('display')).toBe('inline-block');
        expect($('#termMessage').attr('data-original-title')).toContain('já vinculada');
    });

    it('limpa data de nascimento pelo botão [data-clear-date], valida datas e sincroniza filiação', () => {
        const birthday = /** @type {HTMLInputElement} */ (document.getElementById('StudentIdentification_birthday'));
        $('[data-clear-date]').trigger('click');
        expect(birthday.value).toBe('');

        birthday.value = '31/02/2015';
        $(birthday).trigger('focusout');
        expect(document.getElementById('StudentIdentification_birthday_error')?.textContent).toBe(
            IDENTIFICATION_MESSAGES.date,
        );

        const filiation = /** @type {HTMLSelectElement} */ (document.getElementById('StudentIdentification_filiation'));
        expect($('.js-disabled-finputs').css('display')).toBe('none');

        filiation.value = '1';
        $(filiation).trigger('change');
        expect($('.js-disabled-finputs').css('display')).not.toBe('none');

        const f1 = /** @type {HTMLInputElement} */ (document.getElementById('StudentIdentification_filiation_1'));
        const f2 = /** @type {HTMLInputElement} */ (document.getElementById('StudentIdentification_filiation_2'));
        mockedValidateName.mockImplementation((_name, cb) => cb([true]));

        f1.value = 'maria silva';
        $(f1).trigger('focusout');
        expect(f1.value).toBe('MARIA SILVA');

        f2.value = 'maria silva';
        $(f2).trigger('focusout');
        expect(document.getElementById('StudentIdentification_filiation_2_error')?.textContent).toBe(
            IDENTIFICATION_MESSAGES.equalFiliation,
        );
    });
});
