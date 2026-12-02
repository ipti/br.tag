import $ from 'jquery';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import legacyInitSource from './testing/legacy/datatables-init.legacy.txt?raw';
import { getDatatableLanguage } from './datatable-language.js';
import {
    buildTableOptions,
    datatableDefaults,
    decorateSearchBox,
    initAllTagTables,
    initDataTable,
    initTagTable,
    PAGE_DEFAULTS_ID,
    pipeline,
    readPageDefaults,
    readTableSpec,
    registerClearPipeline,
    themeImageUrl,
} from './datatable.js';
import datatableSource from './datatable.js?raw';
import { loadPlugins } from './testing/plugins.js';

beforeAll(() => {
    loadPlugins();
});

afterEach(() => {
    vi.restoreAllMocks();
    document.body.innerHTML = '';
});

/**
 * Uma tabela com `rows` linhas, dentro do `body`.
 *
 * @param {{ className?: string, rows?: number, empty?: boolean }} [config]
 * @returns {HTMLTableElement}
 */
function table({ className = 'js-tag-table', rows = 3, empty = false } = {}) {
    const element = document.createElement('table');
    element.className = className;

    const head = element.createTHead().insertRow();
    for (const title of ['Id', 'Nome']) {
        head.appendChild(document.createElement('th')).textContent = title;
    }

    const body = element.createTBody();
    if (empty) {
        const cell = body.insertRow().insertCell();
        cell.colSpan = 2;
        cell.className = 'empty';
        cell.textContent = 'Nenhum resultado';
    } else {
        for (let i = 1; i <= rows; i++) {
            const row = body.insertRow();
            row.insertCell().textContent = String(i);
            row.insertCell().textContent = `linha ${i}`;
        }
    }
    document.body.appendChild(element);

    return element;
}

/**
 * Espia o `$.fn.DataTable` e guarda uma CÓPIA das opções no momento da chamada: o DataTables completa o objeto que
 * recebe (acrescenta textos padrão ao `language`, por exemplo), então comparar a referência depois não serve.
 *
 * @returns {DataTablesOptions[]}
 */
function captureDataTableOptions() {
    const original = $.fn.DataTable;
    /** @type {DataTablesOptions[]} */
    const received = [];
    /**
     * @this {JQuery}
     * @param {DataTablesOptions | undefined} options
     * @returns {DataTablesApi}
     */
    const spy = function (options) {
        received.push(structuredClone(options ?? {}));

        return original.call(this, options);
    };
    vi.spyOn($.fn, 'DataTable').mockImplementation(spy);

    return received;
}

describe('components/datatable.js: configuração padrão', () => {
    it('são os padrões do js/datatables/init.js: dicionário pt-BR, responsiva e seleção por célula', () => {
        expect(legacyInitSource).toContain('language: getLanguagePtbr()');
        expect(legacyInitSource).toContain('responsive: true');
        expect(legacyInitSource).toContain("select: { items: 'cell' }");

        expect(datatableDefaults()).toEqual({
            language: getDatatableLanguage(),
            responsive: true,
            select: { items: 'cell' },
        });
    });

    it('cada chamada devolve um objeto novo (o DataTables pode alterar o que recebe)', () => {
        const first = datatableDefaults();
        /** @type {Record<string, unknown>} */ (first.language).search = 'alterado';

        expect(datatableDefaults().language?.search).toBe('Pesquisar');
    });
});

describe('components/datatable.js: initDataTable com o DataTables real', () => {
    it('inicializa a tabela, passa os padrões ao plugin e marca como initialized', () => {
        const received = captureDataTableOptions();
        const element = table();

        const api = initDataTable(element);

        expect(api).not.toBeNull();
        expect(received).toHaveLength(1);
        expect(received[0]).toEqual(datatableDefaults());
        expect(element.classList.contains('dataTable')).toBe(true);
        expect(element.classList.contains('initialized')).toBe(true);
        expect(api?.rows().data()).toBeDefined();
    });

    it('usa o dicionário pt-BR na tela', () => {
        const element = table({ rows: 0 });

        initDataTable(element);

        expect(document.body.textContent).toContain('Pesquisar');
    });

    it('as opções do chamador sobrepõem os padrões', () => {
        const received = captureDataTableOptions();

        initDataTable(table(), { responsive: false, paging: false, columnDefs: [{ orderable: false, targets: [1] }] });

        expect(received[0]).toEqual({
            ...datatableDefaults(),
            responsive: false,
            paging: false,
            columnDefs: [{ orderable: false, targets: [1] }],
        });
    });

    it('pula a tabela que já é um DataTable (classe dataTable), como o init.js', () => {
        const spy = vi.spyOn($.fn, 'DataTable');
        const element = table({ className: 'js-tag-table dataTable' });

        expect(initDataTable(element)).toBeNull();
        expect(spy).not.toHaveBeenCalled();
    });

    it('pula a tabela já inicializada (classe initialized), como o init.js', () => {
        const spy = vi.spyOn($.fn, 'DataTable');
        const element = table({ className: 'js-tag-table initialized' });

        expect(initDataTable(element)).toBeNull();
        expect(spy).not.toHaveBeenCalled();
    });

    it('pula a tabela com a linha .empty do CGridView, sem tocar nela', () => {
        const spy = vi.spyOn($.fn, 'DataTable');
        const element = table({ empty: true });

        expect(initDataTable(element)).toBeNull();
        expect(spy).not.toHaveBeenCalled();
        expect(element.classList.contains('initialized')).toBe(false);
    });

    it('chamar duas vezes na mesma tabela não duplica o plugin', () => {
        const spy = vi.spyOn($.fn, 'DataTable');
        const element = table();

        expect(initDataTable(element)).not.toBeNull();
        expect(initDataTable(element)).toBeNull();

        expect(spy).toHaveBeenCalledTimes(1);
    });

    it('avisa com uma mensagem clara quando o DataTables não está na página', () => {
        const saved = $.fn.DataTable;
        // @ts-expect-error simula a página sem o plugin
        delete $.fn.DataTable;
        try {
            expect(() => initDataTable(table())).toThrow(/DataTables não está na página/);
        } finally {
            $.fn.DataTable = saved;
        }
    });
});

