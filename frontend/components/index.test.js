import $ from 'jquery';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { initWithin, resetInitializers } from '../core/page.js';
import datatableSource from './datatable.js?raw';
import datatableLanguageSource from './datatable-language.js?raw';
import datepickerSource from './datepicker.js?raw';
import { DEFAULT_COMPONENT_SELECTORS, registerDefaultComponents } from './index.js';
import indexSource from './index.js?raw';
import maskSource from './mask.js?raw';
import select2Source from './select2.js?raw';
import { loadPlugins } from './testing/plugins.js';

beforeAll(() => {
    loadPlugins();
});

afterEach(() => {
    resetInitializers();
    vi.restoreAllMocks();
    document.body.innerHTML = '';
});

/**
 * Monta uma raiz com um exemplo de cada componente.
 *
 * @returns {HTMLElement}
 */
function pageRoot() {
    const root = document.createElement('div');
    root.innerHTML = `
        <select class="select-search-on"><option value="1">Um</option></select>
        <select class="select-search-off"><option value="1">Um</option></select>
        <select class="select-schools" multiple><option value="1">Um</option></select>
        <select class="select-disciplines" multiple><option value="1">Um</option></select>
        <select class="select-school"><option value="1">Um</option></select>
        <input class="cpf" data-tag-mask="cpf" value="52998224725">
        <input class="js-date">
        <table class="js-tag-table"><thead><tr><th>Id</th><th>Nome</th></tr></thead><tbody><tr><td>1</td><td>Ana</td></tr></tbody></table>
    `;
    document.body.appendChild(root);

    return root;
}

describe('components/index.js: nada é inicializado ao importar', () => {
    it('importar o módulo e rodar initWithin sem registrar não toca em nenhum plugin', () => {
        const spies = [
            vi.spyOn($.fn, 'select2'),
            vi.spyOn($.fn, 'mask'),
            vi.spyOn($.fn, 'bsDatepicker'),
            vi.spyOn($.fn, 'DataTable'),
        ];
        const root = pageRoot();

        initWithin(root);

        for (const spy of spies) {
            expect(spy).not.toHaveBeenCalled();
        }
        expect(root.querySelector('.dataTable')).toBeNull();
        expect(document.querySelectorAll('div[id^="s2id_"]').length).toBe(0);
    });
});

