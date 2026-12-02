import $ from 'jquery';
import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest';
import { installLegacyBridge } from './install.js';
import { setBody, setHead } from './testing/dom.js';
import { stubPlugins } from './testing/legacy-window.js';

// A ligação: `installLegacyBridge()` instala TUDO o que o common.js fazia (modal e menu na carga, tooltips e select2 no
// `ready`, AJAX, ENTER). Os testes dos comportamentos isolados estão nos outros arquivos; este garante que a entrada
// os liga.

/** @type {string[]} */
const calls = [];

beforeAll(async () => {
    /** @param {string} name */
    const record = (name) =>
        /** @type {(this: JQuery, ...args: any[]) => unknown} */ (
            function () {
                calls.push(name);
                return this;
            }
        );
    stubPlugins($, {
        modal: record('modal'),
        tooltip: record('tooltip'),
        popover: record('popover'),
        select2: record('select2'),
    });
    setHead(document, '<meta name="csrf-token" content="token-do-layout">');
    setBody(
        document,
        `<div class="modal"></div>
         <span data-toggle="tooltip"></span>
         <form><input id="texto" type="text"><textarea id="area"></textarea></form>
         <select class="select-search-off"></select>
         <div id="content"></div><button id="button-menu" type="button"></button>`,
    );

    installLegacyBridge();
    // O `$(function)` do ready roda de forma assíncrona na primeira vez.
    await new Promise((resolve) => setTimeout(resolve, 0));
});

afterAll(() => {
    vi.restoreAllMocks();
});

describe('legacy-bridge/install: a entrada liga os comportamentos do common.js', () => {
    it('na carga: os modais; no ready: tooltips e select2 (nessa ordem)', () => {
        expect(calls).toEqual(['modal', 'tooltip', 'popover', 'select2', 'select2', 'select2', 'select2', 'select2']);
    });

    it('o botão do menu alterna a margem do #content', () => {
        /** @type {HTMLElement} */ (document.getElementById('button-menu')).click();

        expect(document.getElementById('content')?.style.margin).toBe('0px 0px 0px 191px');
    });

    it('o ENTER é cancelado num input de formulário e liberado num textarea', () => {
        const press = (/** @type {string} */ id) => {
            const event = new KeyboardEvent('keypress', { key: 'Enter', bubbles: true, cancelable: true });
            document.getElementById(id)?.dispatchEvent(event);

            return event.defaultPrevented;
        };

        expect(press('texto')).toBe(true);
        expect(press('area')).toBe(false);
    });

    it('o AJAX: cursor de espera, token CSRF nas escritas e relato de erro ao Sentry', () => {
        $(document).trigger('ajaxSend');
        expect(document.body.style.cursor).toBe('wait');
        $(document).trigger('ajaxComplete');
        expect(document.body.style.cursor).toBe('auto');

        /** @type {Record<string, string>[]} */
        const seen = [];
        $.ajaxTransport('+*', () => ({
            send(/** @type {Record<string, string>} */ headers, /** @type {Function} */ complete) {
                seen.push(headers);
                complete(200, 'OK', { text: '{}' }, '');
            },
            abort() {},
        }));
        $.post('/salvar', { a: 1 });
        expect(seen[0]['X-CSRF-Token']).toBe('token-do-layout');

        const captured = vi.fn();
        window.Raven = /** @type {any} */ ({ captureMessage: captured });
        $(document).trigger('ajaxError', [
            { status: 500, statusText: 'Erro', responseText: '' },
            { url: '/x' },
            'Erro',
        ]);
        expect(captured).toHaveBeenCalledTimes(1);
        expect(captured.mock.calls[0][0]).toBe('[AJAX ERROR] /x - Erro');
        delete window.Raven;
    });

    it('o legado continua enxergando os nomes globais, pelo nome solto', () => {
        // Como um <script> de página faria: sem `window.`.
        expect(window.eval('typeof validateCpf + typeof addError + typeof template + typeof isOpen')).toBe(
            'functionfunctionfunctionboolean',
        );
        expect(window.eval('validateCpf("52998224725").valid')).toBe(true);
    });
});
