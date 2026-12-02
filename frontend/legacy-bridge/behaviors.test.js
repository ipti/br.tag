import $ from 'jquery';
import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest';
import {
    installLayoutBehaviors,
    installMenuToggle,
    installModalDefaults,
    installSchoolSelector,
    installSelect2Defaults,
} from './behaviors.js';
import { setBody } from './testing/dom.js';
import { createLegacyWindow, stubPlugins } from './testing/legacy-window.js';

// Os comportamentos de layout da ponte (menu, tooltips, tabelas com seleção, tabela ordenável, select2 padrão, seletor de
// escola e botão do menu) são comparados com os do `common.js` REAL, rodando os dois sobre o mesmo HTML e as mesmas ações.

const FIXTURE = `
<div class="modal" id="m1"></div>
<div id="menu">
  <div class="hasSubmenu" id="hs"><div class="collapse" id="col"></div></div>
</div>
<ul>
  <li class="submenu" id="sub"><a href="#" id="sa">Um</a><a href="#">Dois</a><ul id="subul"></ul></li>
  <li class="submenu" id="sub2"><a href="#">Tres</a><ul></ul></li>
</ul>
<span data-toggle="tooltip" title="t">t</span>
<span data-toggle="popover" data-content="p">p</span>
<a data-toggle="print" id="imprimir" href="#">imprimir</a>
<table class="checkboxs">
  <thead><tr><th><span><input type="checkbox" id="todos"></span></th><th>n</th></tr></thead>
  <tbody>
    <tr class="selectable" id="r1"><td id="td1"><span id="sp1"><input type="checkbox" id="ck1"></span></td><td id="x1">um</td></tr>
    <tr class="selectable" id="r2"><td id="td2"><span><input type="checkbox" id="ck2"></span></td><td id="x2">dois</td></tr>
    <tr class="selectable" id="r3"><td><div id="dv3"><input type="checkbox" id="ck3"></div></td><td id="x3">tres</td></tr>
  </tbody>
</table>
<div class="checkboxs_actions" id="acoes" style="display: none"></div>
<table class="radioboxs">
  <tbody>
    <tr class="selectable" id="q1"><td id="u1"><input type="radio" name="g" id="rd1"></td></tr>
    <tr class="selectable" id="q2"><td id="u2"><input type="radio" name="g" id="rd2"></td></tr>
  </tbody>
</table>
<table class="js-table-sortable" id="ordena">
  <tbody><tr><td><i class="js-sortable-handle">::</i></td><td>a</td><td>b</td></tr><tr><td>c</td><td>d</td><td>e</td></tr></tbody>
</table>
<form class="school" id="formEscola"><select id2="school" id="escola"><option>1</option></select></form>
<div id="content"></div>
<button id="button-menu" type="button">menu</button>
<select id="s-off" class="select-search-off"></select>
<select id="s-on" class="select-search-on"></select>
<select id="s-school" class="select-schools"></select>
<select id="s-comp" class="select-ComplementaryAT"></select>
<select id="s-disc" class="select-disciplines"></select>
<select id="s-esc" class="select-school"></select>
<select id="s-dois" class="select-search-off select-school"></select>
<div id="s2id_fabricado" class="select-search-off select-search-on select-school"></div>
`;

/** @typedef {Array<unknown[]>} CallLog */

/**
 * Plugins que só registram a chamada (o que o `common.js` e a ponte pedem a eles).
 *
 * @param {CallLog} log
 * @returns {Record<string, (this: JQuery, ...args: any[]) => unknown>}
 */
function recorders(log) {
    /** @param {string} name */
    const record = (name) =>
        /** @type {(this: JQuery, ...args: any[]) => unknown} */ (
            function (...args) {
                const origin = /** @type {any} */ (this);
                log.push([
                    name,
                    String(origin.selector || origin.prevObject?.selector),
                    args[0],
                    Array.from(this, (element) => element.id),
                ]);
                return this;
            }
        );

    return {
        modal: record('modal'),
        tooltip: record('tooltip'),
        popover: record('popover'),
        select2: record('select2'),
        sortable: record('sortable'),
    };
}

/** @type {Awaited<ReturnType<typeof createLegacyWindow>>} */
let legacy;
/** @type {CallLog} */
const legacyLog = [];
/** @type {CallLog} */
const bridgeLog = [];

beforeAll(async () => {
    legacy = await createLegacyWindow({ html: FIXTURE, plugins: recorders(legacyLog) });

    setBody(document, FIXTURE);
    stubPlugins($, recorders(bridgeLog));
    // A mesma ordem do carregamento: o que o common.js faz ao carregar, depois o que faz no `ready`.
    installModalDefaults();
    installMenuToggle();
    installLayoutBehaviors();
    installSelect2Defaults();
    installSchoolSelector();
});

afterAll(() => {
    legacy.close();
});

/**
 * @param {Document} doc
 * @returns {{ html: string, checked: boolean[], display: string }}
 */
