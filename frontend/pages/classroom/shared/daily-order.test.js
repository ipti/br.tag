import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { HttpError, post } from '../../../core/http.js';
import { url } from '../../../core/url.js';
import { setBody } from '../../../legacy-bridge/testing/dom.js';
import { DEFAULT_CHANGEENROLLMENTS, DEFAULT_UPDATEDAILYORDER } from '../../../routes/classroom.js';
import { initDailyOrder } from './daily-order.js';

vi.mock('../../../core/http.js', async (importOriginal) => ({
    ...(await importOriginal()),
    post: vi.fn(),
}));

const mockedPost = /** @type {import('vitest').Mock} */ (/** @type {unknown} */ (post));

/** Deixa as promessas pendentes terminarem. */
const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

/** Comandos que o jQuery UI Sortable (dublê) recebeu. */
/** @type {string[]} */
let sortableCalls;

/**
 * @returns {HTMLElement}
 */
function mount() {
    setBody(
        document,
        `<div id="root"><div id="daily">
            <button id="js-alphabetic-order" type="button">Ordem</button>
            <ul id="js-t-sortable">
                <li id="12" class="ui-state-default"><span class="t-icon-slip"></span>1 <span>Zeca</span></li>
                <li id="7" class="ui-state-default"><span class="t-icon-slip"></span>2 <span>Ana</span></li>
            </ul>
        </div></div>`,
    );
    const root = /** @type {HTMLElement} */ (document.getElementById('root'));
    initDailyOrder(root);
    return root;
}

/** @returns {string[]} ids das linhas, na ordem. */
const ids = () => Array.from(document.querySelectorAll('#js-t-sortable > li'), (li) => li.id);

beforeEach(() => {
    sortableCalls = [];
    mockedPost.mockReset();
    /** @this {JQuery} */
    $.fn.sortable = /** @type {any} */ (
        function (/** @type {string | undefined} */ command) {
            sortableCalls.push(command ?? 'init');
            if (command === 'toArray') {
                return this.children('li')
                    .map((_, li) => li.id)
                    .get();
            }
            return this;
        }
    );
});

afterEach(() => {
    delete (/** @type {any} */ ($.fn).sortable);
});

describe('initDailyOrder', () => {
    it('cria o sortable ao ligar a aba', () => {
        mount();
        expect(sortableCalls).toEqual(['init']);
    });

    it('não faz nada quando a lista não existe', () => {
        setBody(document, '<div id="root"></div>');
        initDailyOrder(/** @type {HTMLElement} */ (document.getElementById('root')));
        expect(sortableCalls).toEqual([]);
    });

    it('ordem alfabética: envia os ids, reescreve a lista na ordem recebida e recria o sortable', async () => {
        mount();
        mockedPost.mockResolvedValue([
            { id: 7, name: 'Ana', daily_order: 1 },
            { id: 12, name: 'Zeca', daily_order: 2 },
        ]);

        $('#js-alphabetic-order').trigger('click');
        expect($('#daily').css('opacity')).toBe('0.5');
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(DEFAULT_UPDATEDAILYORDER), { list: ['12', '7'] });
        expect(sortableCalls).toEqual(['init', 'toArray', 'destroy', 'init']);
        expect(ids()).toEqual(['7', '12']);
        const first = document.querySelector('#js-t-sortable > li');
        expect(first?.className).toBe('ui-state-default');
        expect(first?.children[0].className).toBe('t-icon-slip');
        expect(first?.children[1].textContent).toBe('1 Ana');
        expect($('#daily').css('opacity')).toBe('1');
    });

    it('arrastar: usa a rota changeEnrollments e reescreve a lista', async () => {
        mount();
        mockedPost.mockResolvedValue([
            { id: 12, name: 'Zeca', daily_order: 1 },
            { id: 7, name: 'Ana', daily_order: 2 },
        ]);

        $('#js-t-sortable').trigger('sortupdate');
        await flush();

        expect(mockedPost).toHaveBeenCalledWith(url(DEFAULT_CHANGEENROLLMENTS), { list: ['12', '7'] });
        expect(url(DEFAULT_CHANGEENROLLMENTS)).not.toContain(window.location.host + '?');
        expect(ids()).toEqual(['12', '7']);
        expect(sortableCalls).toEqual(['init', 'toArray', 'destroy', 'init']);
    });

    it('erro de rede: a lista fica intacta, a opacidade volta e o sortable é recriado', async () => {
        mount();
        mockedPost.mockRejectedValue(
            new HttpError('Erro', { status: 500, statusText: 'Erro', body: null, url: '/x', requestId: null }),
        );

        $('#js-alphabetic-order').trigger('click');
        await flush();

        expect(ids()).toEqual(['12', '7']);
        expect(document.querySelector('#js-t-sortable > li')?.textContent).toContain('Zeca');
        expect($('#daily').css('opacity')).toBe('1');
        expect(sortableCalls).toEqual(['init', 'toArray', 'destroy', 'init']);
    });

    it('segundo clique com o pedido em andamento é ignorado', async () => {
        mount();
        mockedPost.mockResolvedValue([{ id: 7, name: 'Ana', daily_order: 1 }]);

        $('#js-alphabetic-order').trigger('click');
        $('#js-alphabetic-order').trigger('click');
        await flush();

        expect(mockedPost).toHaveBeenCalledTimes(1);
        expect(sortableCalls).toEqual(['init', 'toArray', 'destroy', 'init']);
    });

    it('resposta que não é lista: a lista fica intacta', async () => {
        mount();
        mockedPost.mockResolvedValue('erro em texto');

        $('#js-alphabetic-order').trigger('click');
        await flush();

        expect(ids()).toEqual(['12', '7']);
        expect($('#daily').css('opacity')).toBe('1');
    });

    it('nome de aluno com <script> aparece como texto', async () => {
        mount();
        mockedPost.mockResolvedValue([{ id: 1, name: '<script>alert(1)</script><img src=x>', daily_order: 1 }]);

        $('#js-alphabetic-order').trigger('click');
        await flush();

        const label = document.querySelector('#js-t-sortable > li > span:nth-child(2)');
        expect(label?.textContent).toBe('1 <script>alert(1)</script><img src=x>');
        expect(document.querySelector('#js-t-sortable script')).toBeNull();
        expect(document.querySelector('#js-t-sortable img')).toBeNull();
    });
});
