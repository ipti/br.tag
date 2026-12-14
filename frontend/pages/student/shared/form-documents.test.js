import $ from 'jquery';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { loadPlugins } from '../../../components/testing/plugins.js';
import { post } from '../../../core/http.js';
import { existsStudentWithCPF, validateCivilRegisterEnrollmentNumber } from '../../../legacy-bridge/student-checks.js';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { STUDENT_GETCITIES, STUDENT_GETNOTARYOFFICE, url } from '../../../routes/student.js';
import { DOCUMENTS_MESSAGES, initFormDocuments } from './form-documents.js';

vi.mock('../../../core/http.js', () => ({ post: vi.fn() }));
vi.mock('../../../legacy-bridge/student-checks.js', () => ({
    existsStudentWithCPF: vi.fn(),
    validateCivilRegisterEnrollmentNumber: vi.fn(),
}));

const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));
const mockedExistsCpf = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (existsStudentWithCPF));
const mockedValidateCivilReg = /** @type {import('vitest').Mock} */ (
    /** @type {unknown} */ (validateCivilRegisterEnrollmentNumber)
);
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

const DOCUMENTS_DOM = `
<form id="student">
    <input id="initial_date_picker" name="StudentIdentification[birthday]" type="text" value="15/03/2015" />
    <div id="show-student-cpf-box"><input id="show-cpf-reason" type="checkbox" /></div>
    <div id="cpfStudents" class="t-field-text" style="display:none;">
        <input id="StudentDocumentsAndAddress_cpf" type="text" value="" />
        <span id="cpfMessage" data-original-title=""><img id="errorCPFIcon" style="display:none;" alt="erro" /></span>
    </div>
    <div id="cpfReasonStudents"></div>
    <div class="t-field-text"><input id="StudentDocumentsAndAddress_rg_number" type="text" value="" /></div>
    <div class="t-field-text"><input id="StudentDocumentsAndAddress_rg_number_expediction_date" type="text" value="" /></div>
    <select id="StudentDocumentsAndAddress_civil_certification">
        <option value="">Selecione</option>
        <option value="1">Antigo</option>
        <option value="2">Novo</option>
    </select>
    <div class="js-hidden-oldDocuments-fields t-field-text">
        <input id="StudentDocumentsAndAddress_civil_certification_date" type="text" value="" />
    </div>
    <div class="js-hidden-newDocument-field t-field-text">
        <input id="StudentDocumentsAndAddress_civil_register_enrollment_number" type="text" value="" />
        <span id="registerMessage" data-original-title=""><img id="registerIcon" style="display:none;" alt="erro" /></span>
    </div>
    <select id="StudentDocumentsAndAddress_notary_office_uf_fk">
        <option value="">Selecione</option>
        <option value="28">SE</option>
    </select>
    <select id="StudentDocumentsAndAddress_notary_office_city_fk">
        <option value="">Selecione</option>
    </select>
    <select id="StudentDocumentsAndAddress_edcenso_notary_office_fk">
        <option value="">Selecione</option>
    </select>
    <select id="StudentIdentification_responsable">
        <option value="1">Mãe</option>
        <option value="2">Outro</option>
    </select>
    <div id="responsable_name" style="display:none;"></div>
</form>`;

describe('student/shared/form-documents.js', () => {
    beforeAll(() => {
        loadPlugins();
    });

    beforeEach(() => {
        mockedPost.mockReset();
        mockedExistsCpf.mockReset();
        mockedValidateCivilReg.mockReset();
        setBody(document, DOCUMENTS_DOM);
        initFormDocuments(/** @type {HTMLElement} */ (document.getElementById('student')));
    });

    afterEach(() => {
        document.body.replaceChildren();
    });

    it('alterna CPF/motivo, valida CPF duplicado (#errorCPFIcon), certidão nova (#registerIcon) e data anterior ao nascimento', () => {
        const showCpf = /** @type {HTMLInputElement} */ (document.getElementById('show-cpf-reason'));
        showCpf.checked = true;
        $(showCpf).trigger('change');
        expect($('#cpfStudents').css('display')).not.toBe('none');
        expect($('#cpfReasonStudents').css('display')).toBe('none');

        const cpf = /** @type {HTMLInputElement} */ (document.getElementById('StudentDocumentsAndAddress_cpf'));
        expect($.data(cpf, 'mask')).toBeDefined();
        mockedExistsCpf.mockImplementationOnce((_digits, _id, cb) => cb([false, 'Duplicado']));
        cpf.value = '529.982.247-25';
        $(cpf).trigger('focusout');
        expect($('#errorCPFIcon').css('display')).toBe('inline-block');
        expect(document.getElementById('StudentDocumentsAndAddress_cpf_error')?.textContent).toBe(
            DOCUMENTS_MESSAGES.cpfDuplicate,
        );

        const civilReg = /** @type {HTMLInputElement} */ (
            document.getElementById('StudentDocumentsAndAddress_civil_register_enrollment_number')
        );
        expect($.data(civilReg, 'mask')).toBeDefined();
        civilReg.value = '12345';
        $(civilReg).trigger('focusout');
        expect($('#registerIcon').css('display')).toBe('inline-block');

        const rgDate = /** @type {HTMLInputElement} */ (
            document.getElementById('StudentDocumentsAndAddress_rg_number_expediction_date')
        );
        rgDate.value = '10/01/2010';
        $(rgDate).trigger('focusout');
        expect(
            document.getElementById('StudentDocumentsAndAddress_rg_number_expediction_date_error')?.textContent,
        ).toBe(DOCUMENTS_MESSAGES.docDateInvalid);
    });

    it('carrega cidades do cartório (getcities?rt=1) e cartórios (getnotaryoffice) e alterna responsável', async () => {
        mockedPost.mockResolvedValueOnce('<option value="2800308">Aracaju</option>');
        const notaryUf = /** @type {HTMLSelectElement} */ (
            document.getElementById('StudentDocumentsAndAddress_notary_office_uf_fk')
        );
        notaryUf.value = '28';
        $(notaryUf).trigger('change');
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(STUDENT_GETCITIES, { rt: 1 }), {
            StudentDocumentsAndAddress: { notary_office_uf_fk: '28' },
        });

        mockedPost.mockResolvedValueOnce('<option value="7177">OUTROS</option>');
        const notaryCity = /** @type {HTMLSelectElement} */ (
            document.getElementById('StudentDocumentsAndAddress_notary_office_city_fk')
        );
        notaryCity.value = '2800308';
        $(notaryCity).trigger('change');
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(STUDENT_GETNOTARYOFFICE), {
            StudentDocumentsAndAddress: { notary_office_city_fk: '2800308' },
        });

        const responsable = /** @type {HTMLSelectElement} */ (
            document.getElementById('StudentIdentification_responsable')
        );
        responsable.value = '2';
        $(responsable).trigger('change');
        expect($('#responsable_name').css('display')).not.toBe('none');
    });
});