function snapshot(doc) {
    return {
        html: doc.body.innerHTML,
        checked: Array.from(doc.querySelectorAll('input'), (input) => input.checked),
        display: /** @type {HTMLElement} */ (doc.getElementById('acoes')).style.display,
    };
}

/**
 * @param {Document} doc
 * @param {string} id
 * @returns {void}
 */
function click(doc, id) {
    /** @type {HTMLElement} */ (doc.getElementById(id)).click();
}

describe('legacy-bridge/behaviors: a carga e o ready chamam os plugins como o common.js', () => {
    it('as chamadas aos plugins (modal, tooltip, popover, select2) são as mesmas, na mesma ordem', () => {
        // O legado repete `.select-schools` no seletor; o preset usa a lista sem a repetição (o conjunto é o mesmo).
        // As funções (callbacks do sortable) são de cada lado: contam como "função".
        /** @param {CallLog} log */
        const dedupe = (log) =>
            log.map(([name, selector, ...rest]) => [
                name,
                [...new Set(String(selector).split(', '))].join(', '),
                ...rest.map((value) =>
                    JSON.parse(JSON.stringify(value ?? null, (_key, v) => (typeof v === 'function' ? 'fn' : v))),
                ),
            ]);

        expect(dedupe(bridgeLog)).toEqual(dedupe(legacyLog));
        expect(bridgeLog.map((call) => call[0])).toEqual([
            'modal',
            'tooltip',
            'popover',
            'sortable',
            'select2',
            'select2',
            'select2',
            'select2',
            'select2',
        ]);
    });

    it('os modais são estáticos, sem teclado e fechados', () => {
        expect(bridgeLog[0]).toEqual(['modal', '.modal', { backdrop: 'static', show: false, keyboard: false }, ['m1']]);
    });

    it('o select2 fica de fora do container div#s2id_*, e o campo com dois presets passa pelos dois, como no legado', () => {
        const select2 = bridgeLog.filter((call) => call[0] === 'select2');

        for (const call of select2) {
            expect(/** @type {string[]} */ (call[3]), String(call[1])).not.toContain('s2id_fabricado');
        }
        const withBoth = select2.filter((call) => /** @type {string[]} */ (call[3]).includes('s-dois'));
        expect(withBoth.map((call) => call[1])).toEqual(['.select-search-off', '.select-school']);
    });

    it('os seletores e as opções são os do common.js, nas cinco chamadas', () => {
        expect(bridgeLog.filter((call) => call[0] === 'select2').map((call) => [call[1], call[2]])).toEqual([
            ['.select-search-off', { width: 'resolve', minimumResultsForSearch: -1 }],
            ['.select-search-on', { width: 'resolve' }],
            ['.select-schools, .select-ComplementaryAT', { width: 'resolve', maximumSelectionSize: 6 }],
            ['.select-disciplines', { width: 'resolve', maximumSelectionSize: 13 }],
            ['.select-school', { dropdownCssClass: 'school-dropdown' }],
        ]);
    });
});

