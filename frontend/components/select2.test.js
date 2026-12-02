import $ from 'jquery';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import commonSource from '../legacy-bridge/testing/legacy/common.legacy.txt?raw';
import { DEFAULT_SELECT2_MAJOR, SELECT2_PRESETS, buildSelect2Options, initSelect2 } from './select2.js';
import { loadPlugins } from './testing/plugins.js';

beforeAll(() => {
    loadPlugins();
});

afterEach(() => {
    vi.restoreAllMocks();
    document.body.innerHTML = '';
});

/**
 * Um `<select>` com duas opções dentro do `body`.
 *
 * @param {string} className
 * @returns {HTMLSelectElement}
 */
function selectWith(className) {
    const select = document.createElement('select');
    select.className = className;
    select.innerHTML = '<option value="1">Um</option><option value="2">Dois</option>';
    document.body.appendChild(select);

    return select;
}

describe('components/select2.js: presets', () => {
    it('os presets reproduzem os seletores e as opções do bloco select2 do common.js (executado de verdade)', async () => {
        /** @type {Array<{ selector: string, options: unknown, ids: string[] }>} */
        const calls = [];
        // Um container como o que o select2 cria (`div#s2id_*`, com a classe do select): o legado precisa recusá-lo.
        document.body.innerHTML =
            '<select id="alvo" class="select-search-off select-search-on select-schools select-disciplines select-school"></select>' +
            '<div id="s2id_alvo" class="select-search-off select-search-on select-schools select-disciplines select-school"></div>';
        /**
         * O legado faz `$(seletor).not('div[id^="s2id_"]').select2(...)`: o jQuery 1.12 não copia `.selector` para o
         * resultado do `.not()`, então o seletor original está em `prevObject`.
         *
         * @this {any}
         * @param {any} options
         * @returns {any}
         */
        const record = function (options) {
            calls.push({
                selector: String(this.prevObject?.selector ?? this.selector),
                options,
                ids: Array.from(/** @type {ArrayLike<Element>} */ (this), (element) => element.id),
            });

            return this;
        };
        vi.spyOn($.fn, 'select2').mockImplementation(record);

        // `common.js` é um script clássico que usa plugins do Bootstrap 2 (a primeira linha é `$(".modal").modal(...)`), que
        // o jsdom não carrega aqui: stubs mínimos deixam o script chegar até o bloco do select2, que roda dentro de
        // `$(document).ready`.
        const bootstrapStub = /** @type {any} */ (
            /** @this {unknown} */
            function () {
                return this;
            }
        );
        const stubbed = ['modal', 'tooltip', 'popover', 'collapse', 'dropdown', 'tab'];
        const jqueryFn = /** @type {Record<string, unknown>} */ (/** @type {unknown} */ ($.fn));
        const saved = Object.fromEntries(stubbed.map((name) => [name, jqueryFn[name]]));
        for (const name of stubbed) {
            jqueryFn[name] = bootstrapStub;
        }
        try {
            window.eval(commonSource);
            await new Promise((resolve) => setTimeout(resolve, 20));
        } finally {
            Object.assign(jqueryFn, saved);
        }

        // O legado filtra com `.not('div[id^="s2id_"]')`: em nenhuma das 5 chamadas entra o container, só o <select>.
        const legacy = calls;
        expect(legacy.length).toBe(5);
        for (const call of legacy) {
            expect(call.ids, `a chamada ${call.selector} recebeu o container s2id_`).toEqual(['alvo']);
        }

        const byFirstClass = new Map(legacy.map((call) => [call.selector.split(',')[0].trim(), call]));
        for (const [name, definition] of Object.entries(SELECT2_PRESETS)) {
            const first = definition.selector.split(',')[0].trim();
            const old = byFirstClass.get(first);
            expect(old, `o common.js não tem o seletor ${first}`).toBeDefined();

            // Compara os seletores sem a repetição que o legado tem (`.select-schools` aparece duas vezes).
            const normalize = (/** @type {string} */ value) =>
                [...new Set(value.split(',').map((s) => s.trim()))].sort();
            expect(normalize(definition.selector)).toEqual(normalize(String(old?.selector)));

            expect(buildSelect2Options(/** @type {keyof typeof SELECT2_PRESETS} */ (name)), name).toEqual(old?.options);
        }
    });

    it('os valores do preset, um a um, são os do Contexto do card', () => {
        expect(buildSelect2Options('searchOff')).toEqual({ width: 'resolve', minimumResultsForSearch: -1 });
        expect(buildSelect2Options('searchOn')).toEqual({ width: 'resolve' });
        expect(buildSelect2Options('schools')).toEqual({ width: 'resolve', maximumSelectionSize: 6 });
        expect(buildSelect2Options('disciplines')).toEqual({ width: 'resolve', maximumSelectionSize: 13 });
        expect(buildSelect2Options('school')).toEqual({ dropdownCssClass: 'school-dropdown' });
    });

    it('o nome da opção de seleção máxima depende da versão do plugin (3 usa Size, 4 usa Length)', () => {
        expect(DEFAULT_SELECT2_MAJOR).toBe(3);
        expect(buildSelect2Options('schools', 4)).toEqual({ width: 'resolve', maximumSelectionLength: 6 });
        expect(buildSelect2Options('disciplines', 4)).toEqual({ width: 'resolve', maximumSelectionLength: 13 });
        // Presets sem seleção máxima são iguais nas duas versões.
        expect(buildSelect2Options('searchOff', 4)).toEqual(buildSelect2Options('searchOff', 3));
    });

    it('buildSelect2Options devolve uma cópia: alterar o resultado não altera o preset', () => {
        const options = buildSelect2Options('schools');
        options.width = 'alterado';

        expect(buildSelect2Options('schools').width).toBe('resolve');
    });
});