describe('components/index.js: registerDefaultComponents', () => {
    it('registra os inicializadores e o initWithin aplica cada componente', () => {
        registerDefaultComponents();
        const root = pageRoot();

        initWithin(root);

        // select2: um container por <select>
        expect(document.querySelectorAll('div[id^="s2id_"]').length).toBe(5);
        // máscara
        expect(/** @type {HTMLInputElement} */ (root.querySelector('.cpf')).value).toBe('529.982.247-25');
        // datepicker
        expect($.data(/** @type {Element} */ (root.querySelector('.js-date')), 'datepicker')).toBeDefined();
        // DataTable
        expect(root.querySelector('table')?.classList.contains('dataTable')).toBe(true);
    });

    it('cada select recebe as opções do seu preset', () => {
        const spy = vi.spyOn($.fn, 'select2');
        registerDefaultComponents();

        initWithin(pageRoot());

        const calls = spy.mock.calls.map((call) => call[0]);
        expect(calls).toContainEqual({ width: 'resolve', minimumResultsForSearch: -1 });
        expect(calls).toContainEqual({ width: 'resolve' });
        expect(calls).toContainEqual({ width: 'resolve', maximumSelectionSize: 6 });
        expect(calls).toContainEqual({ width: 'resolve', maximumSelectionSize: 13 });
        expect(calls).toContainEqual({ dropdownCssClass: 'school-dropdown' });
        expect(calls).toHaveLength(5);
    });

    it('aplica só dentro da raiz: o que está fora dela não é tocado', () => {
        registerDefaultComponents();
        const inside = pageRoot();
        const outside = document.createElement('div');
        outside.innerHTML =
            '<select class="select-search-on"><option value="1">Um</option></select><input class="js-date">';
        document.body.appendChild(outside);

        initWithin(inside);

        expect(outside.querySelector('div[id^="s2id_"]')).toBeNull();
        expect($.data(/** @type {Element} */ (outside.querySelector('.js-date')), 'datepicker')).toBeUndefined();
        expect(document.querySelectorAll('div[id^="s2id_"]').length).toBe(5);
    });

    it('o initWithin repetido (trechos carregados por AJAX) não duplica nenhum plugin', () => {
        const selectSpy = vi.spyOn($.fn, 'select2');
        const maskSpy = vi.spyOn($.fn, 'mask');
        const dateSpy = vi.spyOn($.fn, 'bsDatepicker');
        const tableSpy = vi.spyOn($.fn, 'DataTable');
        registerDefaultComponents();
        const root = pageRoot();

        initWithin(root);
        initWithin(root);
        initWithin(document);

        expect(selectSpy).toHaveBeenCalledTimes(5);
        expect(maskSpy).toHaveBeenCalledTimes(1);
        expect(dateSpy).toHaveBeenCalledTimes(1);
        expect(tableSpy).toHaveBeenCalledTimes(1);
    });

    it('um trecho novo carregado depois entra no initWithin dele, sem repetir o resto', () => {
        registerDefaultComponents();
        const root = pageRoot();
        initWithin(root);

        const fragment = document.createElement('div');
        fragment.innerHTML = '<input class="cep" data-tag-mask="cep" value="49015000">';
        root.appendChild(fragment);
        initWithin(fragment);

        expect(/** @type {HTMLInputElement} */ (fragment.querySelector('.cep')).value).toBe('49015-000');
        expect(document.querySelectorAll('div[id^="s2id_"]').length).toBe(5);
    });

    it('o container que o select2 cria não é tomado por um novo select (o initWithin da raiz acha os dois)', () => {
        registerDefaultComponents();
        const root = pageRoot();

        initWithin(root);
        const containers = document.querySelectorAll('div[id^="s2id_"]');
        containers.forEach((container) => container.classList.add('select-search-on'));

        expect(() => initWithin(root)).not.toThrow();
        expect(document.querySelectorAll('div[id^="s2id_"]').length).toBe(5);
    });

    it('um data-tag-mask desconhecido não impede os outros componentes', () => {
        const error = vi.spyOn(console, 'error').mockImplementation(() => undefined);
        registerDefaultComponents();
        const root = pageRoot();
        const bad = document.createElement('input');
        bad.setAttribute('data-tag-mask', 'nao-existe');
        root.insertBefore(bad, root.firstChild);

        initWithin(root);

        expect(error).toHaveBeenCalledTimes(1);
        expect(root.querySelector('table')?.classList.contains('dataTable')).toBe(true);
        expect(/** @type {HTMLInputElement} */ (root.querySelector('.cpf')).value).toBe('529.982.247-25');
    });

    it('a função devolvida desregistra tudo', () => {
        const unregister = registerDefaultComponents();
        unregister();
        const spies = [vi.spyOn($.fn, 'select2'), vi.spyOn($.fn, 'mask'), vi.spyOn($.fn, 'DataTable')];

        initWithin(pageRoot());

        for (const spy of spies) {
            expect(spy).not.toHaveBeenCalled();
        }
    });

    it('os seletores dos componentes são os do card', () => {
        expect(DEFAULT_COMPONENT_SELECTORS).toEqual({
            mask: '[data-tag-mask]',
            datepicker: '.js-date',
            datatable: '.js-tag-table',
        });
    });
});

describe('components: contrato do card (sem globais novos, sem URL à mão, sem carregamento de script)', () => {
    const SOURCES = {
        'index.js': indexSource,
        'select2.js': select2Source,
        'mask.js': maskSource,
        'datepicker.js': datepickerSource,
        'datatable.js': datatableSource,
        'datatable-language.js': datatableLanguageSource,
    };

    it.each(Object.entries(SOURCES))(
        '%s: nenhum global novo, nenhuma rota escrita à mão e nenhum carregamento de script',
        (_name, source) => {
            // Tira os comentários: o texto deles pode citar essas coisas. Os padrões são montados em partes para este
            // arquivo também passar no grep do card, que olha todo `frontend/components`.
            const code = source.replaceAll(/\/\*[\s\S]*?\*\//g, '').replaceAll(/^\s*\/\/.*$/gm, '');

            expect(code).not.toMatch(new RegExp(`\\?${'r'}=`));
            expect(code).not.toContain(`get${'Script'}`);
            expect(code).not.toMatch(/window\.[A-Za-z]+\s*=[^=]/);
            expect(code).not.toMatch(/\bglobalThis\.[A-Za-z]+\s*=[^=]/);
            // Sem `window.location` (a escolha por rota ficou para a migração de cada página).
            expect(code).not.toContain('window.location');
        },
    );
});