describe('legacy-bridge/behaviors: o DOM depois de cada ação é igual ao do legado', () => {
    it('o HTML logo após a carga é igual (o menu superior ganha " » " no primeiro link)', () => {
        expect(snapshot(document)).toEqual(snapshot(legacy.window.document));
        expect(document.getElementById('sa')?.innerHTML).toContain('»');
    });

    it('tabela .checkboxs: seleção por linha, por clique direto no input, cabeçalho e barra de ações', () => {
        const steps = ['td1', 'sp1', 'x2', 'td2', 'dv3', 'ck3', 'x1', 'td1', 'ck1', 'x3'];

        for (const id of steps) {
            click(legacy.window.document, id);
            click(document, id);

            expect(snapshot(document), `depois de clicar em #${id}`).toEqual(snapshot(legacy.window.document));
        }
    });

    it('tabela .radioboxs', () => {
        for (const id of ['u1', 'u1', 'u2', 'rd1', 'u2']) {
            click(legacy.window.document, id);
            click(document, id);

            expect(snapshot(document), `depois de clicar em #${id}`).toEqual(snapshot(legacy.window.document));
        }
    });

    it('menu lateral (show/hidden do collapse) e menu superior (hover)', () => {
        for (const [selector, event] of [
            ['#col', 'show'],
            ['#col', 'hidden'],
            ['#sub', 'mouseenter'],
            ['#sub', 'mouseleave'],
            ['#sub2', 'mouseenter'],
        ]) {
            legacy.window.jQuery(selector).trigger(event);
            $(selector).trigger(event);

            expect(snapshot(document), `${event} em ${selector}`).toEqual(snapshot(legacy.window.document));
        }
        // O defeito do legado ("." em ".submenu-show") fica: depois de sair, a lista tem as duas classes.
        expect(document.getElementById('subul')?.className).toBe('submenu-show submenu-hide');
    });

    it('botão do menu: alterna a margem do #content e o isOpen', () => {
        for (let times = 0; times < 3; times++) {
            click(legacy.window.document, 'button-menu');
            click(document, 'button-menu');

            expect(window.isOpen).toBe(legacy.window.isOpen);
            expect(snapshot(document)).toEqual(snapshot(legacy.window.document));
        }
        // Tela de 0px no jsdom (≤ 425): começa fechado; o 1º clique abre, o 2º fecha e o 3º abre de novo.
        expect(document.getElementById('content')?.style.margin).toBe('0px 0px 0px 191px');
    });

    it('imprimir chama window.print e cancela o link', () => {
        const legacyPrint = vi.fn();
        const bridgePrint = vi.fn();
        legacy.window.print = legacyPrint;
        window.print = bridgePrint;

        const legacyEvent = new legacy.window.MouseEvent('click', { bubbles: true, cancelable: true });
        const bridgeEvent = new MouseEvent('click', { bubbles: true, cancelable: true });
        legacy.window.document.getElementById('imprimir')?.dispatchEvent(legacyEvent);
        document.getElementById('imprimir')?.dispatchEvent(bridgeEvent);

        expect(bridgePrint).toHaveBeenCalledTimes(1);
        expect(legacyPrint).toHaveBeenCalledTimes(1);
        expect(bridgeEvent.defaultPrevented).toBe(true);
        expect(legacyEvent.defaultPrevented).toBe(true);
    });

    it('seletor de escola: trocar o valor envia o formulário .school', () => {
        let legacySubmits = 0;
        let bridgeSubmits = 0;
        legacy.window.jQuery('.school').on('submit', (/** @type {Event} */ e) => {
            e.preventDefault();
            legacySubmits++;
        });
        $('.school').on('submit', (e) => {
            e.preventDefault();
            bridgeSubmits++;
        });

        legacy.window.jQuery('[id2="school"]').trigger('change');
        $('[id2="school"]').trigger('change');

        expect([bridgeSubmits, legacySubmits]).toEqual([1, 1]);
    });
});

describe('legacy-bridge/behaviors: tabela ordenável (.js-table-sortable)', () => {
    /**
     * @param {CallLog} log
     * @returns {any} as opções que o plugin recebeu
     */
    function sortableOptions(log) {
        return log.find((call) => call[0] === 'sortable')?.[2];
    }

    it('recebe as mesmas opções (placeholder, itens, alça)', () => {
        const legacyOptions = sortableOptions(legacyLog);
        const bridgeOptions = sortableOptions(bridgeLog);

        for (const key of ['placeholder', 'items', 'handle', 'forcePlaceholderSize']) {
            expect(bridgeOptions[key], key).toBe(legacyOptions[key]);
        }
        expect(Object.keys(bridgeOptions).sort()).toEqual(Object.keys(legacyOptions).sort());
    });

    it('helper fixa a largura das células, start monta o placeholder com o colspan e stop religa a rolagem', () => {
        const legacyOptions = sortableOptions(legacyLog);
        const bridgeOptions = sortableOptions(bridgeLog);
        const legacyScroller = { disable: vi.fn(), enable: vi.fn() };
        const bridgeScroller = { disable: vi.fn(), enable: vi.fn() };
        legacy.window.mainYScroller = legacyScroller;
        window.mainYScroller = bridgeScroller;

        /**
         * @param {any} options
         * @param {Document} doc
         * @param {any} jq
         * @returns {{ widths: string[], placeholder: string }}
         */
        const run = (options, doc, jq) => {
            const table = /** @type {HTMLElement} */ (doc.getElementById('ordena'));
            const row = jq(table).find('tbody tr').first();
            const ui = options.helper({}, row);
            const placeholder = jq('<tr></tr>');
            options.start.call(table, {}, { placeholder });
            options.stop();

            return {
                widths: Array.from(ui.children(), (/** @type {HTMLElement} */ cell) => cell.style.width),
                placeholder: placeholder.html(),
            };
        };

        const expected = run(legacyOptions, legacy.window.document, legacy.window.jQuery);
        const actual = run(bridgeOptions, document, $);

        expect(actual).toEqual(expected);
        expect(actual.placeholder).toBe('<td colspan="3">&nbsp;</td>');
        expect(bridgeScroller.disable).toHaveBeenCalledTimes(1);
        expect(bridgeScroller.enable).toHaveBeenCalledTimes(1);
        expect(legacyScroller.disable).toHaveBeenCalledTimes(1);
    });

    it('sem o mainYScroller (que nada define hoje) não lança', () => {
        const bridgeOptions = sortableOptions(bridgeLog);
        window.mainYScroller = undefined;

        expect(() => {
            bridgeOptions.start.call(document.getElementById('ordena'), {}, { placeholder: $('<tr></tr>') });
            bridgeOptions.stop();
        }).not.toThrow();
    });
});