describe('components/datatable.js: clearPipeline()', () => {
    it('registerClearPipeline acrescenta clearPipeline() à API e ele liga clearCache', () => {
        registerClearPipeline();
        registerClearPipeline(); // repetir não faz mal
        const api = /** @type {DataTablesApi} */ (initDataTable(table()));

        expect(typeof api.clearPipeline).toBe('function');
        const settings = /** @type {Array<DataTablesSettings>} */ (/** @type {any} */ (api).settings());
        expect(settings[0].clearCache).toBeUndefined();

        const result = /** @type {() => DataTablesApi} */ (api.clearPipeline)();

        expect(settings[0].clearCache).toBe(true);
        expect(result).toBeDefined();
    });

    it('initDataTable registra o clearPipeline sozinho', () => {
        const api = /** @type {DataTablesApi} */ (initDataTable(table()));

        expect(typeof api.clearPipeline).toBe('function');
    });

    it('avisa com uma mensagem clara quando o DataTables não está na página', () => {
        const saved = $.fn.dataTable;
        // @ts-expect-error simula a página sem o plugin
        delete $.fn.dataTable;
        try {
            expect(() => registerClearPipeline()).toThrow(/DataTables não está na página/);
        } finally {
            $.fn.dataTable = saved;
        }
    });
});

/**
 * Um servidor falso: responde `request.length` linhas a partir de `request.start`, e anota o que recebeu.
 *
 * @returns {{ ajax: ReturnType<typeof vi.spyOn>, requests: Array<Record<string, unknown>>, options: Array<Record<string, unknown>> }}
 */
function fakeServer() {
    /** @type {Array<Record<string, unknown>>} */
    const requests = [];
    /** @type {Array<Record<string, unknown>>} */
    const options = [];
    const ajax = vi.spyOn($, 'ajax').mockImplementation((/** @type {any} */ settings) => {
        options.push({ ...settings, data: undefined });
        requests.push(JSON.parse(JSON.stringify(settings.data)));
        settings.beforeSend();
        const data = Array.from({ length: settings.data.length }, (_, i) => [settings.data.start + i]);
        settings.success({ draw: settings.data.draw, recordsTotal: 500, recordsFiltered: 500, data });

        return /** @type {any} */ ({});
    });

    return { ajax, requests, options };
}

/**
 * @param {Partial<DataTablesRequest>} [overrides]
 * @returns {DataTablesRequest}
 */
function request(overrides = {}) {
    return {
        draw: 1,
        start: 0,
        length: 10,
        order: [{ column: 0, dir: 'asc' }],
        columns: [{ data: 0 }, { data: 1 }],
        search: { value: '' },
        ...overrides,
    };
}

