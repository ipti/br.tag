import $ from 'jquery';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setBody } from '../../legacy-bridge/testing/dom.js';
import { confirmDialog } from '../../ui/dialog.js';
import { DELETE_CONFIRM_MESSAGE, initStudentList } from './student-list.js';

vi.mock('../../ui/dialog.js', () => ({ confirmDialog: vi.fn() }));

const mockedConfirm = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (confirmDialog));

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

const PAGE = `
<div id="mainPage" data-page="student/student-list">
    <table id="student-identification-table">
        <tbody>
            <tr>
                <td><a id="student-delete" href="/student/delete/42">Excluir</a></td>
            </tr>
        </tbody>
    </table>
</div>`;

describe('student/student-list.js', () => {
    /** @type {import('vitest').MockInstance} */
    let submitSpy;

    beforeEach(() => {
        mockedConfirm.mockReset();
        setBody(document, PAGE);
        submitSpy = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => {});
        initStudentList(/** @type {HTMLElement} */ (document.getElementById('mainPage')), {
            csrfTokenName: 'YII_CSRF_TOKEN',
            csrfToken: 'tok-123',
        });
    });

    afterEach(() => {
        submitSpy.mockRestore();
        document.body.replaceChildren();
    });

    it('cancela a exclusão sem criar nem enviar formulário quando o diálogo devolve false', async () => {
        mockedConfirm.mockResolvedValueOnce(false);

        const link = /** @type {HTMLAnchorElement} */ (document.getElementById('student-delete'));
        const event = new MouseEvent('click', { bubbles: true, cancelable: true });
        link.dispatchEvent(event);
        await flush();

        expect(event.defaultPrevented).toBe(true);
        expect(mockedConfirm).toHaveBeenCalledWith({
            message: DELETE_CONFIRM_MESSAGE,
            variant: 'danger',
        });
        expect(submitSpy).not.toHaveBeenCalled();
        expect(document.querySelectorAll('form')).toHaveLength(0);
    });

    it('cria e submete formulário POST com token CSRF quando o usuário confirma', async () => {
        mockedConfirm.mockResolvedValueOnce(true);

        $('#student-delete').trigger('click');
        await flush();

        expect(submitSpy).toHaveBeenCalledTimes(1);
        const form = /** @type {HTMLFormElement | null} */ (document.querySelector('form'));
        expect(form).not.toBeNull();
        expect(form?.method.toLowerCase()).toBe('post');
        expect(form?.action).toContain('/student/delete/42');

        const tokenInput = /** @type {HTMLInputElement | null} */ (form?.querySelector('input[type="hidden"]'));
        expect(tokenInput?.name).toBe('YII_CSRF_TOKEN');
        expect(tokenInput?.value).toBe('tok-123');
    });

    it('funciona via delegação para linhas adicionadas dinamicamente (DataTable server-side)', async () => {
        mockedConfirm.mockResolvedValueOnce(true);

        const tbody = /** @type {HTMLElement} */ (document.querySelector('#student-identification-table tbody'));
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        const dynamicLink = document.createElement('a');
        dynamicLink.id = 'student-delete';
        dynamicLink.setAttribute('href', '/student/delete/99');
        dynamicLink.textContent = 'Excluir dinâmico';
        cell.appendChild(dynamicLink);
        row.appendChild(cell);
        tbody.appendChild(row);

        $(dynamicLink).trigger('click');
        await flush();

        expect(submitSpy).toHaveBeenCalledTimes(1);
        const form = /** @type {HTMLFormElement | null} */ (document.querySelector('form'));
        expect(form?.action).toContain('/student/delete/99');
    });

    it('ignora clique quando o link de exclusão não possui href', async () => {
        const link = /** @type {HTMLAnchorElement} */ (document.getElementById('student-delete'));
        link.removeAttribute('href');

        $(link).trigger('click');
        await flush();

        expect(mockedConfirm).not.toHaveBeenCalled();
        expect(submitSpy).not.toHaveBeenCalled();
    });
});
