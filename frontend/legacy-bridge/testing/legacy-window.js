// Uma janela jsdom SEPARADA onde rodam, de verdade, o `common.js` e o `util.js` antigos (as cópias congeladas em
// `./legacy/`, que a ponte substituiu nos layouts), para os testes compararem o legado com a ponte lado a lado. É outra janela de propósito: os dois
// definem os mesmos nomes globais.
//
// O que a página faz e o jsdom não: o jQuery 1.12.4 vem como script clássico; os plugins do Bootstrap 2 e do select2 (que
// o `common.js` chama) entram como funções que só devolvem o conjunto; e o `event.srcElement`, que o `common.js` usa e o
// jQuery 1.12 só copia com o jQuery Migrate (carregado pelo layout, mas não aqui), é posto de volta à mão.
import { JSDOM } from 'jsdom';
import jquerySource from 'jquery/dist/jquery.js?raw';
import commonSource from './legacy/common.legacy.txt?raw';
import utilSource from './legacy/util.legacy.txt?raw';

/**
 * @typedef {Window & typeof globalThis & { jQuery: JQueryStatic, $: JQueryStatic } & Record<string, any>} LegacyWindow
 */

/**
 * @typedef {object} LegacyPage
 * @property {LegacyWindow} window a janela
 * @property {(code: string) => any} run avalia uma expressão na janela (por exemplo `typeof buscar`); enxerga também as
 *   `const` e `let` do nível raiz dos scripts carregados, como um script de outra página
 * @property {() => void} close fecha a janela
 */

/** Os plugins que o common.js e a ponte chamam e que o jsdom não carrega aqui. */
const STUBBED_PLUGINS = ['modal', 'tooltip', 'popover', 'collapse', 'dropdown', 'tab', 'select2', 'sortable', 'mask'];

/**
 * Põe em `jq.fn` os plugins do Bootstrap 2, do select2 e do jQuery UI como funções que só devolvem o conjunto (ou a
 * função dada em `overrides`), para o código rodar até o fim sem o plugin real.
 *
 * @param {JQueryStatic} jq
 * @param {Record<string, (this: JQuery, ...args: any[]) => unknown>} [overrides]
 * @returns {void}
 */
export function stubPlugins(jq, overrides = {}) {
    const passthrough = /** @type {(this: JQuery) => JQuery} */ (
        function () {
            return this;
        }
    );
    for (const name of STUBBED_PLUGINS) {
        /** @type {any} */ (jq.fn)[name] = overrides[name] ?? passthrough;
    }
}

/**
 * Cria a janela, avalia o jQuery, os stubs, `util.js` e `common.js` (nessa ordem, como o layout) e espera o `ready`.
 *
 * @param {{ html?: string, withCommon?: boolean, plugins?: Record<string, (this: JQuery, ...args: any[]) => unknown> }} [options]
 * @returns {Promise<LegacyPage>}
 */
export async function createLegacyWindow(options = {}) {
    const { html = '', withCommon = true, plugins = {} } = options;
    const dom = new JSDOM(`<!doctype html><html><body>${html}</body></html>`, {
        // 'dangerously': os arquivos do legado entram como <script> (escopo global de verdade: as `const` e `let` do nível
        // raiz viram globais léxicas, que o `eval` indireto da janela prenderia ao próprio eval).
        runScripts: 'dangerously',
        url: 'http://localhost/',
        pretendToBeVisual: true,
    });
    const win = /** @type {LegacyWindow} */ (/** @type {unknown} */ (dom.window));

    /**
     * Carrega um arquivo como `<script>` clássico da página.
     *
     * @param {string} code
     * @returns {void}
     */
    const load = (code) => {
        const script = win.document.createElement('script');
        script.textContent = code;
        win.document.body.appendChild(script);
        // Depois de executado o <script> não faz falta (e o texto dele sujaria o HTML que os testes comparam).
        script.remove();
    };
    /**
     * Avalia uma expressão como `<script>` da página e devolve o valor (lido de um global temporário).
     *
     * @param {string} code
     * @returns {any}
     */
    const run = (code) => {
        load(`window.__legacyResult = (${code});`);
        const value = win.__legacyResult;
        delete win.__legacyResult;

        return value;
    };

    load(jquerySource);
    const jq = win.jQuery;
    // O Migrate (1.4.1) devolve esta propriedade antiga do evento; o `common.js` lê `e.srcElement`.
    /** @type {any} */ (jq.event).props.push('srcElement');

    stubPlugins(jq, plugins);
    /** @type {any} */ (jq).ui = { keyCode: { ENTER: 13 } };

    load(utilSource);
    if (withCommon) {
        load(commonSource);
    }
    await new Promise((resolve) => {
        if (win.document.readyState === 'complete') {
            resolve(undefined);
        } else {
            win.addEventListener('load', () => resolve(undefined));
        }
    });
    // Os `$(function)` do jQuery rodam no `ready`; um tique garante que terminaram.
    await new Promise((resolve) => setTimeout(resolve, 0));

    return { window: win, run, close: () => win.close() };
}