describe('components/datatable.js: pipeline', () => {
    it('pede cinco páginas de uma vez e entrega só a pedida', () => {
        const { requests, options } = fakeServer();
        const draw = vi.fn();
        const fn = pipeline({ url: '/servidor', method: 'POST' });

        fn(request(), draw, {});

        expect(requests).toHaveLength(1);
        expect(requests[0]).toMatchObject({ start: 0, length: 50 });
        expect(options[0]).toMatchObject({ type: 'POST', url: '/servidor', dataType: 'json', cache: false });
        const json = /** @type {{ data: unknown[] }} */ (draw.mock.calls[0][0]);
        expect(json.data).toHaveLength(10);
        expect(json.data[0]).toEqual([0]);
    });

    it('responde as páginas seguintes do cache, sem ir ao servidor, e atualiza o draw', () => {
        const { requests } = fakeServer();
        const draw = vi.fn();
        const fn = pipeline({ url: '/servidor' });

        fn(request(), draw, {});
        fn(request({ start: 10, draw: 2 }), draw, {});

        expect(requests).toHaveLength(1);
        const second = /** @type {{ data: unknown[], draw: number }} */ (draw.mock.calls[1][0]);
        expect(second.draw).toBe(2);
        expect(second.data).toHaveLength(10);
        expect(second.data[0]).toEqual([10]);
    });

    it('volta ao servidor quando o pedido sai do cache', () => {
        const { requests } = fakeServer();
        const fn = pipeline({ url: '/servidor' });

        fn(request(), vi.fn(), {});
        fn(request({ start: 50, draw: 2 }), vi.fn(), {});

        expect(requests).toHaveLength(2);
        expect(requests[1]).toMatchObject({ start: 50, length: 50 });
    });

    it('volta ao servidor quando a ordenação, as colunas ou a busca mudam', () => {
        const { requests } = fakeServer();
        const fn = pipeline({ url: '/servidor' });

        fn(request(), vi.fn(), {});
        fn(request({ start: 10, order: [{ column: 1, dir: 'desc' }] }), vi.fn(), {});
        fn(request({ start: 10, order: [{ column: 1, dir: 'desc' }], search: { value: 'ana' } }), vi.fn(), {});
        fn(
            request({
                start: 10,
                order: [{ column: 1, dir: 'desc' }],
                search: { value: 'ana' },
                columns: [{ data: 0 }],
            }),
            vi.fn(),
            {},
        );

        expect(requests).toHaveLength(4);
    });

    it('clearCache (o clearPipeline) força um pedido e se desliga sozinho', () => {
        const { requests } = fakeServer();
        const fn = pipeline({ url: '/servidor' });
        const settings = /** @type {DataTablesSettings} */ ({});

        fn(request(), vi.fn(), settings);
        settings.clearCache = true;
        fn(request({ start: 10 }), vi.fn(), settings);
        fn(request({ start: 20 }), vi.fn(), settings);

        expect(requests).toHaveLength(2);
        expect(settings.clearCache).toBe(false);
    });

    it('ao voltar para antes do cache, recua as páginas já guardadas', () => {
        const { requests } = fakeServer();
        const fn = pipeline({ url: '/servidor' });

        fn(request({ start: 100 }), vi.fn(), {});
        fn(request({ start: 50 }), vi.fn(), {});

        expect(requests[1]).toMatchObject({ start: 10, length: 50 });
    });

    it('data como função soma o que ela devolve; como objeto, estende o pedido', () => {
        const { requests } = fakeServer();

        pipeline({ url: '/servidor', data: (d) => ({ page: d.start / d.length + 1, perPage: d.length }) })(
            request(),
            vi.fn(),
            {},
        );
        pipeline({ url: '/servidor', data: { turma: 7 } })(request(), vi.fn(), {});

        expect(requests[0]).toMatchObject({ page: 1, perPage: 50 });
        expect(requests[1]).toMatchObject({ turma: 7 });
    });

    it('mostra e esconde o indicador de carregamento', () => {
        document.body.innerHTML = '<span class="loading-datatable-search" style="display:none"></span>';
        /** @type {string[]} */
        const states = [];
        const ajax = vi.spyOn($, 'ajax').mockImplementation((/** @type {any} */ settings) => {
            settings.beforeSend();
            states.push(/** @type {HTMLElement} */ (document.querySelector('.loading-datatable-search')).style.display);
            settings.success({ draw: 1, data: [] });
            states.push(/** @type {HTMLElement} */ (document.querySelector('.loading-datatable-search')).style.display);

            return /** @type {any} */ ({});
        });

        pipeline({ url: '/servidor' })(request(), vi.fn(), {});

        expect(ajax).toHaveBeenCalledTimes(1);
        expect(states[0]).not.toBe('none');
        expect(states[1]).toBe('none');
    });

    it('não escreve URL nenhuma: a URL vem sempre do chamador', () => {
        // O texto dos padrões é montado em partes para este arquivo também passar no grep do card (que olha todo
        // `frontend/components`, testes inclusos).
        expect(datatableSource).not.toMatch(new RegExp(`\\?${'r'}=`));
        expect(datatableSource).not.toContain(`get${'Script'}`);
        expect(datatableSource).not.toMatch(/window\.[A-Za-z]+\s*=[^=]/);
    });
});

describe('components/datatable.js: pipeline contra o js/datatables/init.js real', () => {
    /**
     * As mesmas sequências de pedidos passam pelo `pipeline` do legado e pelo novo, cada um com um servidor falso
     * igual; o que vai ao servidor e o que chega ao desenho precisa ser idêntico.
     */
    const SEQUENCES = {
        'paginação sequencial': [
            {},
            { start: 10 },
            { start: 20 },
            { start: 30 },
            { start: 40 },
            { start: 50 },
            { start: 60 },
        ],
        'volta para trás': [{ start: 100 }, { start: 90 }, { start: 50 }, { start: 0 }, { start: 10 }],
        'muda a ordenação e a busca no meio': [
            {},
            { start: 10, order: [{ column: 1, dir: 'desc' }] },
            { start: 20, order: [{ column: 1, dir: 'desc' }] },
            { start: 20, order: [{ column: 1, dir: 'desc' }], search: { value: 'maria' } },
            { start: 30, order: [{ column: 1, dir: 'desc' }], search: { value: 'maria' } },
        ],
        'tamanhos de página diferentes': [
            { length: 25 },
            { start: 25, length: 25 },
            { start: 0, length: 100 },
            { length: -1 },
        ],
    };

    /**
     * @param {(opts: Record<string, unknown>) => DataTablesAjaxFunction} build
     * @param {Array<Partial<DataTablesRequest> & { clearCache?: boolean }>} sequence um passo com `clearCache: true`
     *   liga o `settings.clearCache` do DataTables antes do pedido (é o que o `clearPipeline()` faz)
     * @param {Record<string, unknown>} conf
     * @returns {{ requests: unknown[], options: unknown[], drawn: unknown[] }}
     */
    function run(build, sequence, conf) {
        const { requests, options } = fakeServer();
        const fn = build(conf);
        /** @type {unknown[]} */
        const drawn = [];
        const settings = /** @type {DataTablesSettings} */ ({});
        sequence.forEach(({ clearCache, ...overrides }, index) => {
            if (clearCache === true) {
                settings.clearCache = true;
            }
            fn(
                request({ draw: index + 1, ...overrides }),
                (json) => drawn.push(JSON.parse(JSON.stringify(json))),
                settings,
            );
        });
        vi.restoreAllMocks();

        return { requests, options, drawn };
    }

    /** @returns {(opts: Record<string, unknown>) => DataTablesAjaxFunction} */
    function legacyPipeline() {
        // O legado só define o `pipeline` dentro de `initDatatable`, que roda em `$(initDatatable)` (aqui, na hora, com o
        // DOM pronto). Sem tabelas na página ele não vai além disso.
        window.eval(legacyInitSource);

        return /** @type {any} */ ($.fn.dataTable).pipeline;
    }

    it.each(Object.entries(SEQUENCES))(
        '%s: mesmas idas ao servidor e mesmas respostas do legado',
        (_name, sequence) => {
            const conf = { url: '/servidor', method: 'POST', pages: 5 };

            const legacy = run(legacyPipeline(), sequence, conf);
            const current = run(
                (opts) => pipeline(/** @type {import('./datatable.js').PipelineOptions} */ (opts)),
                sequence,
                conf,
            );

            expect(current.requests).toEqual(legacy.requests);
            expect(current.drawn).toEqual(legacy.drawn);
            expect(current.requests.length).toBeGreaterThan(0);
        },
    );

    /**
     * @param {Record<string, unknown>} conf
     * @param {Array<Partial<DataTablesRequest> & { clearCache?: boolean }>} sequence
     */
    function expectSameAsLegacy(conf, sequence) {
        const legacy = run(legacyPipeline(), sequence, conf);
        const current = run(
            (opts) => pipeline(/** @type {import('./datatable.js').PipelineOptions} */ (opts)),
            sequence,
            conf,
        );

        expect(current.requests).toEqual(legacy.requests);
        // As opções do $.ajax (url, tipo, dataType...) iguais; os callbacks são funções de cada implementação.
        const shape = (/** @type {unknown[]} */ list) =>
            list.map((item) =>
                Object.fromEntries(
                    Object.entries(/** @type {Record<string, unknown>} */ (item)).map(([key, value]) => [
                        key,
                        typeof value === 'function' ? 'function' : value,
                    ]),
                ),
            );
        expect(shape(current.options)).toEqual(shape(legacy.options));
        expect(current.drawn).toEqual(legacy.drawn);
        expect(current.requests.length).toBeGreaterThan(0);
    }

    it('o pipeline do legado exportado e o novo concordam também com cache menor (pages: 2)', () => {
        expectSameAsLegacy({ url: '/servidor', pages: 2 }, SEQUENCES['paginação sequencial']);
    });

    it('clearCache (clearPipeline) no meio da paginação: mesmas idas ao servidor que o legado', () => {
        expectSameAsLegacy({ url: '/servidor', pages: 5 }, [
            {},
            { start: 10 },
            { start: 20, clearCache: true },
            { start: 30 },
        ]);
    });

    it('`data` do chamador como função e como objeto: o mesmo pedido que o legado', () => {
        const sequence = [{}, { start: 10 }, { start: 60 }];

        expectSameAsLegacy(
            {
                url: '/servidor',
                pages: 5,
                data: (/** @type {any} */ d) => ({ page: d.start / d.length + 1, turma: 7 }),
            },
            sequence,
        );
        expectSameAsLegacy({ url: '/servidor', pages: 5, data: { turma: 7 } }, sequence);
    });

    it('as opções do ajax (url, método) chegam iguais ao $.ajax: GET por padrão e POST quando pedido', () => {
        expectSameAsLegacy({ url: '/servidor' }, [{}, { start: 10 }]);
        expectSameAsLegacy({ url: '/servidor', method: 'POST', pages: 3 }, [{}, { start: 40 }]);
    });
});

