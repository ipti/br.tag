import $ from 'jquery';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { loadPlugins } from '../../components/testing/plugins.js';
import { validateNamePerson } from '../../legacy-bridge/student-checks.js';
import { setBody } from '../../legacy-bridge/testing/dom.js';
import { initStudentForm } from './student-form.js';

vi.mock('../../legacy-bridge/student-checks.js', () => ({
    validateNamePerson: vi.fn(),
    validateCivilCertificationTermNumber: vi.fn(),
}));
vi.mock('../../core/http.js', () => ({ post: vi.fn().mockResolvedValue('') }));

const mockedValidateName = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (validateNamePerson));

const MINIMAL_FORM_DOM = `
<form id="student" data-page="student/student-form">
    <div class="t-field-text">
        <input id="StudentIdentification_name" type="text" value="" />
        <span id="similarMessage" data-original-title="">
            <img id="warningNameIcon" style="display: none;" alt="aviso" />
            <img id="errorNameIcon" style="display: none;" alt="erro" />
        </span>
    </div>
    <div class="t-field-text">
        <input id="StudentIdentification_responsable_cpf" type="text" value="" />
    </div>
    <select id="StudentIdentification_nationality">
        <option value="" selected>Selecione</option>
        <option value="1">Brasileira</option>
    </select>
    <select id="StudentIdentification_edcenso_nation_fk" class="nationality-sensitive no-br" disabled>
        <option value="76">BRASIL</option>
    </select>
    <div class="js-change-required">
        <label>Estado</label>
        <select id="StudentIdentification_edcenso_uf_fk" class="nationality-sensitive br" disabled></select>
    </div>
    <div class="js-change-required">
        <label>Cidade</label>
        <select id="StudentIdentification_edcenso_city_fk" class="nationality-sensitive br" disabled></select>
    </div>
</form>`;

describe('student/student-form.js', () => {
    beforeAll(() => {
        loadPlugins();
    });

    afterEach(() => {
        document.body.replaceChildren();
    });

    it('inicializa identificação e nacionalidade mantendo os marcadores de erro esperados por .save-student', () => {
        setBody(document, MINIMAL_FORM_DOM);
        const form = /** @type {HTMLElement} */ (document.getElementById('student'));
        initStudentForm(form);

        mockedValidateName.mockImplementationOnce((_name, cb) => cb([false, 'Nome inválido']));
        const nameInput = /** @type {HTMLInputElement} */ (document.getElementById('StudentIdentification_name'));
        nameInput.value = 'aluno 123';
        $(nameInput).trigger('focusout');

        const cpfInput = /** @type {HTMLInputElement} */ (
            document.getElementById('StudentIdentification_responsable_cpf')
        );
        cpfInput.value = '111.111.111-11';
        $(cpfInput).trigger('focusout');

        // Contrato verificado pelo `.save-student` legado (R4-STUDENT-26).
        expect($('#errorNameIcon').css('display')).toBe('inline-block');
        expect($('#StudentIdentification_responsable_cpf_error').length).toBe(1);
    });
});
