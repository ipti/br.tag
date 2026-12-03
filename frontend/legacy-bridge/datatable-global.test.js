import $ from 'jquery';
import { afterEach, beforeAll, describe, expect, it } from 'vitest';
import { loadPlugins } from '../components/testing/plugins.js';
import { LEGACY_GLOBALS } from './install.js';

// R4-FRONT-01: o `initDatatable` global (o do antigo js/datatables/init.js) que os módulos legados e o `afterAjaxUpdate`
// do `DataTableGridView` chamam. Ele vem da ponte e inicializa as `.js-tag-table` pelo componente.

beforeAll(() => {
    loadPlugins();
});

afterEach(() => {
    document.body.replaceChildren();
});

/**
 * Uma tabela `.js-tag-table` com duas colunas e uma linha, dentro do `body`.
 *
 * @returns {HTMLTableElement}
 */
function addTable() {
    const table = document.createElement('table');
    table.className = 'js-tag-table';
    const head = table.createTHead().insertRow();
    head.appendChild(document.createElement('th'));
    head.appendChild(document.createElement('th'));
    const row = table.createTBody().insertRow();
    row.insertCell();
    row.insertCell();
    document.body.appendChild(table);

    return table;
}

describe('legacy-bridge: initDatatable', () => {
    it('é um dos globais da ponte, com o nome do legado', () => {
        expect(typeof LEGACY_GLOBALS.initDatatable).toBe('function');
    });

    it('inicializa as .js-tag-table da página', () => {
        const table = addTable();

        LEGACY_GLOBALS.initDatatable();

        expect(table.classList.contains('initialized')).toBe(true);
        expect(document.querySelectorAll('.dataTables_wrapper')).toHaveLength(1);
    });

    it('chamar de novo (o afterAjaxUpdate) só inicializa a tabela nova, sem repetir a casca da busca', () => {
        // O layout carrega o datatablesptbr.js; é dele que o componente deduz a pasta de imagens do tema
        const script = document.createElement('script');
        script.setAttribute('src', '/themes/default/js/datatablesptbr.js');
        document.head.appendChild(script);
        try {
            const first = addTable();
            LEGACY_GLOBALS.initDatatable();
            const second = addTable();

            LEGACY_GLOBALS.initDatatable();

            expect(first.classList.contains('initialized')).toBe(true);
            expect(second.classList.contains('initialized')).toBe(true);
            expect(document.querySelectorAll('.dataTables_wrapper')).toHaveLength(2);
            // Cada tabela decorada uma vez só: o legado repetia o ícone de busca em todas a cada chamada (2 viravam 4)
            const icons = Array.from(document.querySelectorAll('.dataTables_filter label')).map(
                (label) => label.querySelectorAll('img').length,
            );
            expect(icons).toEqual([1, 1]);
        } finally {
            script.remove();
        }
    });

    it('sem o DataTables na página (layouts reports e enrollmentonline), não faz nada e não lança', () => {
        const saved = $.fn.DataTable;
        // @ts-expect-error simula a página sem o plugin
        delete $.fn.DataTable;
        try {
            const table = addTable();

            expect(() => LEGACY_GLOBALS.initDatatable()).not.toThrow();
            expect(table.classList.contains('initialized')).toBe(false);
        } finally {
            $.fn.DataTable = saved;
        }
    });
});