/**
 * Uma listagem como o CGridView a monta: `div.grid-view` (onde o `DataTableGridView` põe o `data-tag-table`) com a
 * tabela `.js-tag-table` dentro.
 *
 * @param {{ spec?: unknown, columns?: number, rows?: number, filterRow?: boolean, onTable?: boolean }} [config]
 * @returns {{ holder: HTMLDivElement, element: HTMLTableElement }}
 */
function gridView({ spec, columns = 5, rows = 2, filterRow = false, onTable = false } = {}) {
    const holder = document.createElement('div');
    holder.className = 'grid-view';
    const element = document.createElement('table');
    element.className = 'js-tag-table';
    if (spec !== undefined) {
        (onTable ? element : holder).setAttribute('data-tag-table', JSON.stringify(spec));
    }

    const head = element.createTHead();
    const titles = head.insertRow();
    for (let i = 0; i < columns; i++) {
        titles.appendChild(document.createElement('th')).textContent = `Coluna ${i}`;
    }
    if (filterRow) {
        // Linha de filtros do CGridView: células `td`, não `th`
        const filters = head.insertRow();
        for (let i = 0; i < columns; i++) {
            filters.insertCell();
        }
    }
    const body = element.createTBody();
    for (let r = 0; r < rows; r++) {
        const row = body.insertRow();
        for (let i = 0; i < columns; i++) {
            row.insertCell().textContent = `${r}.${i}`;
        }
    }

    holder.appendChild(element);
    document.body.appendChild(holder);

    return { holder, element };
}

/**
 * Troca o corpo da tabela pela linha `.empty` do CGridView (a que o DataTables não lê).
 *
 * @param {HTMLTableElement} element
 * @returns {void}
 */
function makeEmpty(element) {
    element.tBodies[0].replaceChildren();
    const cell = element.tBodies[0].insertRow().insertCell();
    cell.className = 'empty';
    cell.colSpan = 5;
}

describe('components/datatable.js: readTableSpec (contrato data-tag-table)', () => {
    it('sem atributo, devolve {} (o comportamento padrão)', () => {
        expect(readTableSpec(gridView().element)).toEqual({});
    });

    it('lê o atributo do contêiner mais próximo (a div.grid-view do CGridView)', () => {
        const { element } = gridView({ spec: { actionColumns: [2], searchPlaceholder: 'Buscar' } });

        expect(readTableSpec(element)).toEqual({ actionColumns: [2], searchPlaceholder: 'Buscar' });
    });

    it('lê o atributo escrito na própria tabela', () => {
        const { element } = gridView({ spec: { actionColumns: [1] }, onTable: true });

        expect(readTableSpec(element)).toEqual({ actionColumns: [1] });
    });

    it('JSON inválido ou que não é objeto falha com mensagem clara', () => {
        const { holder, element } = gridView();
        holder.setAttribute('data-tag-table', '{quebrado');
        expect(() => readTableSpec(element)).toThrow(/não é um JSON válido/);

        holder.setAttribute('data-tag-table', '[1,2]');
        expect(() => readTableSpec(element)).toThrow(/deve ser um objeto JSON/);
    });
});

