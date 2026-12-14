import $ from 'jquery';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { initAllTagTables } from '../../components/datatable.js';
import { get } from '../../core/http.js';
import { setBody } from '../../legacy-bridge/testing/dom.js';
import { FORMS_STUDENTIMCREPORT, url as schoolReportUrl } from '../../routes/schoolreport.js';
import { STUDENTIMC_RENDERSTUDENTTABLE, url as studentUrl } from '../../routes/student.js';
import { toast } from '../../ui/toast.js';
import { initStudentImcList, LOAD_TABLE_ERROR_MESSAGE } from './imc-list.js';

vi.mock('../../core/http.js', () => ({ get: vi.fn() }));
vi.mock('../../components/datatable.js', () => ({ initAllTagTables: vi.fn() }));
vi.mock('../../ui/toast.js', () => ({
    toast: {
        error: vi.fn(),
    },
}));

const mockedGet = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (get));
const mockedInitAllTagTables = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (initAllTagTables));
const mockedToastError = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (toast.error));

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

const LIST_DOM = `
<div class="main" data-page="student/imc-list">
    <div class="js-report-button hide"></div>
    <select id="classroom" class="js-classroom">
        <option value="">Selecione...</option>
        <option value="42">1º Ano A</option>
        <option value="99">2º Ano B</option>
    </select>
    <div class="js-studentTable"></div>
</div>`;

describe('student/imc-list.js', () => {
    beforeEach(() => {
        mockedGet.mockReset();
        mockedInitAllTagTables.mockReset();
        mockedToastError.mockReset();
        setBody(document, LIST_DOM);
        initStudentImcList(/** @type {HTMLElement} */ (document.querySelector('[data-page="student/imc-list"]')));
    });

    afterEach(() => {
        document.body.replaceChildren();
    });

    it('ao selecionar turma, renderiza o botão de relatório, sanitiza o HTML e inicializa a DataTable', async () => {
        mockedGet.mockResolvedValueOnce(
            '<table class="js-tag-table"><tbody><tr><td>Maria</td></tr></tbody></table><script>window.__xss = 1;</script>',
        );

        const select = /** @type {HTMLSelectElement} */ (document.getElementById('classroom'));
        select.value = '42';
        $(select).trigger('change');
        await flush();

        const reportWrap = /** @type {HTMLElement} */ (document.querySelector('.js-report-button'));
        const reportLink = reportWrap.querySelector('a');
        expect(reportWrap.classList.contains('hide')).toBe(false);
        expect(reportLink?.getAttribute('href')).toBe(schoolReportUrl(FORMS_STUDENTIMCREPORT, { classroomId: '42' }));
        expect(reportLink?.textContent).toContain('Relatório de Acompanhamento de Saúde da Turma');

        expect(mockedGet).toHaveBeenCalledWith(
            studentUrl(STUDENTIMC_RENDERSTUDENTTABLE, { classroomId: '42' }),
            undefined,
            { silent: true },
        );

        const tableWrap = /** @type {HTMLElement} */ (document.querySelector('.js-studentTable'));
        expect(tableWrap.querySelector('script')).toBeNull();
        expect(tableWrap.textContent).toContain('Maria');
        expect(mockedInitAllTagTables).toHaveBeenCalledWith(tableWrap);
    });

    it('exibe toast de erro em falha de rede e descarta resposta atrasada', async () => {
        mockedGet.mockRejectedValueOnce(new Error('Falha de rede'));

        const select = /** @type {HTMLSelectElement} */ (document.getElementById('classroom'));
        select.value = '42';
        $(select).trigger('change');
        await flush();

        expect(mockedToastError).toHaveBeenCalledWith(LOAD_TABLE_ERROR_MESSAGE);
        expect(mockedInitAllTagTables).not.toHaveBeenCalled();

        /** @type {(value: string) => void} */
        let resolveFirst = () => {};
        const firstPromise = new Promise((resolve) => {
            resolveFirst = resolve;
        });
        mockedGet.mockReturnValueOnce(firstPromise);
        mockedGet.mockResolvedValueOnce(
            '<table class="js-tag-table"><tbody><tr><td>Turma Nova</td></tr></tbody></table>',
        );

        select.value = '42';
        $(select).trigger('change');
        select.value = '99';
        $(select).trigger('change');
        await flush();

        resolveFirst('<table class="js-tag-table"><tbody><tr><td>Turma Antiga</td></tr></tbody></table>');
        await flush();

        const tableWrap = /** @type {HTMLElement} */ (document.querySelector('.js-studentTable'));
        expect(tableWrap.textContent).toContain('Turma Nova');
        expect(tableWrap.textContent).not.toContain('Turma Antiga');
    });
});
