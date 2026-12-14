import $ from 'jquery';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { loadPlugins } from '../../components/testing/plugins.js';
import { post } from '../../core/http.js';
import { setBody } from '../../legacy-bridge/testing/dom.js';
import { STUDENT_GETTRANSFERCLASSROOMS, url } from '../../routes/student.js';
import { DATE_ERROR_MESSAGE, initStudentTransfer, parseClassroomOptions } from './transfer.js';

vi.mock('../../core/http.js', () => ({ post: vi.fn() }));

const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

const PAGE = `
<form id="transfer-form" data-page="student/transfer">
    <div class="t-field-select js-select-school-classroom">
        <select id="StudentEnrollment_school_inep_id_fk" class="select-search-on">
            <option value="">Selecione a Escola de Destino</option>
            <option value="28000001">Escola A</option>
            <option value="28000002">Escola B</option>
        </select>
    </div>
    <div class="t-field-select">
        <select id="StudentEnrollment_classroom_fk" class="select-search-on" disabled>
            <option value="">Selecione a Turma de Destino</option>
        </select>
    </div>
    <div class="t-field-text">
        <input id="StudentEnrollment_transfer_date" type="text" data-tag-mask="date" value="" />
    </div>
</form>`;

describe('student/transfer.js', () => {
    beforeAll(() => {
        loadPlugins();
    });

    beforeEach(() => {
        mockedPost.mockReset();
        setBody(document, PAGE);
        $('.select-search-on').select2();
        initStudentTransfer(/** @type {HTMLElement} */ (document.getElementById('transfer-form')));
    });

    afterEach(() => {
        document.body.replaceChildren();
    });

    it('parseClassroomOptions converte <option> em texto puro sem reinterpretar entidades HTML (XSS)', () => {
        const options = parseClassroomOptions(
            "<option value='10'>Turma &lt;b&gt;A&lt;/b&gt; &amp; B (+2 Vagas)</option><option value='11'>1º Ano (+1 Vaga)</option>",
        );

        expect(options).toHaveLength(2);
        expect(options[0].value).toBe('10');
        expect(options[0].textContent).toBe('Turma <b>A</b> & B (+2 Vagas)');
        expect(options[1].value).toBe('11');
        expect(options[1].textContent).toBe('1º Ano (+1 Vaga)');
        expect(parseClassroomOptions('')).toEqual([]);
        expect(parseClassroomOptions(null)).toEqual([]);
    });

    it('ao trocar a escola, chama STUDENT_GETTRANSFERCLASSROOMS, preenche e habilita o select de turmas', async () => {
        mockedPost.mockResolvedValueOnce(
            "<option value='101'>1º Ano A (+3 Vagas)</option><option value='102'>2º Ano B (+1 Vaga)</option>",
        );

        const school = /** @type {HTMLSelectElement} */ (
            document.getElementById('StudentEnrollment_school_inep_id_fk')
        );
        const classroom = /** @type {HTMLSelectElement} */ (document.getElementById('StudentEnrollment_classroom_fk'));
        school.value = '28000001';
        $(school).trigger('change');
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(STUDENT_GETTRANSFERCLASSROOMS), { inep_id: '28000001' });
        expect(classroom.disabled).toBe(false);
        expect(classroom.previousElementSibling?.classList.contains('select2-container-disabled')).toBe(false);
        expect(Array.from(classroom.options).map((o) => [o.value, o.textContent])).toEqual([
            ['101', '1º Ano A (+3 Vagas)'],
            ['102', '2º Ano B (+1 Vaga)'],
        ]);
    });

    it('resposta vazia limpa o select e o habilita sem erro', async () => {
        mockedPost.mockResolvedValueOnce('');

        const school = /** @type {HTMLSelectElement} */ (
            document.getElementById('StudentEnrollment_school_inep_id_fk')
        );
        const classroom = /** @type {HTMLSelectElement} */ (document.getElementById('StudentEnrollment_classroom_fk'));
        school.value = '28000002';
        $(school).trigger('change');
        await flush();

        expect(classroom.disabled).toBe(false);
        expect(classroom.options).toHaveLength(0);
    });

    it('em erro de rede mantém o select desabilitado e descarta resposta atrasada', async () => {
        mockedPost.mockRejectedValueOnce(new Error('Falha de rede'));

        const school = /** @type {HTMLSelectElement} */ (
            document.getElementById('StudentEnrollment_school_inep_id_fk')
        );
        const classroom = /** @type {HTMLSelectElement} */ (document.getElementById('StudentEnrollment_classroom_fk'));
        school.value = '28000001';
        $(school).trigger('change');
        await flush();

        expect(classroom.disabled).toBe(true);
        expect(classroom.options).toHaveLength(1);

        /** @type {(value: string) => void} */
        let resolveFirst = () => {};
        const firstPromise = new Promise((resolve) => {
            resolveFirst = resolve;
        });
        mockedPost.mockReturnValueOnce(firstPromise);
        mockedPost.mockResolvedValueOnce("<option value='202'>Turma Nova (+5 Vagas)</option>");

        school.value = '28000001';
        $(school).trigger('change');
        school.value = '28000002';
        $(school).trigger('change');
        await flush();

        resolveFirst("<option value='101'>Turma Antiga (+1 Vaga)</option>");
        await flush();

        expect(Array.from(classroom.options).map((o) => o.value)).toEqual(['202']);
    });

    it('aplica máscara de data (dd/mm/aaaa) no campo de data de transferência', () => {
        const input = /** @type {HTMLInputElement} */ (document.getElementById('StudentEnrollment_transfer_date'));

        expect($.data(input, 'mask')).toBeDefined();
        expect(input.getAttribute('placeholder')).toBe('dd/mm/aaaa');
        input.value = '15032026';
        $(input).trigger('input');
        expect(input.value).toBe('15/03/2026');
    });

    it('valida data de transferência no focusout: inválida mostra erro, válida ou vazia limpa', () => {
        const input = /** @type {HTMLInputElement} */ (document.getElementById('StudentEnrollment_transfer_date'));

        input.value = '31/02/2026';
        $(input).trigger('focusout');
        expect(document.querySelector('.t-field__error')?.textContent).toBe(DATE_ERROR_MESSAGE);

        input.value = '15/03/1850';
        $(input).trigger('focusout');
        expect(document.querySelector('.t-field__error')?.textContent).toBe(DATE_ERROR_MESSAGE);

        input.value = '15/03/2026';
        $(input).trigger('focusout');
        expect(document.querySelector('.t-field__error')).toBeNull();

        input.value = '';
        $(input).trigger('focusout');
        expect(document.querySelector('.t-field__error')).toBeNull();
    });
});