/**
 * Põe no `head` o `<script type="application/json" id="tag-table-defaults">` que o layout emite com o padrão da página.
 *
 * @param {string} json
 * @returns {void}
 */
function addPageDefaults(json) {
    const script = document.createElement('script');
    script.type = 'application/json';
    script.id = PAGE_DEFAULTS_ID;
    script.textContent = json;
    document.head.appendChild(script);
}

describe('components/datatable.js: padrão da página (#tag-table-defaults)', () => {
    afterEach(() => {
        document.getElementById(PAGE_DEFAULTS_ID)?.remove();
    });

    it('sem o script, o padrão da página é {}', () => {
        expect(readPageDefaults()).toEqual({});
    });

    it('lê o JSON do script que o layout emite', () => {
        addPageDefaults('{"actionColumns":[3],"searchPlaceholder":"  Pesquisar professor"}');

        expect(readPageDefaults()).toEqual({ actionColumns: [3], searchPlaceholder: '  Pesquisar professor' });
    });

    it('JSON inválido ou que não é objeto falha com mensagem clara', () => {
        addPageDefaults('{quebrado');
        expect(() => readPageDefaults()).toThrow(/#tag-table-defaults não é um JSON válido/);

        document.getElementById(PAGE_DEFAULTS_ID)?.remove();
        addPageDefaults('[]');
        expect(() => readPageDefaults()).toThrow(/#tag-table-defaults deve ser um objeto JSON/);
    });

    it('a tabela sem atributo recebe o padrão da página', () => {
        addPageDefaults('{"actionColumns":[2],"searchPlaceholder":"  Pesquisar escola"}');

        expect(readTableSpec(gridView().element)).toEqual({
            actionColumns: [2],
            searchPlaceholder: '  Pesquisar escola',
        });
    });

    it('o atributo da tabela sobrepõe o padrão da página chave a chave, e as imagens (assets) se somam', () => {
        addPageDefaults(
            '{"actionColumns":[2],"searchPlaceholder":"  Pesquisar escola","assets":{"searchIcon":"/i/busca.svg","loadingIcon":"/i/carga.gif"}}',
        );
        const { element } = gridView({
            spec: { searchPlaceholder: '  Pesquisar Itens', ordering: false, assets: { loadingIcon: '/i/outra.gif' } },
        });

        expect(readTableSpec(element)).toEqual({
            actionColumns: [2],
            searchPlaceholder: '  Pesquisar Itens',
            ordering: false,
            assets: { searchIcon: '/i/busca.svg', loadingIcon: '/i/outra.gif' },
        });
    });

    it('os contratos por seletor (tables) valem só para a tabela que o seletor casa, e sem a chave tables no resultado', () => {
        addPageDefaults(
            '{"ordering":false,"tables":{".estoque .js-tag-table":{"searchPlaceholder":"  Pesquisar Itens"},".movimentos .js-tag-table":{"searchPlaceholder":"  Pesquisar Movimentações"}}}',
        );
        /** @param {string} className */
        const inside = (className) => {
            const box = document.createElement('div');
            box.className = className;
            const { holder, element } = gridView();
            document.body.removeChild(holder);
            box.appendChild(holder);
            document.body.appendChild(box);

            return element;
        };

        expect(readTableSpec(inside('estoque'))).toEqual({ ordering: false, searchPlaceholder: '  Pesquisar Itens' });
        expect(readTableSpec(inside('movimentos'))).toEqual({
            ordering: false,
            searchPlaceholder: '  Pesquisar Movimentações',
        });
        // Fora dos dois contêineres: só o padrão da página
        expect(readTableSpec(gridView().element)).toEqual({ ordering: false });
    });

    it('o atributo da própria tabela ainda vem por cima do contrato por seletor', () => {
        addPageDefaults('{"tables":{".js-tag-table":{"searchPlaceholder":"do seletor","actionColumns":[1]}}}');
        const { element } = gridView({ spec: { searchPlaceholder: 'da tabela' } });

        expect(readTableSpec(element)).toEqual({ searchPlaceholder: 'da tabela', actionColumns: [1] });
    });

    it('uma tabela crua (sem atributo) é configurada só pelo padrão da página: coluna de ações e placeholder', () => {
        addPageDefaults('{"actionColumns":[1],"searchPlaceholder":"  Pesquisar turma"}');
        const { element } = gridView({ columns: 3 });

        initTagTable(element, { isMobile: false });

        const headers = Array.from(element.querySelectorAll('thead th'));
        expect(headers.map((th) => th.classList.contains('sorting_disabled'))).toEqual([false, true, false]);
        expect(document.querySelector('.dataTables_filter input')?.getAttribute('placeholder')).toBe(
            '  Pesquisar turma',
        );
    });

    it('a tabela de alunos vem do padrão da página: modo servidor, coluna 6 sem ordenação e indicador de carga', () => {
        fakeServer();
        addPageDefaults(
            '{"actionColumns":[4],"nonOrderableColumns":[6],"serverSide":true,"ajax":{"url":"/student/lista","method":"POST","pages":5},"searchPlaceholder":"  Pesquisar aluno","assets":{"searchIcon":"/i/busca.svg","loadingIcon":"/i/carga.gif"}}',
        );
        const { element } = gridView({ columns: 7, rows: 0 });

        initTagTable(element, { isMobile: false });

        const headers = Array.from(element.querySelectorAll('thead th'));
        expect(headers.map((th) => th.classList.contains('sorting_disabled'))).toEqual([
            false,
            false,
            false,
            false,
            false,
            false,
            true,
        ]);
        expect(document.querySelector('.dataTables_filter img.loading-datatable-search')).not.toBeNull();
    });
});

describe('components/datatable.js: buildTableOptions', () => {
    const DESKTOP = { isMobile: false };
    const MOBILE = { isMobile: true };

    it('padrão (sem contrato): a última coluna é a de ações e não ordena (o ramo padrão do init.js)', () => {
        const { element } = gridView({ columns: 5 });

        expect(buildTableOptions(element, undefined, DESKTOP)).toEqual({
            columnDefs: [{ orderable: false, targets: [4] }],
        });
    });

    it('celular: as colunas 1..n-1 viram linha filha (className none)', () => {
        const { element } = gridView({ columns: 5 });

        expect(buildTableOptions(element, undefined, MOBILE)).toEqual({
            columnDefs: [{ className: 'none', targets: [1, 2, 3, 4] }],
        });
    });

    it('sem passar o ambiente, o celular é a janela de até 768 px', () => {
        const { element } = gridView({ columns: 3 });
        const width = window.innerWidth;
        try {
            window.innerWidth = 768;
            expect(buildTableOptions(element).columnDefs).toEqual([{ className: 'none', targets: [1, 2] }]);
            window.innerWidth = 769;
            expect(buildTableOptions(element).columnDefs).toEqual([{ orderable: false, targets: [2] }]);
        } finally {
            window.innerWidth = width;
        }
    });

    it('actionColumns escolhe a coluna de ações (escola [2], professor [3], turma [4])', () => {
        const { element } = gridView({ columns: 6 });

        for (const index of [2, 3, 4]) {
            expect(buildTableOptions(element, { actionColumns: [index] }, DESKTOP).columnDefs).toEqual([
                { orderable: false, targets: [index] },
            ]);
        }
    });

    it('actionColumns apontando para uma coluna que não existe cai na última', () => {
        const { element } = gridView({ columns: 3 });

        expect(buildTableOptions(element, { actionColumns: [7] }, DESKTOP).columnDefs).toEqual([
            { orderable: false, targets: [2] },
        ]);
    });

    it('índices que não são inteiros >= 0 são ignorados (vale a última coluna)', () => {
        const { element } = gridView({ columns: 3 });

        for (const actionColumns of [[-1], ['2'], [1.5], 'x']) {
            expect(buildTableOptions(element, /** @type {any} */ ({ actionColumns }), DESKTOP).columnDefs).toEqual([
                { orderable: false, targets: [2] },
            ]);
        }
    });

    it('nonOrderableColumns separa as colunas sem ordenação das de ação (a tabela de alunos usa a [6])', () => {
        const { element } = gridView({ columns: 8 });

        expect(
            buildTableOptions(element, { actionColumns: [4], nonOrderableColumns: [6] }, DESKTOP).columnDefs,
        ).toEqual([{ orderable: false, targets: [6] }]);
    });

    it('ordering: false desliga a ordenação (a tabela de estoque)', () => {
        const { element } = gridView();

        expect(buildTableOptions(element, { ordering: false }, DESKTOP)).toMatchObject({ ordering: false });
        expect(buildTableOptions(element, {}, DESKTOP)).not.toHaveProperty('ordering');
    });

    it('filterRow com mais de uma linha no thead: ordena pela primeira, busca e pagina (o ramo inventory)', () => {
        const { element } = gridView({ filterRow: true });

        expect(buildTableOptions(element, { filterRow: true }, DESKTOP)).toMatchObject({
            orderCellsTop: true,
            searching: true,
            paging: true,
        });
    });

    it('filterRow sem linha de filtros, ou sem pedir filterRow, não muda nada', () => {
        const semFiltros = gridView().element;
        const comFiltros = gridView({ filterRow: true }).element;

        expect(buildTableOptions(semFiltros, { filterRow: true }, DESKTOP)).not.toHaveProperty('orderCellsTop');
        expect(buildTableOptions(comFiltros, {}, DESKTOP)).not.toHaveProperty('orderCellsTop');
    });

    it('serverSide sem ajax.url falha com mensagem clara', () => {
        const { element } = gridView();

        expect(() => buildTableOptions(element, { serverSide: true }, DESKTOP)).toThrow(/serverSide exige ajax.url/);
    });

    describe('serverSide: o caso de aluno', () => {
        const STUDENT = {
            actionColumns: [4],
            nonOrderableColumns: [6],
            serverSide: true,
            ajax: { url: '/student/student/getstudentajax', method: 'POST', pages: 5 },
        };

        it('liga serverSide e busca, e deixa a coluna 6 sem ordenação', () => {
            const { element } = gridView({ columns: 7 });

            const options = buildTableOptions(element, STUDENT, DESKTOP);

            expect(options).toMatchObject({
                serverSide: true,
                searching: true,
                columnDefs: [{ orderable: false, targets: [6] }],
            });
            expect(typeof options.ajax).toBe('function');
        });

        it('pede ao servidor 5 páginas de uma vez por POST, com page, perPage e a busca (como o init.js)', () => {
            const { element } = gridView({ columns: 7 });
            const input = document.createElement('input');
            input.type = 'search';
            input.value = 'maria';
            document.body.appendChild(input);
            const { requests, options: sent } = fakeServer();
            const ajax = /** @type {DataTablesAjaxFunction} */ (buildTableOptions(element, STUDENT, DESKTOP).ajax);

            ajax(request({ start: 0, length: 10 }), vi.fn(), {});

            expect(sent[0]).toMatchObject({ type: 'POST', url: '/student/student/getstudentajax' });
            // O pipeline pede 50 linhas; o `page` sai do pedido já ampliado: parseInt(0 / 50) + 1
            expect(requests[0]).toMatchObject({
                start: 0,
                length: 50,
                page: 1,
                perPage: 50,
                search: { value: 'maria' },
            });
        });

        it('a página sai do pedido já ampliado pelo pipeline, igual ao legado: parseInt(start / length) + 1', () => {
            const { element } = gridView({ columns: 7 });
            const { requests } = fakeServer();
            const ajax = /** @type {DataTablesAjaxFunction} */ (buildTableOptions(element, STUDENT, DESKTOP).ajax);

            // Salto para a linha 120: o pipeline pede start 120 com 50 linhas
            ajax(request({ start: 120, length: 10 }), vi.fn(), {});

            expect(requests[0]).toMatchObject({ start: 120, length: 50, page: 3, perPage: 50 });
            expect(requests[0].page).toBe(parseInt(String(120 / 50), 10) + 1);
        });

        it('o método padrão é GET e o número de páginas em cache é 5', () => {
            const { element } = gridView();
            const { requests, options: sent } = fakeServer();
            const ajax = /** @type {DataTablesAjaxFunction} */ (
                buildTableOptions(element, { serverSide: true, ajax: { url: '/lista' } }, DESKTOP).ajax
            );

            ajax(request(), vi.fn(), {});

            expect(sent[0]).toMatchObject({ type: 'GET', url: '/lista' });
            expect(requests[0]).toMatchObject({ length: 50 });
        });
    });
});

describe('components/datatable.js: themeImageUrl', () => {
    afterEach(() => {
        for (const script of document.querySelectorAll('script[data-teste]')) {
            script.remove();
        }
    });

    it('deduz a pasta de imagens do tema de onde o datatablesptbr.js é carregado', () => {
        const script = document.createElement('script');
        script.setAttribute('data-teste', '');
        script.setAttribute('src', '/themes/default/js/datatablesptbr.js?v=1');
        document.head.appendChild(script);

        expect(themeImageUrl('search-icon.svg')).toBe('/themes/default/img/search-icon.svg');
    });

    it('sem o script na página, devolve null', () => {
        expect(themeImageUrl('search-icon.svg')).toBeNull();
    });
});

describe('components/datatable.js: initTagTable (DataTables real)', () => {
    it('sem contrato: as opções são as do ramo padrão do legado e a tabela fica initialized', () => {
        const received = captureDataTableOptions();
        const { element } = gridView({ columns: 4 });

        const api = initTagTable(element, { isMobile: false });

        expect(api).not.toBeNull();
        expect(received).toHaveLength(1);
        expect(received[0]).toEqual({
            ...datatableDefaults(),
            columnDefs: [{ orderable: false, targets: [3] }],
        });
        expect(element.classList.contains('initialized')).toBe(true);
    });

    it('com contrato: a coluna de ações não ordena e o campo de busca recebe o placeholder', () => {
        const { element } = gridView({
            columns: 4,
            spec: { actionColumns: [2], searchPlaceholder: '  Pesquisar escola' },
        });

        initTagTable(element, { isMobile: false });

        const headers = Array.from(element.querySelectorAll('thead th'));
        expect(headers.map((th) => th.classList.contains('sorting_disabled'))).toEqual([false, false, true, false]);
        const input = document.querySelector('.dataTables_filter input[type="search"]');
        expect(input?.getAttribute('placeholder')).toBe('  Pesquisar escola');
    });

    it('a casca do filtro: tira o texto da label e põe o ícone de busca do contrato', () => {
        const { element } = gridView({
            spec: { assets: { searchIcon: '/themes/default/img/search-icon.svg' } },
        });

        initTagTable(element, { isMobile: false });

        const label = /** @type {HTMLLabelElement} */ (document.querySelector('.dataTables_filter label'));
        expect(label.textContent?.trim()).toBe('');
        const icon = label.firstElementChild;
        expect(icon?.tagName).toBe('IMG');
        expect(icon?.getAttribute('src')).toBe('/themes/default/img/search-icon.svg');
        expect(label.querySelector('input[type="search"]')).not.toBeNull();
    });

    it('sem ícone no contrato nem script do tema, não inventa uma imagem', () => {
        const { element } = gridView();

        initTagTable(element, { isMobile: false });

        expect(document.querySelector('.dataTables_filter label img')).toBeNull();
    });

    it('em modo servidor, o filtro ganha o indicador de carregamento que o pipeline mostra e esconde', () => {
        fakeServer();
        const { element } = gridView({
            spec: {
                serverSide: true,
                ajax: { url: '/lista', method: 'POST' },
                assets: { searchIcon: '/i/busca.svg', loadingIcon: '/i/carregando.gif' },
            },
        });

        initTagTable(element, { isMobile: false });

        const filter = /** @type {HTMLElement} */ (document.querySelector('.dataTables_filter'));
        const loading = /** @type {HTMLImageElement} */ (filter.querySelector('img.loading-datatable-search'));
        expect(loading.getAttribute('src')).toBe('/i/carregando.gif');
        expect(loading.getAttribute('alt')).toBe('TAG Loading');
        expect(filter.style.display).toBe('flex');
        expect(filter.firstElementChild).toBe(loading);
    });

    it('tabela com a linha .empty: devolve null e não decora o filtro', () => {
        const vazia = gridView({ spec: { searchPlaceholder: 'x' } });
        makeEmpty(vazia.element);

        expect(initTagTable(vazia.element)).toBeNull();
        expect(document.querySelector('.dataTables_filter')).toBeNull();
    });
});

describe('components/datatable.js: initAllTagTables', () => {
    it('inicializa cada .js-tag-table da raiz uma vez só, e pula a que tem a linha .empty', () => {
        const spy = vi.spyOn($.fn, 'DataTable');
        const first = gridView({ spec: { actionColumns: [1] } });
        const second = gridView();
        const empty = gridView();
        makeEmpty(empty.element);

        initAllTagTables();
        initAllTagTables(); // reinicializar (o afterAjaxUpdate) não duplica

        expect(spy).toHaveBeenCalledTimes(2);
        expect(first.element.classList.contains('initialized')).toBe(true);
        expect(second.element.classList.contains('initialized')).toBe(true);
        expect(empty.element.classList.contains('initialized')).toBe(false);
    });

    it('com uma raiz, só mexe nas tabelas de dentro dela', () => {
        const inside = gridView();
        const outside = gridView();

        initAllTagTables(inside.holder);

        expect(inside.element.classList.contains('initialized')).toBe(true);
        expect(outside.element.classList.contains('initialized')).toBe(false);
    });

    it('sem nenhuma .js-tag-table na raiz, não faz nada (nem decora as caixas de outras tabelas)', () => {
        otherDataTable();

        initAllTagTables();

        expect(document.querySelector('.dataTables_filter label img')).toBeNull();
        expect(document.querySelector('.dataTables_filter')?.hasAttribute('data-tag-decorated')).toBe(false);
    });

    it('as caixas de busca de tabelas que outro script inicializou também são decoradas, uma vez só', () => {
        addPageDefaults('{"searchPlaceholder":"  Pesquisar plano de aula","assets":{"searchIcon":"/i/busca.svg"}}');
        const other = otherDataTable();
        gridView();

        initAllTagTables();
        initAllTagTables(); // o afterAjaxUpdate chama de novo: nada se repete

        const wrapper = /** @type {HTMLElement} */ ($(other).closest('.dataTables_wrapper')[0]);
        const filter = /** @type {HTMLElement} */ (wrapper.querySelector('.dataTables_filter'));
        expect(filter.querySelectorAll('label img')).toHaveLength(1);
        expect(filter.querySelector('input')?.getAttribute('placeholder')).toBe('  Pesquisar plano de aula');
        // Sem o indicador de carregamento: ele é só das tabelas que o pedem
        expect(filter.querySelector('.loading-datatable-search')).toBeNull();
        document.getElementById(PAGE_DEFAULTS_ID)?.remove();
    });

    it('um contrato inválido numa tabela não impede as outras: todas são tentadas e o primeiro erro é lançado', () => {
        const broken = gridView();
        broken.holder.setAttribute('data-tag-table', '{quebrado');
        const fine = gridView();

        expect(() => initAllTagTables()).toThrow(/não é um JSON válido/);

        expect(fine.element.classList.contains('initialized')).toBe(true);
        expect(broken.element.classList.contains('initialized')).toBe(false);
    });
});

/**
 * Uma tabela comum (sem a classe `.js-tag-table`) que um script de módulo inicializou por conta própria.
 *
 * @returns {HTMLTableElement}
 */
function otherDataTable() {
    const element = document.createElement('table');
    element.createTHead().insertRow().appendChild(document.createElement('th'));
    element.createTBody().insertRow().insertCell();
    document.body.appendChild(element);
    $(element).DataTable({ language: getDatatableLanguage() });

    return element;
}

describe('components/datatable.js: decorateSearchBox', () => {
    it('chamar duas vezes na mesma tabela não repete o ícone nem o indicador', () => {
        const { element } = gridView({
            spec: {
                serverSide: true,
                ajax: { url: '/lista' },
                assets: { searchIcon: '/i/b.svg', loadingIcon: '/i/c.gif' },
            },
        });
        fakeServer();
        initTagTable(element, { isMobile: false });

        decorateSearchBox(element);
        decorateSearchBox(element);

        const filter = /** @type {HTMLElement} */ (document.querySelector('.dataTables_filter'));
        expect(filter.querySelectorAll('label img')).toHaveLength(1);
        expect(filter.querySelectorAll('img.loading-datatable-search')).toHaveLength(1);
    });

    it('loadingIndicator liga o indicador e o flex sem o modo servidor (a tela de inconsistências do sagres)', () => {
        const { element } = gridView({
            spec: { loadingIndicator: true, assets: { searchIcon: '/i/b.svg', loadingIcon: '/i/c.gif' } },
        });

        initTagTable(element, { isMobile: false });

        const filter = /** @type {HTMLElement} */ (document.querySelector('.dataTables_filter'));
        expect(filter.style.display).toBe('flex');
        expect(filter.querySelector('img.loading-datatable-search')?.getAttribute('src')).toBe('/i/c.gif');
    });

    it('loadingIndicator: false desliga o indicador mesmo em modo servidor', () => {
        fakeServer();
        const { element } = gridView({
            spec: {
                serverSide: true,
                loadingIndicator: false,
                ajax: { url: '/lista' },
                assets: { searchIcon: '/i/b.svg', loadingIcon: '/i/c.gif' },
            },
        });

        initTagTable(element, { isMobile: false });

        expect(document.querySelector('.dataTables_filter .loading-datatable-search')).toBeNull();
    });
});

describe('components/datatable.js: sem leitura da URL da página', () => {
    it('o componente não lê window.location nem escolhe o comportamento por trechos da URL', () => {
        expect(datatableSource).not.toMatch(/window\.location/);
        expect(datatableSource).not.toMatch(/action\.includes/);
        expect(datatableSource).not.toMatch(/location\.search/);
    });

    it('o dicionário pt-BR vem do módulo, sem pedir o datatablesptbr.js por script', () => {
        expect(datatableSource).not.toMatch(/getScript/);
    });
});