describe('components/select2.js: initSelect2 com o plugin real', () => {
    it('inicializa o select2 e cria o container', () => {
        const select = selectWith('select-search-on');

        expect(initSelect2(select, 'searchOn')).toBe(true);

        expect($('div[id^="s2id_"]').length).toBe(1);
        expect($(select).data('select2')).toBeDefined();
    });

    it('passa ao plugin exatamente as opções do preset', () => {
        const spy = vi.spyOn($.fn, 'select2');
        const select = selectWith('select-disciplines');

        initSelect2(select, 'disciplines');

        expect(spy).toHaveBeenCalledTimes(1);
        expect(spy).toHaveBeenCalledWith({ width: 'resolve', maximumSelectionSize: 13 });
    });

    it('chamar duas vezes no mesmo elemento não duplica o plugin', () => {
        const spy = vi.spyOn($.fn, 'select2');
        const select = selectWith('select-search-on');

        expect(initSelect2(select, 'searchOn')).toBe(true);
        expect(initSelect2(select, 'searchOn')).toBe(false);
        expect(initSelect2(select, 'searchOff')).toBe(false);

        expect(spy).toHaveBeenCalledTimes(1);
        expect($('div[id^="s2id_"]').length).toBe(1);
    });

    it('ignora o container div#s2id_* que o select2 criou com as mesmas classes (não lança)', () => {
        const select = selectWith('select-search-on');
        initSelect2(select, 'searchOn');
        const container = /** @type {HTMLElement} */ (document.querySelector('div[id^="s2id_"]'));
        // O select2 3 copia a classe do <select> para o container: o seletor de classe pega os dois.
        container.classList.add('select-search-on');

        expect(document.querySelectorAll('.select-search-on').length).toBeGreaterThan(1);
        expect(() => initSelect2(container, 'searchOn')).not.toThrow();
        expect(initSelect2(container, 'searchOn')).toBe(false);
    });

    it('não chama o plugin num div#s2id_* que ainda não tem dados do select2 (só a checagem pelo id o recusa)', () => {
        // O container real já traz dados do plugin; este, fabricado, não: é o caso do `.not('div[id^="s2id_"]')` do legado.
        const spy = vi.spyOn($.fn, 'select2');
        const fake = document.createElement('div');
        fake.id = 's2id_campo';
        fake.className = 'select-search-on';
        document.body.appendChild(fake);

        expect(initSelect2(fake, 'searchOn')).toBe(false);
        expect(spy).not.toHaveBeenCalled();
    });

    it('não confunde um <select> com a classe select2-container com o container do plugin', () => {
        // Várias views põem `.select2-container` no próprio <select>: ele precisa ser inicializado.
        const select = selectWith('select-search-on select2-container');

        expect(initSelect2(select, 'searchOn')).toBe(true);
    });

    it('avisa com uma mensagem clara quando o select2 não está na página', () => {
        const saved = $.fn.select2;
        // @ts-expect-error simula a página sem o plugin
        delete $.fn.select2;
        try {
            expect(() => initSelect2(selectWith('x'), 'searchOn')).toThrow(/select2 não está na página/);
        } finally {
            $.fn.select2 = saved;
        }
    });
});
